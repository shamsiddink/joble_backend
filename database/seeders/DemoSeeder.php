<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\OfferIndexer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Демо-данные: 3 пользователя, 24 вымышленные компании, ~3000 вакансий по всему Узбекистану.
 * Генерация детерминированная (mt_srand), без Faker — работает и без dev-зависимостей.
 *
 *   admin@jobflow.uz / password      — модератор
 *   employer@jobflow.uz / password   — владелец трёх компаний
 *   candidate@jobflow.uz / password  — кандидат с профилем, закладками и откликами
 */
class DemoSeeder extends Seeder
{
    private const OFFERS = 3000;

    private const COMPANIES = [
        'Registan Labs', 'Amudarya Tech', 'Chorsu Systems', 'Oqsaroy Digital', 'Zarafshan Cloud', 'Navruz Apps',
        'Afrosiyob AI', 'Tumaris Software', 'Khiva Code', 'Bukhara Bytes', 'Chimgan Dev', 'Sayhun Soft',
        'Nurota Analytics', 'Kokand Labs', 'Termez Tech', 'Aral Studio', 'Qizilqum Systems', 'Mirzo Pay',
        'Sarbon Fintech', 'Yashnobod Games', 'Ulugbek Research', 'Kamalak Commerce', 'Shosh Logistics', 'Boysun Bank Tech',
    ];

    // Вес города при распределении вакансий
    private const CITY_WEIGHTS = [
        'tashkent' => 60, 'samarkand' => 8, 'bukhara' => 5, 'andijan' => 4, 'fergana' => 4, 'namangan' => 4,
        'nukus' => 3, 'karshi' => 3, 'urgench' => 2, 'navoi' => 2, 'termez' => 2, 'jizzakh' => 1, 'gulistan' => 1,
        'nurafshon' => 1, 'chirchiq' => 1,
    ];

    // Вилка в USD/мес по уровню
    private const SALARY_USD = [
        'intern' => [300, 600], 'junior' => [600, 1200], 'mid' => [1200, 2500],
        'senior' => [2500, 4500], 'lead' => [3500, 6000], 'manager' => [3000, 5500],
    ];

    private const ROLES = [
        'javascript' => ['Frontend Developer', 'React Developer', 'Node.js Developer', 'Fullstack Developer (JS)'],
        'html' => ['Layout Designer', 'Frontend Developer (HTML/CSS)'],
        'php' => ['PHP Developer', 'Laravel Developer', 'Backend Developer (PHP)'],
        'ruby' => ['Ruby on Rails Developer'],
        'python' => ['Python Developer', 'Django Developer', 'Backend Engineer (Python)'],
        'java' => ['Java Developer', 'Spring Boot Engineer', 'Kotlin Developer'],
        'dotnet' => ['.NET Developer', 'C# Developer'],
        'go' => ['Go Developer', 'Golang Backend Engineer'],
        'c' => ['C++ Developer', 'Embedded Engineer'],
        'mobile' => ['iOS Developer', 'Android Developer', 'Flutter Developer'],
        'testing' => ['QA Engineer', 'QA Automation Engineer', 'Manual Tester'],
        'devops' => ['DevOps Engineer', 'SRE', 'Platform Engineer'],
        'admin' => ['System Administrator', 'Network Engineer'],
        'ux-ui' => ['UX/UI Designer', 'Product Designer'],
        'pm' => ['Project Manager', 'Product Manager', 'Scrum Master'],
        'game' => ['Unity Developer', 'Game Designer'],
        'analytics' => ['Data Analyst', 'BI Analyst', 'Business Analyst'],
        'data' => ['Data Engineer', 'Database Administrator'],
        'ai' => ['ML Engineer', 'Data Scientist', 'LLM Engineer'],
        'security' => ['Security Engineer', 'Pentester', 'SOC Analyst'],
        'erp' => ['1C Developer', 'SAP Consultant'],
        'architecture' => ['Solution Architect', 'Software Architect'],
        'support' => ['IT Support Specialist', 'Helpdesk Engineer'],
        'banking' => ['ABS Developer', 'Core Banking Engineer', 'Payments Developer', 'AML Analyst', 'Oracle PL/SQL Developer'],
        'other' => ['Technical Writer', 'Integration Engineer'],
    ];

    private const HEADS = [
        'javascript' => 'Frontend', 'html' => 'Frontend', 'php' => 'Backend', 'ruby' => 'Backend', 'python' => 'Backend',
        'java' => 'Backend', 'dotnet' => 'Backend', 'go' => 'Backend', 'c' => 'Embedded', 'mobile' => 'Mobile',
        'testing' => 'QA', 'devops' => 'DevOps', 'admin' => 'IT Infrastructure', 'ux-ui' => 'Design', 'pm' => 'Delivery',
        'game' => 'Game Development', 'analytics' => 'Analytics', 'data' => 'Data', 'ai' => 'AI', 'security' => 'Security',
        'erp' => 'ERP', 'architecture' => 'Architecture', 'support' => 'Support', 'banking' => 'Banking IT', 'other' => 'Engineering',
    ];

    public function run(OfferIndexer $indexer): void
    {
        mt_srand(20260922);

        $admin = User::updateOrCreate(['email' => 'admin@jobflow.uz'], ['full_name' => 'Admin', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $employer = User::updateOrCreate(['email' => 'employer@jobflow.uz'], ['full_name' => 'Aziza Karimova', 'password' => 'password']);
        $candidate = User::updateOrCreate(['email' => 'candidate@jobflow.uz'], ['full_name' => 'Jamshid Rahimov', 'password' => 'password']);

        if (DB::table('offers')->exists()) {
            $this->command?->warn('Offers already exist — demo offers are not re-seeded.');

            return;
        }

        $tenantIds = $this->tenants($employer->id);
        $companyIds = $this->companies($employer->id, $tenantIds);
        $this->offers($companyIds, $employer->id);

        $this->command?->info('Recalculating salaries and search index...');
        $indexer->recalcSalary();
        $indexer->rebuildSearch();
        $indexer->refreshCounters();

        $this->candidate($candidate->id);
        $this->resume($candidate->id);
    }

    /**
     * Два рабочих пространства: у работодателя своё, остальные компании — в общем.
     *
     * @return list<int>
     */
    private function tenants(int $employerId): array
    {
        $ids = [];
        foreach ([['amudarya-group', 'Amudarya Group'], ['silk-road-talents', 'Silk Road Talents']] as [$slug, $name]) {
            $ids[] = DB::table('tenants')->insertGetId([
                'slug' => $slug, 'name' => $name, 'status' => 'active',
                'settings' => json_encode(['locale' => 'ru']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('tenant_members')->insert([
            ['tenant_id' => $ids[0], 'user_id' => $employerId, 'role' => 'owner'],
            ['tenant_id' => $ids[1], 'user_id' => $employerId, 'role' => 'recruiter'],
        ]);

        return $ids;
    }

    /** @return list<int> */
    private function companies(int $employerId, array $tenantIds): array
    {
        $ids = [];
        foreach (self::COMPANIES as $i => $name) {
            $ids[] = DB::table('companies')->insertGetId([
                // Первые три компании — в пространстве работодателя, остальные во втором
                'tenant_id' => $i < 3 ? $tenantIds[0] : $tenantIds[1],
                'slug' => Str::slug($name),
                'name' => $name,
                'legal_name' => "\"{$name}\" MChJ",
                'website' => 'https://'.Str::slug($name, '').'.example.uz',
                'description' => "{$name} — вымышленная компания для демо-данных jobflow.uz.",
                'size_range' => ['11-50', '51-200', '201-1000', '1000+'][$i % 4],
                'status' => 'active',
                'verified_at' => $i % 3 === 0 ? now() : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // employer@jobflow.uz владеет первыми тремя компаниями
        foreach (array_slice($ids, 0, 3) as $companyId) {
            DB::table('company_members')->insert(['company_id' => $companyId, 'user_id' => $employerId, 'role' => 'owner']);
        }

        return $ids;
    }

    private function offers(array $companyIds, int $employerId): void
    {
        $tenantByCompany = DB::table('companies')->pluck('tenant_id', 'id');
        $categories = DB::table('categories')->pluck('id', 'slug');
        $skillsByCategory = DB::table('skills')->get()->groupBy('category_id');
        $types = DB::table('employment_types')->pluck('id', 'code');
        $cities = DB::table('cities')->whereIn('slug', array_keys(self::CITY_WEIGHTS))->get()->keyBy('slug');
        $categoryWeights = array_fill_keys(array_keys(self::ROLES), 3) + [];
        foreach (['javascript' => 12, 'python' => 8, 'java' => 7, 'php' => 7, 'testing' => 6, 'devops' => 5, 'banking' => 5, 'mobile' => 5, 'data' => 4, 'analytics' => 4] as $slug => $w) {
            $categoryWeights[$slug] = $w;
        }

        $nextId = (int) DB::table('offers')->max('id') + 1;
        $offers = $salaries = $locations = $offerSkills = [];

        for ($n = 0; $n < self::OFFERS; $n++, $nextId++) {
            $category = $this->weighted($categoryWeights);
            $level = $this->weighted(['intern' => 4, 'junior' => 18, 'mid' => 38, 'senior' => 28, 'lead' => 7, 'manager' => 5]);
            $mode = $this->weighted(['office' => 45, 'hybrid' => 38, 'remote' => 17]);
            $companyId = $companyIds[array_rand($companyIds)];
            $publishedAt = now()->subMinutes(mt_rand(10, 30 * 24 * 60));
            $status = $this->weighted(['published' => 94, 'moderation' => 2, 'draft' => 2, 'closed' => 2]);
            $role = self::ROLES[$category][array_rand(self::ROLES[$category])];
            $title = $level === 'manager'
                ? 'Head of '.self::HEADS[$category]
                : trim((in_array($level, ['junior', 'senior', 'lead'], true) ? ucfirst($level).' ' : ($level === 'intern' ? 'Intern ' : '')).$role);
            $categorySkills = ($skillsByCategory[$categories[$category]] ?? collect())->shuffle()->take(mt_rand(2, 5));

            $benefits = ['dms', 'courses', 'flexible_hours', 'equipment', 'lunch', 'sport'];
            shuffle($benefits);

            $offers[] = [
                'id' => $nextId,
                'tenant_id' => $tenantByCompany[$companyId] ?? null,
                // Подробности вакансии
                'responsibilities' => "- Разработка и поддержка сервисов\n- Код-ревью\n- Участие в архитектурных решениях",
                'requirements' => "- Опыт от ".($level === 'intern' ? '0' : ($level === 'junior' ? '1' : '3'))." лет\n- Уверенное знание стека\n- Умение писать тесты",
                'nice_to_have' => $n % 3 === 0 ? '- Опыт в финтехе' : null,
                'benefits' => json_encode(array_slice($benefits, 0, mt_rand(2, 4))),
                'languages' => json_encode([['code' => 'en', 'level' => ['A2', 'B1', 'B2', 'C1'][mt_rand(0, 3)]]]),
                'interview_steps' => json_encode(['HR screening', 'Tech interview', 'Final']),
                'work_schedule' => ['5/2', 'flexible', '5/2'][mt_rand(0, 2)],
                'hours_per_week' => $n % 17 === 0 ? 20 : 40,
                'probation_months' => [0, 1, 3][mt_rand(0, 2)],
                'vacancies_count' => mt_rand(1, 3),
                'team_size' => mt_rand(3, 40),
                'education_level' => ['none', 'bachelor', 'secondary'][mt_rand(0, 2)],
                'travel_required' => ['never', 'never', 'sometimes'][mt_rand(0, 2)],
                'accepts_students' => $level === 'intern',
                'accepts_disabled' => $n % 5 === 0,
                'public_id' => (string) Str::uuid7($publishedAt),
                'slug' => Str::limit(Str::slug($title.' '.self::COMPANIES[array_search($companyId, $companyIds, true)]), 190, ''),
                'company_id' => $companyId,
                'category_id' => $categories[$category],
                'created_by' => $employerId,
                'title' => $title,
                'description' => $this->description($title, $categorySkills->pluck('name')->all(), $mode),
                'experience_level' => $level,
                'work_mode' => $mode,
                'work_type' => $level === 'intern' ? 'practice' : ($n % 17 === 0 ? 'part_time' : 'full_time'),
                'status' => $status,
                'apply_method' => $n % 25 === 0 ? 'external' : 'internal',
                'apply_url' => $n % 25 === 0 ? 'https://careers.example.uz/jobs/'.$nextId : null,
                'featured_until' => $n % 33 === 0 ? now()->addDays(7) : null,
                'published_at' => in_array($status, ['published', 'closed'], true) ? $publishedAt : null,
                'expires_at' => in_array($status, ['published', 'closed'], true) ? $publishedAt->copy()->addDays(30) : null,
                'views_count' => mt_rand(0, 900),
                'created_at' => $publishedAt, 'updated_at' => $publishedAt,
            ];

            // Зарплата: 18% — не указана; валюта UZS/USD/EUR; иногда две вилки (permanent + b2b)
            [$lo, $hi] = self::SALARY_USD[$level];
            $minUsd = mt_rand($lo, (int) (($lo + $hi) / 2));
            $maxUsd = mt_rand(max($minUsd + 100, (int) (($lo + $hi) / 2)), $hi);
            $currency = $this->weighted(['UZS' => 50, 'USD' => 42, 'EUR' => 8]);
            $undisclosed = mt_rand(1, 100) <= 18;
            $typeCodes = $level === 'intern' ? ['internship'] : (mt_rand(1, 100) <= 15 ? ['permanent', 'b2b'] : [$this->weighted(['permanent' => 75, 'b2b' => 15, 'contract' => 10])]);
            foreach ($typeCodes as $k => $code) {
                $factor = $k === 1 ? 1.15 : 1.0; // B2B обычно выше
                $salaries[] = [
                    'offer_id' => $nextId,
                    'employment_type_id' => $types[$code],
                    'currency_code' => $currency,
                    'amount_min' => $undisclosed ? null : $this->money($minUsd * $factor, $currency),
                    'amount_max' => $undisclosed ? null : $this->money($maxUsd * $factor, $currency),
                    'period' => 'month',
                    'is_gross' => $code !== 'b2b',
                ];
            }

            // Локации: у remote их нет, у 10% офисных — две
            if ($mode !== 'remote') {
                $slugs = [$this->weighted(self::CITY_WEIGHTS)];
                if (mt_rand(1, 10) === 1) {
                    $slugs[] = $this->weighted(self::CITY_WEIGHTS);
                }
                foreach (array_values(array_unique($slugs)) as $k => $slug) {
                    $city = $cities[$slug];
                    $spread = $slug === 'tashkent' ? 0.06 : 0.025;
                    $locations[] = [
                        'offer_id' => $nextId,
                        'city_id' => $city->id,
                        'address' => null,
                        'lat' => round($city->lat + (mt_rand(-1000, 1000) / 1000) * $spread, 6),
                        'lng' => round($city->lng + (mt_rand(-1000, 1000) / 1000) * $spread * 1.3, 6),
                        'is_primary' => $k === 0,
                    ];
                }
            }

            foreach ($categorySkills->values() as $k => $skill) {
                $offerSkills[] = [
                    'offer_id' => $nextId, 'skill_id' => $skill->id,
                    'level' => mt_rand(2, 5), 'is_required' => $k < 3, 'sort' => $k,
                ];
            }
        }

        foreach ([['offers', $offers], ['offer_salaries', $salaries], ['offer_locations', $locations], ['offer_skills', $offerSkills]] as [$table, $rows]) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
        DB::statement("SELECT setval(pg_get_serial_sequence('offers', 'id'), (SELECT max(id) FROM offers))");

        $this->command?->info(count($offers).' offers seeded.');
    }

    private function candidate(int $userId): void
    {
        $tashkent = DB::table('cities')->where('slug', 'tashkent')->value('id');
        DB::table('candidate_profiles')->insertOrIgnore([
            'user_id' => $userId, 'headline' => 'Backend developer (PHP, Python)', 'experience_level' => 'mid',
            'city_id' => $tashkent, 'desired_salary' => 2000, 'desired_currency' => 'USD', 'open_to_remote' => true,
            'about' => 'Демо-профиль кандидата.', 'links' => json_encode(['github' => 'https://github.com/example']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['php' => 4, 'laravel' => 4, 'python' => 3, 'postgresql' => 3] as $slug => $level) {
            $skillId = DB::table('skills')->where('slug', $slug)->value('id');
            DB::table('candidate_skills')->insertOrIgnore(['user_id' => $userId, 'skill_id' => $skillId, 'level' => $level]);
        }

        $offers = DB::table('offers')->where('status', 'published')->orderByDesc('published_at')->limit(5)->pluck('id');
        foreach ($offers as $offerId) {
            DB::table('bookmarks')->insertOrIgnore(['user_id' => $userId, 'offer_id' => $offerId]);
        }

        // Два отклика на вакансии компаний employer@jobflow.uz — чтобы кабинет работодателя не был пустым
        $employerOffers = DB::table('offers')
            ->join('company_members as cm', 'cm.company_id', '=', 'offers.company_id')
            ->join('users as u', 'u.id', '=', 'cm.user_id')
            ->where('u.email', 'employer@jobflow.uz')->where('offers.status', 'published')
            ->where('offers.apply_method', 'internal')
            ->orderByDesc('offers.published_at')->limit(2)->pluck('offers.id');
        foreach ($employerOffers as $offerId) {
            $applicationId = DB::table('applications')->insertGetId([
                'offer_id' => $offerId, 'user_id' => $userId, 'full_name' => 'Jamshid Rahimov',
                'email' => 'candidate@jobflow.uz', 'cover_letter' => 'Здравствуйте! Интересна ваша вакансия.',
                'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('application_events')->insert(['application_id' => $applicationId, 'actor_user_id' => $userId, 'to_status' => 'new']);
            DB::table('offers')->where('id', $offerId)->increment('applications_count');
        }
    }

    /** Демо-резюме кандидата: опыт, образование, языки и навыки. */
    private function resume(int $userId): void
    {
        if (DB::table('resumes')->where('user_id', $userId)->exists()) {
            return;
        }

        $resumeId = DB::table('resumes')->insertGetId([
            'public_id' => (string) Str::uuid7(),
            'user_id' => $userId,
            'title' => 'Backend developer (PHP, Python)',
            'category_id' => DB::table('categories')->where('slug', 'php')->value('id'),
            'experience_level' => 'mid',
            'city_id' => DB::table('cities')->where('slug', 'tashkent')->value('id'),
            'relocation' => false,
            'travel_ready' => 'sometimes',
            'employment_types' => json_encode(['permanent', 'b2b']),
            'work_modes' => json_encode(['remote', 'hybrid']),
            'salary_expectation' => 2200,
            'salary_currency' => 'USD',
            'about' => 'Пишу backend на Laravel и Django, люблю чистые миграции и тесты.',
            'contacts' => json_encode(['telegram' => '@jamshid', 'github' => 'https://github.com/example']),
            'status' => 'published',
            'visibility' => 'employers',
            'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('resume_experiences')->insert([
            ['resume_id' => $resumeId, 'company' => 'Registan Labs', 'position' => 'Backend developer',
                'city' => 'Tashkent', 'started_on' => '2022-03-01', 'finished_on' => null,
                'description' => 'Сервисы приёма платежей, PostgreSQL, очереди.', 'sort' => 0],
            ['resume_id' => $resumeId, 'company' => 'Khiva Code', 'position' => 'Junior developer',
                'city' => 'Tashkent', 'started_on' => '2020-06-01', 'finished_on' => '2022-02-28',
                'description' => 'Внутренние веб-сервисы на Laravel.', 'sort' => 1],
        ]);

        DB::table('resume_educations')->insert([
            ['resume_id' => $resumeId, 'kind' => 'education', 'institution' => 'TATU',
                'faculty' => 'Computer engineering', 'degree' => 'bachelor', 'finished_year' => 2020, 'sort' => 0],
        ]);

        DB::table('resume_languages')->insert([
            ['resume_id' => $resumeId, 'code' => 'uz', 'level' => 'native'],
            ['resume_id' => $resumeId, 'code' => 'ru', 'level' => 'C1'],
            ['resume_id' => $resumeId, 'code' => 'en', 'level' => 'B2'],
        ]);

        foreach (['php' => 5, 'laravel' => 5, 'python' => 3, 'postgresql' => 4] as $slug => $level) {
            $skillId = DB::table('skills')->where('slug', $slug)->value('id');
            DB::table('resume_skills')->insert(['resume_id' => $resumeId, 'skill_id' => $skillId, 'level' => $level]);
        }

        DB::statement('SELECT rebuild_resume_search(?)', [$resumeId]);
    }

    private function description(string $title, array $skills, string $mode): string
    {
        $stack = $skills ? implode(', ', $skills) : 'современный стек';
        $format = ['office' => 'в офисе', 'hybrid' => 'гибридный формат', 'remote' => 'полностью удалённо'][$mode];

        return "## О роли\nИщем: **{$title}**. Формат работы — {$format}.\n\n"
            ."## Задачи\n- Разработка и поддержка сервисов\n- Код-ревью и участие в архитектурных решениях\n- Работа в кросс-функциональной команде\n\n"
            ."## Требования\n- Опыт со стеком: {$stack}\n- Умение писать тесты\n- Английский на уровне чтения документации\n\n"
            ."## Мы предлагаем\n- Официальное трудоустройство\n- ДМС и обучение за счёт компании\n- Гибкое начало рабочего дня";
    }

    private function money(float $usd, string $currency): float
    {
        return match ($currency) {
            'UZS' => round($usd * 12650 / 100000) * 100000,
            'EUR' => round($usd / 1.17 / 50) * 50,
            default => round($usd / 50) * 50,
        };
    }

    /** @param array<string, int> $weights */
    private function weighted(array $weights): string
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($r -= $weight) <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_first($weights);
    }
}
