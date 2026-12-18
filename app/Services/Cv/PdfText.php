<?php

namespace App\Services\Cv;

/**
 * Текст из PDF без внешних пакетов — для импорта резюме.
 *
 * Понимает то, что выдают генераторы резюме (hh.uz, Word, LibreOffice, Chrome): сжатые потоки
 * (FlateDecode), потоки объектов (ObjStm), шрифты с таблицей ToUnicode (кириллица в Identity-H),
 * простые шрифты с WinAnsi и Differences, текст внутри Form XObject.
 * Куски собираются в строки по координатам (с учётом ширин глифов), крупный разрыв по горизонтали
 * начинает новую строку — так «плашки» навыков и колонки не склеиваются в одно слово.
 *
 * Сканы (картинки без текстового слоя) не читает: вернёт пустую строку.
 */
class PdfText
{
    /** @var array<int, string> номер объекта → тело (без obj/endobj) */
    private array $objects = [];

    /** @var array<string, array{map: array<string, string>, width: int, widths: array<int, float>, dw: float}> */
    private array $fonts = [];

    private const MAX_PAGES = 30;

    public function extract(string $pdf): string
    {
        if (! str_starts_with(ltrim($pdf), '%PDF')) {
            return '';
        }
        $this->objects = [];
        $this->fonts = [];
        $this->readObjects($pdf);

        $pages = $this->pages();
        $out = [];
        foreach (array_slice($pages, 0, self::MAX_PAGES) as $page) {
            $resources = $this->dict($this->resolve($this->value($page, 'Resources') ?? ''));
            $text = '';
            foreach ($this->contentStreams($page) as $stream) {
                $text .= $this->runContent($stream, $resources, 0);
            }
            $out[] = $text;
        }

        return trim(implode("\n", $out));
    }

    // ---------- объекты

    private function readObjects(string $pdf): void
    {
        if (preg_match_all('/(\d+)\s+(\d+)\s+obj\b(.*?)\bendobj/s', $pdf, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $this->objects[(int) $match[1]] = $match[3];
            }
        }
        // Потоки объектов: внутри них лежат словари страниц и шрифтов (PDF 1.5+)
        foreach ($this->objects as $body) {
            if (! preg_match('#/Type\s*/ObjStm\b#', $body)) {
                continue;
            }
            $data = $this->streamData($body);
            $count = (int) ($this->value($body, 'N') ?? 0);
            $first = (int) ($this->value($body, 'First') ?? 0);
            if ($data === null || $count <= 0) {
                continue;
            }
            $header = preg_split('/\s+/', trim(substr($data, 0, $first)));
            for ($i = 0; $i + 1 < count($header) && $i / 2 < $count; $i += 2) {
                $number = (int) $header[$i];
                $start = $first + (int) $header[$i + 1];
                $end = isset($header[$i + 3]) ? $first + (int) $header[$i + 3] : strlen($data);
                $this->objects[$number] ??= substr($data, $start, $end - $start);
            }
        }
    }

    /** Ссылка «12 0 R» → тело объекта; прямое значение — как есть */
    private function resolve(string $value): string
    {
        if (preg_match('/^\s*(\d+)\s+\d+\s+R\s*$/', $value, $match)) {
            return $this->objects[(int) $match[1]] ?? '';
        }

        return $value;
    }

    /** Значение ключа словаря верхнего уровня: /Key value */
    private function value(string $dict, string $key): ?string
    {
        $dict = $this->dictBody($dict);
        $length = strlen($dict);
        $depth = 0;
        for ($i = 0; $i < $length; $i++) {
            $char = $dict[$i];
            if ($char === '(') {
                $i = $this->skipString($dict, $i);

                continue;
            }
            if ($char === '<' && ($dict[$i + 1] ?? '') === '<') {
                $depth++;
                $i++;

                continue;
            }
            if ($char === '>' && ($dict[$i + 1] ?? '') === '>') {
                $depth--;
                $i++;

                continue;
            }
            if ($char === '[') {
                $depth++;

                continue;
            }
            if ($char === ']') {
                $depth--;

                continue;
            }
            if ($depth === 0 && $char === '/' && substr($dict, $i + 1, strlen($key)) === $key) {
                $after = $dict[$i + 1 + strlen($key)] ?? ' ';
                if (preg_match('/[\s\/\[<(\d-]/', $after)) {
                    return $this->readValue($dict, $i + 1 + strlen($key));
                }
            }
        }

        return null;
    }

    /** Внутренность первого словаря << … >> объекта */
    private function dictBody(string $object): string
    {
        $start = strpos($object, '<<');
        if ($start === false) {
            return $object;
        }
        $end = $this->matchDict($object, $start);

        return substr($object, $start + 2, $end - $start - 2);
    }

    private function matchDict(string $text, int $start): int
    {
        $depth = 0;
        $length = strlen($text);
        for ($i = $start; $i < $length; $i++) {
            if ($text[$i] === '(') {
                $i = $this->skipString($text, $i);
            } elseif ($text[$i] === '<' && ($text[$i + 1] ?? '') === '<') {
                $depth++;
                $i++;
            } elseif ($text[$i] === '>' && ($text[$i + 1] ?? '') === '>') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return $i - 1;
                }
            }
        }

        return $length;
    }

    private function skipString(string $text, int $start): int
    {
        $depth = 0;
        $length = strlen($text);
        for ($i = $start; $i < $length; $i++) {
            if ($text[$i] === '\\') {
                $i++;
            } elseif ($text[$i] === '(') {
                $depth++;
            } elseif ($text[$i] === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return $length;
    }

    /** Одно значение с позиции: словарь, массив, ссылка, имя, число или строка */
    private function readValue(string $text, int $pos): string
    {
        $length = strlen($text);
        while ($pos < $length && ctype_space($text[$pos])) {
            $pos++;
        }
        if (substr($text, $pos, 2) === '<<') {
            $end = $this->matchDict($text, $pos);

            return substr($text, $pos, $end - $pos + 2);
        }
        if (($text[$pos] ?? '') === '[') {
            $depth = 0;
            for ($i = $pos; $i < $length; $i++) {
                if ($text[$i] === '(') {
                    $i = $this->skipString($text, $i);
                } elseif ($text[$i] === '[') {
                    $depth++;
                } elseif ($text[$i] === ']' && --$depth === 0) {
                    return substr($text, $pos, $i - $pos + 1);
                }
            }

            return substr($text, $pos);
        }
        if (preg_match('/\G\d+\s+\d+\s+R/', $text, $match, 0, $pos)) {
            return $match[0];
        }
        if (preg_match('/\G(\/[^\s\/\[\]<>()]+|[-+]?[\d.]+|true|false|null)/', $text, $match, 0, $pos)) {
            return $match[0];
        }

        return '';
    }

    /** Словарь «имя → значение» (для /Font, /XObject) */
    private function dict(string $value): array
    {
        $body = $this->dictBody($value);
        $out = [];
        $length = strlen($body);
        $i = 0;
        while ($i < $length) {
            if (! preg_match('/\/([^\s\/\[\]<>()]+)/', $body, $match, PREG_OFFSET_CAPTURE, $i)) {
                break;
            }
            $pos = $match[0][1] + strlen($match[0][0]);
            $item = $this->readValue($body, $pos);
            $out[$match[1][0]] = $item;
            $i = $pos + max(1, strlen($item));
        }

        return $out;
    }

    private function streamData(string $object): ?string
    {
        $start = strpos($object, 'stream');
        if ($start === false) {
            return null;
        }
        $start += 6;
        if (($object[$start] ?? '') === "\r") {
            $start++;
        }
        if (($object[$start] ?? '') === "\n") {
            $start++;
        }
        $end = strrpos($object, 'endstream');
        $raw = substr($object, $start, ($end === false ? strlen($object) : $end) - $start);
        $raw = rtrim($raw, "\r\n");

        $header = substr($object, 0, $start);
        $filter = $this->value($header, 'Filter') ?? '';
        foreach ($this->names($filter) as $name) {
            $raw = match ($name) {
                'FlateDecode', 'Fl' => $this->inflate($raw),
                'ASCIIHexDecode', 'AHx' => (string) hex2bin(preg_replace('/[^0-9A-Fa-f]/', '', rtrim($raw, '>')) ?: ''),
                'ASCII85Decode', 'A85' => $this->ascii85($raw),
                default => null,
            };
            if ($raw === null) {
                return null;
            }
        }

        return $raw;
    }

    /** @return list<string> */
    private function names(string $value): array
    {
        preg_match_all('/\/([A-Za-z0-9]+)/', $value, $matches);

        return $matches[1];
    }

    private function inflate(string $data): ?string
    {
        foreach ([fn () => @gzuncompress($data), fn () => @gzinflate($data), fn () => @gzinflate(substr($data, 2))] as $try) {
            $out = $try();
            if (is_string($out)) {
                return $out;
            }
        }

        return null;
    }

    private function ascii85(string $data): string
    {
        $data = preg_replace('/\s+/', '', $data);
        $data = preg_replace('/^<~|~>$/', '', $data);
        $out = '';
        $chunk = [];
        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            if ($data[$i] === 'z' && $chunk === []) {
                $out .= "\0\0\0\0";

                continue;
            }
            $chunk[] = ord($data[$i]) - 33;
            if (count($chunk) === 5) {
                $value = 0;
                foreach ($chunk as $digit) {
                    $value = $value * 85 + $digit;
                }
                $out .= pack('N', $value);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            $pad = 5 - count($chunk);
            $chunk = array_pad($chunk, 5, 84);
            $value = 0;
            foreach ($chunk as $digit) {
                $value = $value * 85 + $digit;
            }
            $out .= substr(pack('N', $value), 0, 4 - $pad);
        }

        return $out;
    }

    // ---------- страницы

    /** @return list<string> словари страниц в порядке документа */
    private function pages(): array
    {
        $root = null;
        foreach ($this->objects as $body) {
            if (preg_match('#/Type\s*/Catalog\b#', $body)) {
                $root = $this->resolve($this->value($body, 'Pages') ?? '');
                break;
            }
        }
        $pages = [];
        if ($root !== null) {
            $this->collectPages($root, $pages, 0);
        }
        if ($pages === []) {
            foreach ($this->objects as $body) {
                if (preg_match('#/Type\s*/Page\b(?!s)#', $body)) {
                    $pages[] = $body;
                }
            }
        }

        return $pages;
    }

    private function collectPages(string $node, array &$pages, int $depth): void
    {
        if ($depth > 20 || count($pages) >= self::MAX_PAGES) {
            return;
        }
        if (preg_match('#/Type\s*/Page\b(?!s)#', $this->dictBody($node))) {
            $pages[] = $node;

            return;
        }
        $kids = $this->value($node, 'Kids') ?? '';
        preg_match_all('/(\d+)\s+\d+\s+R/', $kids, $matches);
        foreach ($matches[1] as $number) {
            $this->collectPages($this->objects[(int) $number] ?? '', $pages, $depth + 1);
        }
    }

    /** @return list<string> */
    private function contentStreams(string $page): array
    {
        $contents = $this->value($page, 'Contents') ?? '';
        preg_match_all('/(\d+)\s+\d+\s+R/', $contents, $matches);
        $streams = [];
        foreach ($matches[1] as $number) {
            $data = $this->streamData($this->objects[(int) $number] ?? '');
            if ($data !== null) {
                $streams[] = $data;
            }
        }

        return [implode("\n", $streams)];
    }

    // ---------- шрифты

    /** @return array{map: array<string, string>, width: int} */
    private function font(string $ref): array
    {
        if (isset($this->fonts[$ref])) {
            return $this->fonts[$ref];
        }
        $font = $this->resolve($ref);
        $map = [];
        $width = 1;

        $toUnicode = $this->value($font, 'ToUnicode');
        if ($toUnicode !== null) {
            $cmap = $this->streamData($this->resolve($toUnicode)) ?? '';
            [$map, $width] = $this->parseCMap($cmap);
        }
        $subtype = $this->value($font, 'Subtype') ?? '';
        if ($subtype === '/Type0') {
            $width = 2;
        }
        if ($map === [] && $subtype !== '/Type0') {
            $map = $this->simpleEncoding($font);
        }

        [$widths, $default] = $this->widths($font, $subtype === '/Type0');

        return $this->fonts[$ref] = ['map' => $map, 'width' => $width, 'widths' => $widths, 'dw' => $default];
    }

    /**
     * Ширины глифов в тысячных кегля: простой шрифт — /FirstChar + /Widths, составной — /W у потомка.
     *
     * @return array{0: array<int, float>, 1: float}
     */
    private function widths(string $font, bool $composite): array
    {
        $widths = [];
        if (! $composite) {
            $first = (int) ($this->value($font, 'FirstChar') ?? 0);
            $list = $this->resolve($this->value($font, 'Widths') ?? '');
            preg_match_all('/[-+]?[\d.]+/', $list, $numbers);
            foreach ($numbers[0] as $offset => $number) {
                $widths[$first + $offset] = (float) $number;
            }

            return [$widths, 500.0];
        }
        $descendants = $this->resolve($this->value($font, 'DescendantFonts') ?? '');
        preg_match('/(\d+)\s+\d+\s+R/', $descendants, $match);
        $cid = $match ? ($this->objects[(int) $match[1]] ?? '') : $descendants;
        $default = (float) ($this->value($cid, 'DW') ?? 1000);
        $list = $this->resolve($this->value($cid, 'W') ?? '');
        // Формат /W: c [w1 w2 …]  или  c_first c_last w
        if (preg_match_all('/\[([^\]]*)\]|([-+]?[\d.]+)/', preg_replace('/^\s*\[|\]\s*$/', '', $list), $parts, PREG_SET_ORDER)) {
            $queue = [];
            foreach ($parts as $part) {
                if (($part[1] ?? '') !== '' || str_starts_with($part[0], '[')) {
                    $start = (int) array_shift($queue);
                    preg_match_all('/[-+]?[\d.]+/', $part[1], $numbers);
                    foreach ($numbers[0] as $offset => $number) {
                        $widths[$start + $offset] = (float) $number;
                    }
                    $queue = [];

                    continue;
                }
                $queue[] = $part[2];
                if (count($queue) === 3) {
                    for ($code = (int) $queue[0]; $code <= (int) $queue[1] && $code - (int) $queue[0] < 65536; $code++) {
                        $widths[$code] = (float) $queue[2];
                    }
                    $queue = [];
                }
            }
        }

        return [$widths, $default];
    }

    /** @return array{0: array<string, string>, 1: int} */
    private function parseCMap(string $cmap): array
    {
        $map = [];
        $width = 1;
        if (preg_match('/begincodespacerange\s*<([0-9A-Fa-f]+)>/', $cmap, $match)) {
            $width = max(1, intdiv(strlen($match[1]), 2));
        }
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $block, $pairs, PREG_SET_ORDER);
                foreach ($pairs as $pair) {
                    $map[strtoupper($pair[1])] = $this->utf16($pair[2]);
                }
            }
        }
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]*>|\[[^\]]*\])/', $block, $ranges, PREG_SET_ORDER);
                foreach ($ranges as $range) {
                    $low = hexdec($range[1]);
                    $high = min(hexdec($range[2]), $low + 65535);
                    $digits = strlen($range[1]);
                    if ($range[3][0] === '[') {
                        preg_match_all('/<([0-9A-Fa-f]*)>/', $range[3], $items);
                        foreach ($items[1] as $offset => $hex) {
                            $map[strtoupper(str_pad(dechex($low + $offset), $digits, '0', STR_PAD_LEFT))] = $this->utf16($hex);
                        }
                    } else {
                        $base = trim($range[3], '<>');
                        $start = hexdec($base);
                        $baseDigits = strlen($base);
                        for ($code = $low; $code <= $high; $code++) {
                            $target = str_pad(dechex($start + $code - $low), $baseDigits, '0', STR_PAD_LEFT);
                            $map[strtoupper(str_pad(dechex($code), $digits, '0', STR_PAD_LEFT))] = $this->utf16($target);
                        }
                    }
                }
            }
        }

        return [$map, $width];
    }

    private function utf16(string $hex): string
    {
        if ($hex === '') {
            return '';
        }
        $bytes = hex2bin(strlen($hex) % 2 ? '0'.$hex : $hex);

        return (string) mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
    }

    /** Простой шрифт без ToUnicode: WinAnsi + /Differences (в том числе кириллица afii100xx) */
    private function simpleEncoding(string $font): array
    {
        $map = [];
        for ($code = 32; $code < 256; $code++) {
            $char = mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252');
            $map[sprintf('%02X', $code)] = $char;
        }
        $encoding = $this->resolve($this->value($font, 'Encoding') ?? '');
        $differences = $this->value($encoding, 'Differences');
        if ($differences !== null && preg_match_all('/(\d+)|\/([^\s\/\[\]]+)/', $differences, $tokens, PREG_SET_ORDER)) {
            $code = 0;
            foreach ($tokens as $token) {
                if ($token[1] !== '') {
                    $code = (int) $token[1];

                    continue;
                }
                $char = $this->glyph($token[2]);
                if ($char !== null) {
                    $map[sprintf('%02X', $code)] = $char;
                }
                $code++;
            }
        }

        return $map;
    }

    private function glyph(string $name): ?string
    {
        if (preg_match('/^uni([0-9A-Fa-f]{4})/', $name, $match)) {
            return mb_chr(hexdec($match[1]), 'UTF-8');
        }
        if (preg_match('/^afii(\d{5})$/', $name, $match)) {
            $code = (int) $match[1];
            // afii10017…10048 — А…Я, 10065…10096 — а…я, 10023/10071 — Ё/ё
            if ($code >= 10017 && $code <= 10048) {
                return mb_chr(0x0410 + $code - 10017, 'UTF-8');
            }
            if ($code >= 10065 && $code <= 10096) {
                return mb_chr(0x0430 + $code - 10065, 'UTF-8');
            }

            return match ($code) {
                10023 => 'Ё', 10071 => 'ё', 10056 => 'Ў', 10104 => 'ў', default => null,
            };
        }
        $basic = ['space' => ' ', 'hyphen' => '-', 'period' => '.', 'comma' => ',', 'colon' => ':', 'quoteright' => '’', 'endash' => '–', 'emdash' => '—'];
        if (isset($basic[$name])) {
            return $basic[$name];
        }

        return strlen($name) === 1 ? $name : null;
    }

    // ---------- содержимое страницы

    private function runContent(string $stream, array $resources, int $depth): string
    {
        if ($depth > 5) {
            return '';
        }
        $fontsDict = $this->dict($this->resolve($resources['Font'] ?? ''));
        $xobjects = $this->dict($this->resolve($resources['XObject'] ?? ''));

        $out = '';
        $font = ['map' => [], 'width' => 1, 'widths' => [], 'dw' => 500.0];
        $size = 12.0;
        $leading = 0.0;
        $stack = [];
        // Матрица текста [a b c d e f] и матрица строки — по спецификации PDF (Td, TD, Tm, T*)
        $tm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $tlm = $tm;
        $move = function (float $tx, float $ty) use (&$tm, &$tlm) {
            $tlm = [$tlm[0], $tlm[1], $tlm[2], $tlm[3], $tx * $tlm[0] + $ty * $tlm[2] + $tlm[4], $tx * $tlm[1] + $ty * $tlm[3] + $tlm[5]];
            $tm = $tlm;
        };
        // Куски текста с координатами: порядок в потоке не всегда совпадает с порядком на странице
        // (LibreOffice пишет строку по шрифтам: сначала латиницу, потом кириллицу) — собираем в конце.
        $fragments = [];
        $show = function (array $pieces) use (&$fragments, &$tm, &$font, &$size) {
            $em = max(0.1, $size * max(abs($tm[0]), abs($tm[1])));
            foreach ($pieces as $piece) {
                if ($piece[0] === 'num') {
                    $shift = -(float) $piece[1] / 1000 * $size;
                    $tm[4] += $shift * $tm[0];
                    $tm[5] += $shift * $tm[1];

                    continue;
                }
                [$chunk, $advance] = $this->decode($piece, $font);
                $x0 = $tm[4];
                $tm[4] += $advance * $size * $tm[0];
                $tm[5] += $advance * $size * $tm[1];
                if ($chunk !== '') {
                    $fragments[] = ['i' => count($fragments), 'y' => $tm[5], 'x0' => $x0, 'x1' => $tm[4], 'text' => $chunk, 'em' => $em];
                }
            }
        };

        foreach ($this->tokens($stream) as $token) {
            [$type, $value] = $token;
            if ($type !== 'op') {
                $stack[] = $token;

                continue;
            }
            $number = fn (int $back) => (float) ($stack[count($stack) - $back][1] ?? 0);
            switch ($value) {
                case 'BT':
                    $tm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
                    $tlm = $tm;
                    break;
                case 'Tf':
                    $name = ltrim((string) ($stack[count($stack) - 2][1] ?? ''), '/');
                    $size = abs($number(1)) ?: 1.0;
                    $font = isset($fontsDict[$name]) ? $this->font($fontsDict[$name]) : ['map' => [], 'width' => 1, 'widths' => [], 'dw' => 500.0];
                    break;
                case 'TL':
                    $leading = $number(1);
                    break;
                case 'Td':
                    $move($number(2), $number(1));
                    break;
                case 'TD':
                    $leading = -$number(1);
                    $move($number(2), $number(1));
                    break;
                case 'Tm':
                    $tm = [$number(6), $number(5), $number(4), $number(3), $number(2), $number(1)];
                    $tlm = $tm;
                    break;
                case 'T*':
                    $move(0, -($leading ?: $size));
                    break;
                case "'":
                case '"':
                    $move(0, -($leading ?: $size));
                    $show([end($stack) ?: ['str', '']]);
                    break;
                case 'Tj':
                    $show([end($stack) ?: ['str', '']]);
                    break;
                case 'TJ':
                    $array = end($stack);
                    $show(($array[0] ?? '') === 'arr' ? $array[1] : []);
                    break;
                case 'Do':
                    $name = ltrim((string) (end($stack)[1] ?? ''), '/');
                    $xobject = $this->resolve($xobjects[$name] ?? '');
                    if ($xobject !== '' && str_contains($this->value($xobject, 'Subtype') ?? '', 'Form')) {
                        $inner = $this->dict($this->resolve($this->value($xobject, 'Resources') ?? '')) ?: $resources;
                        $data = $this->streamData($xobject);
                        if ($data !== null) {
                            $nested = trim($this->runContent($data, $inner, $depth + 1));
                            if ($nested !== '') {
                                $fragments[] = ['i' => count($fragments), 'y' => -INF, 'x0' => 0.0, 'x1' => 0.0, 'text' => $nested, 'em' => 1.0, 'block' => true];
                            }
                        }
                    }
                    break;
            }
            $stack = [];
        }

        return $this->assemble($fragments);
    }

    /**
     * Куски → строки. Одна строка — куски на одной высоте, идущие подряд; большой разрыв по горизонтали
     * (колонки, «плашки» навыков) начинает новую строку. Строки идут в порядке появления в потоке.
     */
    private function assemble(array $fragments): string
    {
        $lines = [];
        foreach ($fragments as $fragment) {
            if (! empty($fragment['block'])) {
                $lines[] = [$fragment];

                continue;
            }
            $placed = false;
            foreach ($lines as $key => $line) {
                $head = $line[0];
                if (empty($head['block']) && abs($head['y'] - $fragment['y']) < 0.4 * min($head['em'], $fragment['em'])) {
                    $lines[$key][] = $fragment;
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                $lines[] = [$fragment];
            }
        }

        $segments = [];
        foreach ($lines as $line) {
            if (! empty($line[0]['block'])) {
                $segments[] = ['i' => $line[0]['i'], 'text' => $line[0]['text']];

                continue;
            }
            usort($line, fn ($left, $right) => $left['x0'] <=> $right['x0']);
            $current = null;
            foreach ($line as $fragment) {
                $em = $fragment['em'];
                if ($current !== null) {
                    $gap = $fragment['x0'] - $current['x1'];
                    if ($gap <= 0.8 * $em) {
                        $glue = $gap > 0.25 * $em && ! str_ends_with($current['text'], ' ') && ! str_starts_with($fragment['text'], ' ') ? ' ' : '';
                        $current['text'] .= $glue.$fragment['text'];
                        $current['x1'] = max($current['x1'], $fragment['x1']);
                        $current['i'] = min($current['i'], $fragment['i']);

                        continue;
                    }
                    $segments[] = $current;
                }
                $current = ['i' => $fragment['i'], 'x1' => $fragment['x1'], 'text' => $fragment['text']];
            }
            if ($current !== null) {
                $segments[] = $current;
            }
        }
        usort($segments, fn ($left, $right) => $left['i'] <=> $right['i']);

        $text = implode("\n", array_map(fn ($segment) => preg_replace(['/\t/u', '/ {3,}/u'], ['  ', '  '], trim($segment['text'])), $segments));

        return preg_replace("/\n{2,}/", "\n", $text)."\n";
    }

    /**
     * Строка PDF → [UTF-8, ширина в долях кегля] через карту и ширины глифов шрифта.
     *
     * @return array{0: string, 1: float}
     */
    private function decode(array $token, array $font): array
    {
        if ($token[0] !== 'str' && $token[0] !== 'hex') {
            return ['', 0.0];
        }
        $bytes = $token[1];
        $width = $font['width'];
        $map = $font['map'];
        $out = '';
        $advance = 0.0;
        for ($i = 0, $length = strlen($bytes); $i + $width <= $length; $i += $width) {
            $raw = substr($bytes, $i, $width);
            $code = strtoupper(bin2hex($raw));
            $advance += ($font['widths'][$width === 1 ? ord($raw) : hexdec($code)] ?? $font['dw']) / 1000;
            if (isset($map[$code])) {
                $out .= $map[$code];
            } elseif ($width === 1) {
                $byte = ord($raw);
                $out .= $byte >= 32 ? mb_convert_encoding(chr($byte), 'UTF-8', 'Windows-1252') : '';
            }
        }

        return [$out, $advance];
    }

    /** @return \Generator<array{0: string, 1: mixed}> */
    private function tokens(string $stream): \Generator
    {
        $length = strlen($stream);
        $i = 0;
        while ($i < $length) {
            $char = $stream[$i];
            if (ctype_space($char)) {
                $i++;

                continue;
            }
            if ($char === '%') {
                $end = strcspn($stream, "\r\n", $i);
                $i += $end;

                continue;
            }
            if ($char === '(') {
                $end = $this->skipString($stream, $i);
                yield ['str', $this->literal(substr($stream, $i + 1, $end - $i - 1))];
                $i = $end + 1;

                continue;
            }
            if ($char === '<' && ($stream[$i + 1] ?? '') !== '<') {
                $end = strpos($stream, '>', $i);
                $end = $end === false ? $length : $end;
                $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($stream, $i + 1, $end - $i - 1));
                yield ['hex', (string) hex2bin(strlen($hex) % 2 ? $hex.'0' : $hex)];
                $i = $end + 1;

                continue;
            }
            if ($char === '[') {
                [$items, $i] = $this->array($stream, $i + 1);
                yield ['arr', $items];

                continue;
            }
            if ($char === '<' || $char === '>') {
                // словарь внутри потока (BDC/BI) — пропускаем
                if (substr($stream, $i, 2) === '<<') {
                    $i = $this->matchDict($stream, $i) + 2;
                } else {
                    $i++;
                }
                yield ['dict', null];

                continue;
            }
            if ($char === '/') {
                preg_match('/\G\/[^\s\/\[\]<>()%{}]*/', $stream, $match, 0, $i);
                yield ['name', $match[0]];
                $i += strlen($match[0]);

                continue;
            }
            if (preg_match('/\G[-+]?(?:\d+\.?\d*|\.\d+)/', $stream, $match, 0, $i)) {
                yield ['num', $match[0]];
                $i += strlen($match[0]);

                continue;
            }
            if (preg_match('/\G[A-Za-z\'"*]+\d?\*?/', $stream, $match, 0, $i)) {
                if ($match[0] === 'BI') {
                    // встроенная картинка: пропускаем до EI
                    $end = strpos($stream, 'EI', $i + 2);
                    $i = $end === false ? $length : $end + 2;

                    continue;
                }
                yield ['op', $match[0]];
                $i += strlen($match[0]);

                continue;
            }
            $i++;
        }
    }

    /** @return array{0: list<array{0: string, 1: string}>, 1: int} */
    private function array(string $stream, int $i): array
    {
        $items = [];
        $length = strlen($stream);
        while ($i < $length) {
            $char = $stream[$i];
            if ($char === ']') {
                return [$items, $i + 1];
            }
            if ($char === '(') {
                $end = $this->skipString($stream, $i);
                $items[] = ['str', $this->literal(substr($stream, $i + 1, $end - $i - 1))];
                $i = $end + 1;

                continue;
            }
            if ($char === '<') {
                $end = strpos($stream, '>', $i);
                $end = $end === false ? $length : $end;
                $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($stream, $i + 1, $end - $i - 1));
                $items[] = ['hex', (string) hex2bin(strlen($hex) % 2 ? $hex.'0' : $hex)];
                $i = $end + 1;

                continue;
            }
            if (preg_match('/\G[-+]?(?:\d+\.?\d*|\.\d+)/', $stream, $match, 0, $i)) {
                $items[] = ['num', $match[0]];
                $i += strlen($match[0]);

                continue;
            }
            $i++;
        }

        return [$items, $length];
    }

    /** Экранирование в строке (…): \n, \(, \\, восьмеричные коды */
    private function literal(string $raw): string
    {
        return preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3}|\r?\n)/', function (array $match) {
            $value = $match[1];
            if (ctype_digit($value)) {
                return chr(octdec($value) & 0xFF);
            }

            return match ($value) {
                'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C",
                '(' => '(', ')' => ')', '\\' => '\\', default => '',
            };
        }, $raw);
    }
}
