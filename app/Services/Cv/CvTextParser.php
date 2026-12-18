<?php

namespace App\Services\Cv;

/**
 * Разбор текста резюме в черновик CV (структура как у POST /me/cvs).
 *
 * Рассчитан на формат hh.uz / hh.ru (выгрузка в PDF/DOCX) на русском, узбекском (латиница)
 * и английском, но работает и с «самодельными» резюме: ищет заголовки разделов, даты
 * «Месяц ГГГГ — Месяц ГГГГ / настоящее время», языки «Название — уровень», контакты.
 * Всё, что не распознано, остаётся пустым — кандидат допишет в редакторе.
 */
class CvTextParser
{
    private const SECTIONS = [
        'desired' => ['желаемая должность', 'желаемая позиция', 'istalgan lavozim', 'kerakli lavozim', 'desired position', 'desired job', 'objective', 'цель'],
        'experience' => ['опыт работы', 'трудовая деятельность', 'места работы', 'ish tajribasi', 'mehnat faoliyati', 'tajriba', 'work experience', 'experience', 'employment history', 'опыт'],
        'education' => ['образование', 'высшее образование', "ta'lim", "ma'lumoti", 'education'],
        'courses' => ['повышение квалификации', 'курсы', 'сертификаты', 'тесты, экзамены', 'malaka oshirish', 'kurslar', 'sertifikatlar', 'professional development', 'courses', 'certifications', 'certificates', 'trainings'],
        'skills' => ['ключевые навыки', 'навыки', 'профессиональные навыки', "asosiy ko'nikmalar", "ko'nikmalar", 'malakalar', 'key skills', 'skills'],
        'languages' => ['знание языков', 'языки', 'иностранные языки', 'tillarni bilish', 'tillar', 'languages', 'language skills'],
        'about' => ['дополнительная информация', 'обо мне', 'о себе', "qo'shimcha ma'lumot", 'men haqimda', "o'zim haqimda", 'additional information', 'about me', 'summary', 'profile'],
        'skip' => ['рекомендации', 'портфолио', 'гражданство, время в пути до работы', 'tavsiyalar', 'references'],
    ];

    /** Месяцы → номер (рус., узб. лат./кир., англ.; включая падежные формы) */
    private const MONTHS = [
        'январ' => 1, 'феврал' => 2, 'март' => 3, 'апрел' => 4, 'ма[йя]' => 5, 'июн' => 6, 'июл' => 7, 'август' => 8, 'сентябр' => 9, 'октябр' => 10, 'ноябр' => 11, 'декабр' => 12,
        'yanvar' => 1, 'fevral' => 2, 'mart' => 3, 'aprel' => 4, 'may' => 5, 'iyun' => 6, 'iyul' => 7, 'avgust' => 8, 'sentabr' => 9, 'oktabr' => 10, 'noyabr' => 11, 'dekabr' => 12,
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'june' => 6, 'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        'янв' => 1, 'фев' => 2, 'апр' => 4, 'авг' => 8, 'сен' => 9, 'окт' => 10, 'ноя' => 11, 'дек' => 12,
    ];

    private const PRESENT = '(?:настоящее\s+время|по\s+настоящее\s+время|наст\.?\s*время|сейчас|по\s+н\.?\s*в\.?|hozirgi\s+vaqtgacha|hozirgi\s+vaqt|hozirgacha|hozir|present|now|current|till\s+now|to\s+date|ҳозирги\s+вақтгача|ҳозирги\s+вақт)';

    private const CITIES = ['ташкент', 'toshkent', 'tashkent', 'самарканд', 'samarqand', 'samarkand', 'бухара', 'buxoro', 'bukhara', 'андижан', 'andijon', 'andijan', 'наманган', 'namangan', 'фергана', "farg'ona", 'fergana', 'нукус', 'nukus', 'карши', 'qarshi', 'термез', 'termiz', 'termez', 'навои', 'navoiy', 'navoi', 'джизак', 'jizzax', 'jizzakh', 'гулистан', 'guliston', 'gulistan', 'ургенч', 'urganch', 'urgench', 'коканд', "qo'qon", 'kokand', 'маргилан', "marg'ilon", 'чирчик', 'chirchiq', 'алмалык', 'olmaliq', 'ангрен', 'angren', 'зарафшан', 'zarafshon', 'москва', 'moscow', 'алматы', 'almaty', 'дубай', 'dubai', 'стамбул', 'istanbul', 'сеул', 'seoul', 'лондон', 'london'];

    private const DEGREES = [
        'бакалавр' => 'Бакалавр', 'магистр' => 'Магистр', 'специалист' => 'Специалист', 'кандидат наук' => 'Кандидат наук', 'доктор наук' => 'Доктор наук', 'phd' => 'PhD', 'mba' => 'MBA',
        'bakalavr' => 'Bakalavr', 'magistr' => 'Magistr', 'magistratura' => 'Magistr', 'bakalavriat' => 'Bakalavr', 'doktorantura' => 'PhD',
        'bachelor' => 'Bachelor', "bachelor's" => 'Bachelor', 'master' => 'Master', "master's" => 'Master',
    ];

    private const INSTITUTION = '(?:университет[а-я]*|институт[а-я]*|академи[а-я]+|колледж[а-я]*|техникум[а-я]*|лице[йя]|школ[аы]|universiteti|universitet|instituti|institut|akademiyasi|akademiya|kolleji|kollej|texnikumi|litseyi|filiali|university|institute|academy|college|school)';

    /**
     * @return array{cv: array<string, mixed>, notes: list<string>, found: list<string>, chars: int}
     */
    public function parse(string $text): array
    {
        $lines = $this->lines($text);
        $sections = $this->split($lines);

        $personal = $this->personal($sections['header'] ?? [], $text);
        $experiences = $this->experiences($sections['experience'] ?? []);
        $education = $this->education($sections['education'] ?? []);
        $certifications = $this->courses($sections['courses'] ?? []);
        [$skillsFromBlock, $languagesFromBlock, $about] = $this->skillsBlock($sections['skills'] ?? []);
        $skills = $this->skills(array_merge($skillsFromBlock, $sections['skills_only'] ?? []));
        $languages = $this->languages(array_merge($languagesFromBlock, $sections['languages'] ?? []));
        $summary = $this->summary(array_merge($about, $sections['about'] ?? []));

        $personal['headline'] = $this->headline($sections['desired'] ?? []) ?? ($experiences[0]['position'] ?? '') ?: '';
        $personal['headline'] = $this->cut($personal['headline'], 150);

        $cv = [
            'title' => $this->cut($personal['headline'] !== '' ? $personal['headline'] : ($personal['full_name'] !== '' ? $personal['full_name'] : 'Импортированное CV'), 120),
            'template' => 'classic',
            'personal' => $personal,
            'summary' => $summary,
            'experiences' => array_slice($experiences, 0, 30),
            'education' => array_slice($education, 0, 15),
            'skills' => array_slice($skills, 0, 60),
            'languages' => array_slice($languages, 0, 15),
            'certifications' => array_slice($certifications, 0, 30),
            'projects' => [],
        ];

        $notes = [];
        foreach (['full_name', 'headline', 'email', 'phone'] as $field) {
            if ($personal[$field] === '') {
                $notes[] = "missing:{$field}";
            }
        }
        foreach (['experience' => 'experiences', 'education' => 'education', 'skills' => 'skills', 'languages' => 'languages'] as $note => $key) {
            if ($cv[$key] === []) {
                $notes[] = "missing:{$note}";
            }
        }

        $found = [
            'ism:'.($personal['full_name'] !== '' ? 1 : 0),
            'lavozim:'.($personal['headline'] !== '' ? 1 : 0),
            'email:'.($personal['email'] !== '' ? 1 : 0),
            'telefon:'.($personal['phone'] !== '' ? 1 : 0),
            'experience:'.count($cv['experiences']),
            'education:'.count($cv['education']),
            'skills:'.count($cv['skills']),
            'languages:'.count($cv['languages']),
        ];

        return ['cv' => $cv, 'notes' => $notes, 'found' => $found, 'chars' => mb_strlen($text)];
    }

    // ---------- строки и разделы

    /** @return list<string> */
    private function lines(string $text): array
    {
        $text = str_replace(['’', 'ʼ', '‘', '`', 'ʻ', '´'], "'", $text);
        $result = [];
        foreach (preg_split('/\n/u', $text) ?: [] as $line) {
            $line = preg_replace(['/^\s*#{1,6}\s+/u', '/\*\*|__/u', '/^\s*[•●▪◦·\-*]\s+(?=\S)/u'], ['', '', ''], $line) ?? $line;
            $line = trim(preg_replace('/[ ]{3,}/u', '  ', $line) ?? $line);
            if ($line === '' || $this->isNoise($line)) {
                continue;
            }
            $result[] = $line;
        }

        return $result;
    }

    /** Колонтитулы hh: «Резюме обновлено …», «Юсупов Шерзод • Резюме обновлено», номера страниц */
    private function isNoise(string $line): bool
    {
        return (bool) preg_match('/^(резюме обновлено|rezyume yangilangan|resume updated|страница\s+\d|page\s+\d|\d+\s*(из|of|\/)\s*\d+$)|•\s*(резюме обновлено|resume updated)/iu', $line);
    }

    /** @return array{0: string, 1: string}|null [ключ раздела, остаток строки после заголовка] */
    private function heading(string $line): ?array
    {
        $lower = mb_strtolower($line);
        if (mb_strlen($lower) > 70) {
            return null;
        }
        foreach (self::SECTIONS as $key => $names) {
            foreach ($names as $name) {
                if ($lower === $name || preg_match('/^'.preg_quote($name, '/').'(?:\s*(?:[:—–\-,(]|$)|\s+(?:и|va|and|&)\s)/u', $lower)) {
                    $rest = trim(mb_substr($line, mb_strlen($name)), " :\t");

                    return [$key, $rest];
                }
            }
        }

        return null;
    }

    /** @param list<string> $lines @return array<string, list<string>> */
    private function split(array $lines): array
    {
        $sections = ['header' => []];
        $current = 'header';
        foreach ($lines as $line) {
            $heading = $this->heading($line);
            if ($heading !== null) {
                [$key, $rest] = $heading;
                // «Навыки» / «Знание языков» внутри «Ключевых навыков» — подзаголовки, а не новые разделы
                if ($current === 'skills' && in_array($key, ['skills', 'languages'], true)) {
                    $sections['skills'][] = '@'.$key;

                    continue;
                }
                // «Обо мне» внутри «Дополнительной информации» — подзаголовок
                if ($current === 'about' && $key === 'about') {
                    continue;
                }
                // Слово «Навыки»/«Опыт» в начале обычной строки описания — не заголовок
                if ($rest !== '' && ! preg_match('/^[—–\-]?\s*\d/u', $rest) && in_array($current, ['experience', 'about'], true) && mb_strlen($rest) > 25) {
                    $sections[$current][] = $line;

                    continue;
                }
                $current = $key === 'skills' ? 'skills' : $key;
                $sections[$current] ??= [];
                if ($key === 'skills' && $rest !== '' && ! preg_match('/^\d/u', $rest)) {
                    $sections['skills'][] = $rest;
                }

                continue;
            }
            $sections[$current][] = $line;
        }

        return $sections;
    }

    // ---------- личные данные

    /** @param list<string> $header @return array<string, mixed> */
    private function personal(array $header, string $text): array
    {
        $personal = ['full_name' => '', 'headline' => '', 'photo_url' => null, 'email' => '', 'phone' => '', 'city' => '', 'linkedin' => '', 'github' => '', 'portfolio' => ''];

        if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', $text, $match)) {
            $email = strtolower($match[0]);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $personal['email'] = $this->cut($email, 190);
            }
        }
        if (preg_match('/(?<![\d+])(\+?\s?998[\s\-()]*\d{2}[\s\-()]*\d{3}[\s\-]*\d{2}[\s\-]*\d{2})(?!\d)/u', $text, $match)
            || preg_match('/(?<![\d+])(\+\d[\d\s\-()]{8,18}\d)(?!\d)/u', $text, $match)
            || preg_match('/(?<![\d+])(\(?\d{2}\)?[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2})(?!\d)/u', $text, $match)) {
            $personal['phone'] = $this->phone($match[1]);
        }
        if (preg_match('#(?:https?://)?(?:www\.)?linkedin\.com/[^\s,;)]+#iu', $text, $match)) {
            $personal['linkedin'] = $this->cut($match[0], 255);
        }
        if (preg_match('#(?:https?://)?(?:www\.)?github\.com/[^\s,;)]+#iu', $text, $match)) {
            $personal['github'] = $this->cut($match[0], 255);
        }
        if (preg_match('#(?:https?://)?t\.me/[^\s,;)]+|(?:https?://)?(?:www\.)?behance\.net/[^\s,;)]+#iu', $text, $match)) {
            $personal['portfolio'] = $this->cut($match[0], 255);
        }

        foreach ($header as $index => $line) {
            if ($personal['city'] === '' && preg_match('/^(?:проживает|город|место жительства|yashash joyi|yashash manzili|shahar|manzil|lives in|location|city|address)\s*:\s*(.+)$/iu', $line, $match)) {
                $personal['city'] = $this->cut(trim(explode(',', $match[1])[0]), 120);

                continue;
            }
            if ($personal['full_name'] === '' && $index < 6 && $this->looksLikeName($line)) {
                $name = preg_replace('/\s+/u', ' ', $line) ?? $line;
                if (mb_strtoupper($name) === $name) {
                    $name = mb_convert_case(mb_strtolower($name), MB_CASE_TITLE); // «JOHN SMITH» → «John Smith»
                }
                $personal['full_name'] = $this->cut($name, 150);
            }
        }
        if ($personal['city'] === '') {
            // Город отдельной строкой или в строке контактов: «email | телефон | Tashkent, Uzbekistan»
            foreach ($header as $line) {
                foreach (preg_split('/\s*[|•·]\s*/u', $line) ?: [] as $segment) {
                    $first = trim(explode(',', $segment)[0], ' .');
                    if (mb_strlen($first) < 40 && in_array(mb_strtolower($first), self::CITIES, true)) {
                        $personal['city'] = $first;
                        break 2;
                    }
                }
            }
        }

        return $personal;
    }

    private function looksLikeName(string $line): bool
    {
        if (preg_match('/[\d@:\/]|резюме|resume|rezyume|cv\b/iu', $line)) {
            return false;
        }
        $words = preg_split('/\s+/u', trim($line)) ?: [];
        if (count($words) < 2 || count($words) > 5) {
            return false;
        }
        foreach ($words as $word) {
            if (! preg_match("/^\p{Lu}[\p{L}'\-]*\.?$/u", $word)) {
                return false;
            }
        }

        return true;
    }

    private function phone(string $raw): string
    {
        $digits = preg_replace('/\D/u', '', $raw) ?? '';
        if (strlen($digits) === 9) {
            $digits = '998'.$digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '998')) {
            return sprintf('+998 %s %s %s %s', substr($digits, 3, 2), substr($digits, 5, 3), substr($digits, 8, 2), substr($digits, 10, 2));
        }

        return $this->cut(trim($raw), 40);
    }

    /** @param list<string> $lines */
    private function headline(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (str_contains($line, ':') || str_starts_with($line, '—') || str_starts_with($line, '-')) {
                continue;
            }
            // Зарплата: «15 000 000 сум на руки», «$1500»
            if (preg_match('/\d[\d\s]*(сум|so\'m|som|uzs|usd|руб|\$|€)|^\$?\s*\d/iu', $line)) {
                continue;
            }
            if (mb_strlen($line) <= 150) {
                return $line;
            }
        }

        return null;
    }

    // ---------- даты

    /** Дата «Июнь 2021», «06.2021», «2021-06», «2021» → «YYYY-MM» */
    private function month(string $value): ?string
    {
        $value = mb_strtolower(trim($value));
        if (preg_match('/^(\d{1,2})[.\/](\d{4})$/u', $value, $match) && (int) $match[1] >= 1 && (int) $match[1] <= 12) {
            return sprintf('%04d-%02d', $match[2], $match[1]);
        }
        if (preg_match('/^(\d{4})[.\/\-](\d{1,2})$/u', $value, $match) && (int) $match[2] >= 1 && (int) $match[2] <= 12) {
            return sprintf('%04d-%02d', $match[1], $match[2]);
        }
        if (preg_match('/^([\p{L}\']+)\.?\s+(\d{4})(?:\s*(?:г\.?|года|yil|y\.))?$/u', $value, $match)) {
            $month = $this->monthNumber($match[1]);

            return $month ? sprintf('%04d-%02d', $match[2], $month) : null;
        }
        if (preg_match('/^(\d{4})(?:\s*(?:г\.?|год|yil|y\.))?$/u', $value, $match)) {
            return $match[1].'-01';
        }

        return null;
    }

    private function monthNumber(string $word): ?int
    {
        foreach (self::MONTHS as $stem => $number) {
            if (preg_match('/^'.$stem.'/u', $word)) {
                // «май»/«may» короткие — только целым словом, чтобы «maydon» не стало маем
                if (in_array($stem, ['ма[йя]', 'may'], true) && mb_strlen($word) > 4) {
                    continue;
                }

                return $number;
            }
        }

        return null;
    }

    private const DATE = '(?:[\p{L}\']{3,12}\.?\s+\d{4}|\d{1,2}[.\/]\d{4}|\d{4}[.\/\-]\d{1,2}|\d{4})';

    /**
     * Строка-период «Июнь 2021 — настоящее время» (возможно с хвостом «3 года 7 месяцев»).
     *
     * @return array{start: string, end: ?string, current: bool, open: bool, rest: string}|null open — конец на следующей строке
     */
    private function period(string $line): ?array
    {
        $pattern = '/^('.self::DATE.')\s*(?:[—–\-]+|по|до|to|gacha|dan)\s*(?:('.self::DATE.')|('.self::PRESENT.'))?\s*(.*)$/iu';
        if (! preg_match($pattern, $line, $match)) {
            return null;
        }
        $start = $this->month($match[1]);
        if ($start === null) {
            return null;
        }
        $end = ($match[2] ?? '') !== '' ? $this->month($match[2]) : null;
        $current = ($match[3] ?? '') !== '';
        if (($match[2] ?? '') !== '' && $end === null) {
            return null;
        }

        return ['start' => $start, 'end' => $end, 'current' => $current, 'open' => $end === null && ! $current, 'rest' => trim($match[4] ?? '')];
    }

    private function isDuration(string $line): bool
    {
        return (bool) preg_match('/^(\d+\s*(лет|год[а]?|месяц(ев|а)?|мес\.?|yil|oy|years?|months?|yrs?|mos?)\s*)+$/iu', $line);
    }

    // ---------- опыт

    /** @param list<string> $lines @return list<array<string, mixed>> */
    private function experiences(array $lines): array
    {
        $jobs = [];
        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $period = $this->period($lines[$i]);
            if ($period === null) {
                continue;
            }
            $block = [];
            if ($period['open'] && $i + 1 < $count) {
                $next = $lines[$i + 1];
                if (preg_match('/^'.self::PRESENT.'\s*(.*)$/iu', $next, $match)) {
                    $period['current'] = true;
                    $period['rest'] = trim($match[1]);
                    $i++;
                } elseif (preg_match('/^('.self::DATE.')\s*(.*)$/iu', $next, $match) && ($end = $this->month($match[1])) !== null) {
                    $period['end'] = $end;
                    $period['rest'] = trim($match[2]);
                    $i++;
                }
            }
            // Хвост строки периода: «3 года 7 месяцев» или уже название компании (самодельные резюме)
            $rest = trim(preg_replace('/^(\d+\s*(лет|год[а]?|месяц(ев|а)?|мес\.?|yil|oy|years?|months?)\s*)+/iu', '', $period['rest']) ?? '', ' ,|—–-');
            if ($rest !== '') {
                $block[] = $rest;
            }
            for ($j = $i + 1; $j < $count && $this->period($lines[$j]) === null; $j++) {
                if (! $this->isDuration($lines[$j])) {
                    $block[] = $lines[$j];
                }
            }
            $i = $j - 1;
            $jobs[] = $this->job($block, $period);
        }

        return array_values(array_filter($jobs, fn ($job) => $job['company'] !== '' || $job['position'] !== ''));
    }

    /** @param list<string> $block */
    private function job(array $block, array $period): array
    {
        // Шапка — подряд идущие короткие строки без точки в конце; дальше — описание обязанностей
        $head = [];
        foreach ($block as $line) {
            if (count($head) >= 3 || $this->isProse($line)) {
                break;
            }
            $head[] = $line;
        }
        $description = array_slice($block, count($head));

        $company = $head[0] ?? '';
        $city = '';
        $position = '';
        $rest = array_slice($head, 1);
        if ($rest !== [] && $this->looksLikeLocation($rest[0])) {
            $city = $this->cityOf(array_shift($rest));
        }
        if ($rest !== []) {
            $position = array_shift($rest);
        }
        foreach (array_reverse($rest) as $line) {
            array_unshift($description, $line);
        }
        // «Компания, Город» в одной строке
        if ($city === '' && str_contains($company, ',')) {
            [$name, $tail] = array_map('trim', explode(',', $company, 2));
            if ($this->looksLikeLocation($tail)) {
                $company = $name;
                $city = $this->cityOf($tail);
            }
        }

        $text = trim(implode("\n", $description));
        $text = preg_replace("/(?<![.!?:;])\n(?=\p{Ll})/u", ' ', $text) ?? $text; // склеиваем перенос строк PDF

        return [
            'company' => $this->cut($company, 190),
            'position' => $this->cut($position, 190),
            'city' => $this->cut($city, 120),
            'start' => $period['start'],
            'end' => $period['current'] ? null : $period['end'],
            'current' => $period['current'],
            'description' => $this->cut($text, 4000),
        ];
    }

    private function isProse(string $line): bool
    {
        $words = count(preg_split('/\s+/u', $line) ?: []);

        return $words > 9 || (bool) preg_match('/[.,;:!]$/u', $line) || (bool) preg_match('/^[—–\-•]/u', $line);
    }

    private function looksLikeLocation(string $line): bool
    {
        $lower = mb_strtolower($line);
        if (preg_match('/\b[a-z0-9\-]+\.(uz|ru|com|net|org|kz|io)\b/u', $lower)) {
            return true;
        }
        $first = trim(explode(',', $lower)[0]);
        if (in_array($first, self::CITIES, true)) {
            return true;
        }

        return (bool) preg_match('/(вилоят|viloyat|область|region|tuman|район|г\.\s)/u', $lower) && mb_strlen($line) < 60;
    }

    private function cityOf(string $line): string
    {
        $first = trim(explode(',', $line)[0]);

        return preg_match('/\.(uz|ru|com|net|org|kz|io)\b/iu', $first) ? '' : $first;
    }

    // ---------- образование и курсы

    /** @param list<string> $lines @return list<array<string, mixed>> */
    private function education(array $lines): array
    {
        $items = [];
        $level = '';
        $current = null;
        $flush = function () use (&$items, &$current, &$level) {
            if ($current === null) {
                return;
            }
            $tail = trim(implode(' ', $current['tail']), ' ,');
            $institution = $current['institution'];
            // Специальность, склеенная с названием вуза (DOCX/PDF без переноса строки)
            if (preg_match('/^(.*?'.self::INSTITUTION.')\s+(\p{Lu}.+)$/u', $institution, $match)) {
                $institution = $match[1];
                $tail = trim($match[2].' '.$tail);
            }
            [$field, $degree] = $this->fieldAndDegree($tail);
            $items[] = [
                'institution' => $this->cut(trim($institution, ' ,'), 190),
                'degree' => $this->cut($degree !== '' ? $degree : $level, 120),
                'field' => $this->cut($field, 190),
                'start' => $current['start'],
                'end' => $current['end'],
            ];
            $current = null;
        };

        foreach ($lines as $line) {
            if (preg_match('/^(высшее|неоконченное высшее|среднее специальное|среднее|oliy|tugallanmagan oliy|o\'rta maxsus|o\'rta|higher|secondary|incomplete higher)(\s*\(.*\))?$/iu', $line)) {
                $level = $this->cut($line, 120);

                continue;
            }
            // «2018 Ташкентский финансовый институт», «2014 — 2018 ТГЭУ», «2016» отдельной строкой
            if (preg_match('/^(?:(\d{4})\s*[—–\-]\s*)?(\d{4})(?:\s*(?:г\.?|yil))?\s*(.*)$/u', $line, $match) && (int) $match[2] > 1950 && (int) $match[2] < 2100) {
                $flush();
                $current = ['institution' => trim($match[3]), 'tail' => [], 'start' => $match[1] !== '' ? $match[1].'-09' : '', 'end' => $match[2].'-06'];

                continue;
            }
            if ($current === null) {
                $current = ['institution' => $line, 'tail' => [], 'start' => '', 'end' => null];

                continue;
            }
            if ($current['institution'] === '') {
                $current['institution'] = $line;
            } else {
                $current['tail'][] = $line;
            }
        }
        $flush();

        return array_values(array_filter($items, fn ($item) => $item['institution'] !== ''));
    }

    /** «Банковское дело, Бакалавр» → [field, degree] */
    private function fieldAndDegree(string $tail): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $tail)), fn ($part) => $part !== ''));
        $degree = '';
        foreach ($parts as $index => $part) {
            $key = mb_strtolower($part);
            foreach (self::DEGREES as $word => $label) {
                if ($key === $word || str_starts_with($key, $word.' ')) {
                    $degree = $label;
                    unset($parts[$index]);
                    break 2;
                }
            }
        }

        return [implode(', ', $parts), $degree];
    }

    /** @param list<string> $lines @return list<array<string, string>> */
    private function courses(array $lines): array
    {
        $items = [];
        $current = null;
        foreach ($lines as $line) {
            if (preg_match('/^(\d{4})\s+(.+)$/u', $line, $match) && (int) $match[1] > 1950) {
                if ($current) {
                    $items[] = $current;
                }
                $current = ['name' => $match[2], 'issuer' => '', 'date' => $match[1].'-01', 'url' => ''];

                continue;
            }
            if ($current === null) {
                $current = ['name' => $line, 'issuer' => '', 'date' => '', 'url' => ''];

                continue;
            }
            if ($current['issuer'] === '' && ! str_contains($current['name'], ',')) {
                // hh: «Coursera, Финансовое моделирование в Excel» — организатор, специальность
                $current['issuer'] = trim(explode(',', $line)[0]);
            } elseif ($current['issuer'] === '') {
                $current['name'] .= ' '.$line; // перенос строки внутри PDF
            }
        }
        if ($current) {
            $items[] = $current;
        }
        foreach ($items as &$item) {
            // Название и организатор в одной строке: «Финансовое моделирование Coursera, …»
            if ($item['issuer'] === '' && str_contains($item['name'], ',')) {
                $words = preg_split('/\s+/u', trim(explode(',', $item['name'])[0])) ?: [];
                $last = end($words);
                if (count($words) > 1 && preg_match('/^\p{Lu}/u', (string) $last)) {
                    array_pop($words);
                    $item['issuer'] = (string) $last;
                }
                $item['name'] = implode(' ', $words);
            }
        }
        unset($item);

        return array_map(fn ($item) => [
            'name' => $this->cut($item['name'], 190),
            'issuer' => $this->cut($item['issuer'], 190),
            'date' => $item['date'],
            'url' => '',
        ], $items);
    }

    // ---------- навыки, языки, о себе

    /**
     * Раздел «Ключевые навыки» hh: подзаголовки «Знание языков» и «Навыки».
     *
     * @param  list<string>  $lines
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private function skillsBlock(array $lines): array
    {
        $skills = [];
        $languages = [];
        $about = [];
        $target = 'skills';
        foreach ($lines as $line) {
            if ($line === '@skills' || $line === '@languages') {
                $target = substr($line, 1);

                continue;
            }
            // Строка языка попадает в языки, даже если подзаголовка нет
            if ($this->language($line) !== null) {
                $languages[] = $line;

                continue;
            }
            if ($target === 'languages') {
                $target = 'skills';
            }
            $skills[] = $line;
        }

        return [$skills, $languages, $about];
    }

    /** @param list<string> $lines @return list<array{name: string}> */
    private function skills(array $lines): array
    {
        $names = [];
        foreach ($lines as $line) {
            if ($this->language($line) !== null) {
                continue;
            }
            $parts = preg_split('/\s{2,}|\t|[,;•·|]|\s+[—–]\s+/u', $line) ?: [];
            if (count($parts) === 1 && count(preg_split('/\s+/u', $line) ?: []) > 4) {
                $parts = $this->splitWords($line);
            }
            foreach ($parts as $part) {
                $part = trim($part, " .\t");
                if ($part === '' || mb_strlen($part) > 80 || preg_match('/^(навыки|skills|ko\'nikmalar)$/iu', $part)) {
                    continue;
                }
                $names[mb_strtolower($part)] ??= $part;
            }
        }

        return array_values(array_map(fn ($name) => ['name' => $name], $names));
    }

    /** «Кредитный анализ Excel МСФО» без разделителей: слово со строчной буквы — продолжение предыдущего */
    private function splitWords(string $line): array
    {
        $parts = [];
        foreach (preg_split('/\s+/u', $line) ?: [] as $word) {
            $previous = $parts === [] ? '' : $parts[count($parts) - 1];
            // строчное слово — продолжение («Кредитный анализ»), «BI» после латиницы — «Power BI»
            if ($parts !== [] && (preg_match('/^\p{Ll}/u', $word) || (preg_match('/^[A-Z]{2,3}$/', $word) && preg_match('/[a-z]$/', $previous)))) {
                $parts[count($parts) - 1] .= ' '.$word;
            } else {
                $parts[] = $word;
            }
        }

        return $parts;
    }

    /** «Русский — C2 — В совершенстве», «Узбекский — Родной», «English (B2)», «Ingliz tili: B1» */
    private function language(string $line): ?array
    {
        if (! preg_match('/^([\p{L}\' \-]{2,40}?)\s*(?:[—–\-:]|\()\s*(.+?)\)?$/u', $line, $match)) {
            return null;
        }
        $name = trim($match[1]);
        $levelText = mb_strtolower($match[2]);
        $level = null;
        if (preg_match('/\b([abc][12])\b/iu', $levelText, $cefr)) {
            $level = strtoupper($cefr[1]);
        } elseif (preg_match('/^(родной|ona tili|native|mother tongue|она тили|ona tilim)/u', $levelText)) {
            $level = 'native';
        } elseif (preg_match('/^(свободно|в совершенстве|erkin|mukammal|fluent|proficient)/u', $levelText)) {
            $level = 'C1';
        } elseif (preg_match('/^(продвинутый|advanced|yuqori)/u', $levelText)) {
            $level = 'C1';
        } elseif (preg_match('/^(средне-продвинутый|выше среднего|upper|o\'rtadan yuqori)/u', $levelText)) {
            $level = 'B2';
        } elseif (preg_match('/^(средний|intermediate|o\'rta)/u', $levelText)) {
            $level = 'B1';
        } elseif (preg_match('/^(базовый|начальный|basic|elementary|beginner|boshlang\'ich|pre-intermediate)/u', $levelText)) {
            $level = 'A2';
        }
        if ($level === null || ! $this->isLanguageName($name)) {
            return null;
        }

        return ['name' => $this->cut($name, 60), 'level' => $level];
    }

    private function isLanguageName(string $name): bool
    {
        return (bool) preg_match('/^(русск|узбек|английск|немецк|французск|испанск|итальянск|китайск|корейск|японск|турецк|арабск|казахск|кыргызск|киргизск|таджикск|туркменск|персидск|хинди|каракалпакск|o\'zbek|uzbek|rus|ingliz|nemis|fransuz|ispan|italyan|xitoy|koreys|yapon|turk|arab|qozoq|qirg\'iz|tojik|turkman|fors|qoraqalpoq|english|russian|german|french|spanish|italian|chinese|korean|japanese|turkish|arabic|kazakh|kyrgyz|tajik|turkmen|persian|hindi|karakalpak)/iu', $name);
    }

    /** @param list<string> $lines @return list<array{name: string, level: string}> */
    private function languages(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $language = $this->language($line);
            if ($language !== null) {
                $result[mb_strtolower($language['name'])] ??= $language;
            }
        }

        return array_values($result);
    }

    /** @param list<string> $lines */
    private function summary(array $lines): string
    {
        $lines = array_filter($lines, fn ($line) => ! preg_match('/^(обо мне|о себе|men haqimda|about me)$/iu', $line));
        $text = trim(implode("\n", $lines));
        $text = preg_replace("/(?<![.!?:;])\n(?=\p{Ll})/u", ' ', $text) ?? $text;

        return $this->cut($text, 2000);
    }

    private function cut(string $value, int $max): string
    {
        $value = trim($value);

        return mb_strlen($value) > $max ? rtrim(mb_substr($value, 0, $max - 1)).'…' : $value;
    }
}
