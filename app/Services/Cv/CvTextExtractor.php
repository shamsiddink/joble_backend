<?php

namespace App\Services\Cv;

use Illuminate\Http\UploadedFile;

/**
 * Текст из файла резюме: PDF, DOCX или TXT. Без внешних пакетов; pdftotext (poppler) берётся,
 * только если встроенный разбор PDF ничего не нашёл, а утилита есть в системе.
 */
class CvTextExtractor
{
    /** Не разбираем больше — резюме столько не бывает, а парсер должен оставаться быстрым */
    public const MAX_CHARS = 60000;

    public function __construct(private PdfText $pdf) {}

    public function fromUpload(UploadedFile $file): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());

        return $this->fromBytes($bytes, $extension);
    }

    public function fromBytes(string $bytes, string $extension): string
    {
        $text = match (true) {
            str_starts_with(ltrim($bytes), '%PDF') => $this->pdf($bytes),
            str_starts_with($bytes, "PK\x03\x04") => $this->docx($bytes),
            default => in_array($extension, ['pdf', 'docx'], true) ? '' : $this->plain($bytes),
        };

        return mb_substr($this->normalize($text), 0, self::MAX_CHARS);
    }

    public function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}", "\f", "\u{00A0}", "\u{202F}"], ["\n", "\n", "\n", "\n", "\n", ' ', ' '], $text);
        $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
        $text = preg_replace('/[^\S\n]*\t[^\S\n]*/u', '  ', $text) ?? $text;
        $text = preg_replace('/[ ]+\n/u', "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private function pdf(string $bytes): string
    {
        try {
            $text = $this->pdf->extract($bytes);
        } catch (\Throwable) {
            $text = '';
        }
        if (mb_strlen(trim($text)) >= 40) {
            return $text;
        }

        return $this->pdftotext($bytes) ?? $text;
    }

    private function pdftotext(string $bytes): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }
        $binary = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
        if ($binary === '') {
            return null;
        }
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $bytes);
        try {
            $process = proc_open([$binary, '-enc', 'UTF-8', '-l', '30', $path, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (! is_resource($process)) {
                return null;
            }
            $out = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            return proc_close($process) === 0 ? (string) $out : null;
        } finally {
            @unlink($path);
        }
    }

    /** DOCX: абзацы word/document.xml, табуляции и переносы строк внутри абзаца, ячейки таблиц */
    private function docx(string $bytes): string
    {
        if (! class_exists(\ZipArchive::class)) {
            return '';
        }
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $bytes);
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path) !== true) {
                return '';
            }
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            @unlink($path);
        }
        if ($xml === '' || strlen($xml) > 20_000_000) {
            return '';
        }

        $xml = preg_replace('#<w:tab/>|<w:tab\s[^>]*/>#', "\t", $xml) ?? $xml;
        $xml = preg_replace('#<w:(br|cr)\b[^>]*/>#', "\n", $xml) ?? $xml;
        $xml = preg_replace('#</w:p>#', "\n", $xml) ?? $xml;
        $xml = preg_replace('#</w:tc>#', "\t", $xml) ?? $xml;
        // Удалённый текст правок и служебные поля в текст не попадают
        $xml = preg_replace('#<w:delText\b[^>]*>.*?</w:delText>|<w:instrText\b[^>]*>.*?</w:instrText>#s', '', $xml) ?? $xml;
        $text = strip_tags($xml);

        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** TXT: UTF-8 (с BOM или без), UTF-16 по BOM, иначе Windows-1251 */
    private function plain(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return substr($bytes, 3);
        }
        if (str_starts_with($bytes, "\xFF\xFE")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($bytes, "\xFE\xFF")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }
        if (str_contains(substr($bytes, 0, 4096), "\0")) {
            return ''; // двоичный файл, а не текст
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }

        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1251');
    }
}
