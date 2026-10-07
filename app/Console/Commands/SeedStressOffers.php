<?php

namespace App\Console\Commands;

use App\Support\Cache\Cached;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Массовая генерация банковских вакансий для нагрузочных проверок.
 * Пишет пачками через query builder, без моделей и событий: 200 000 вакансий
 * плюс зарплаты, адреса и навыки — это около полутора миллионов строк.
 */
class SeedStressOffers extends Command
{
    protected $signature = 'offers:stress
        {count=200000 : Сколько вакансий создать}
        {--chunk=5000 : Сколько вакансий готовить в памяти за раз}
        {--fresh : Сначала удалить ранее сгенерированные вакансии}
        {--keep-cache : Не сбрасывать кэш после генерации}';

    protected $description = 'Сгенерировать банковские вакансии для стресс-теста';

    private const TITLES = [
        'Backend-разработчик', 'Frontend-разработчик', 'Java-разработчик', 'Python-разработчик',
        'Мобильный разработчик', 'DevOps-инженер', 'Инженер по данным', 'Аналитик данных',
        'Специалист по кредитным рискам', 'Бизнес-аналитик', 'Продуктовый аналитик', 'Инженер АБС',
        'Специалист по интеграциям', 'Разработчик процессинга', 'Администратор PostgreSQL',
        'Специалист по информационной безопасности', 'Тестировщик', 'Автотестировщик',
        'Проектный менеджер', 'Продуктовый менеджер', 'Инженер поддержки', 'Специалист по комплаенсу',
        'Казначей', 'Специалист по антифроду', 'Архитектор решений',
    ];

    private const SUFFIXES = ['', ' (карточный процессинг)', ' (мобильный банк)', ' (кредитный конвейер)',
        ' (интернет-банк)', ' (казначейство)', ' (отчётность ЦБ)', ' (эквайринг)'];

    private const LEVELS = ['intern', 'junior', 'mid', 'mid', 'senior', 'senior', 'lead', 'manager'];

    private const MODES = ['office', 'office', 'hybrid', 'hybrid', 'remote'];

    private const TYPES = ['full_time', 'full_time', 'full_time', 'part_time', 'practice'];

    private const SCHEDULES = ['5/2', '5/2', '5/2', 'flexible', '2/2'];

    public function handle(): int
    {
        $total = max(1, (int) $this->argument('count'));
        $chunkSize = max(100, (int) $this->option('chunk'));

        if ($this->option('fresh')) {
            $deleted = DB::table('offers')->where('slug', 'like', 'stress-%')->delete();
            $this->info("Удалено ранее сгенерированных: {$deleted}");
        }

        $refs = $this->references();
        if ($refs['companies']->isEmpty()) {
            $this->error('Нет компаний — сначала выполните db:seed.');

            return self::FAILURE;
        }

        $started = microtime(true);
        $nextId = (int) DB::table('offers')->max('id') + 1;
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        for ($done = 0; $done < $total; $done += $chunkSize) {
            $size = min($chunkSize, $total - $done);
            $this->insertChunk($nextId + $done, $size, $refs);
            $bar->advance($size);
        }

        $bar->finish();
        $this->newLine(2);

        DB::statement("SELECT setval('offers_id_seq', (SELECT max(id) FROM offers))");

        $this->postProcess();

        $this->info(sprintf(
            'Готово: %s вакансий за %s c. Всего опубликовано: %s',
            number_format($total, 0, ',', ' '),
            round(microtime(true) - $started, 1),
            number_format((int) DB::table('offers')->where('status', 'published')->count(), 0, ',', ' '),
        ));

        return self::SUCCESS;
    }

    /** Справочники читаем один раз: внутри цикла только массивы в памяти. */
    private function references(): array
    {
        return [
            'companies' => DB::table('companies')->select('id', 'bank_id', 'tenant_id')->get(),
            'categories' => DB::table('categories')->pluck('id')->all(),
            'cities' => DB::table('cities')->select('id', 'lat', 'lng')->get()->all(),
            'skills' => DB::table('skills')->pluck('id')->all(),
            'employmentTypes' => DB::table('employment_types')->pluck('id')->all(),
        ];
    }

    private function insertChunk(int $firstId, int $size, array $refs): void
    {
        $offers = $salaries = $locations = $offerSkills = [];
        $now = now();

        for ($i = 0; $i < $size; $i++) {
            $id = $firstId + $i;
            $company = $refs['companies'][array_rand($refs['companies']->all())];
            $title = self::TITLES[array_rand(self::TITLES)].self::SUFFIXES[array_rand(self::SUFFIXES)];
            $level = self::LEVELS[array_rand(self::LEVELS)];
            $mode = self::MODES[array_rand(self::MODES)];
            $publishedAt = $now->copy()->subMinutes(random_int(0, 60 * 24 * 60));
            $featured = random_int(1, 40) === 1;

            $offers[] = [
                'id' => $id,
                'public_id' => (string) Str::uuid7(),
                'slug' => 'stress-'.$id,
                'company_id' => $company->id,
                'bank_id' => $company->bank_id,
                'tenant_id' => $company->tenant_id,
                'category_id' => $refs['categories'][array_rand($refs['categories'])],
                'title' => $title,
                'description' => $this->description($title),
                'responsibilities' => "- Поддержка и развитие банковских сервисов\n- Код-ревью\n- Работа с интеграциями",
                'requirements' => "- Опыт в финтехе\n- Знание стека\n- Английский от B1",
                'experience_level' => $level,
                'work_mode' => $mode,
                'work_type' => self::TYPES[array_rand(self::TYPES)],
                'work_schedule' => self::SCHEDULES[array_rand(self::SCHEDULES)],
                'hours_per_week' => 40,
                'vacancies_count' => random_int(1, 3),
                'status' => 'published',
                'apply_method' => 'internal',
                'benefits' => '["dms", "courses", "equipment"]',
                'languages' => '[{"code": "en", "level": "B1"}]',
                'interview_steps' => '["HR screening", "Tech interview", "Final"]',
                'screening_questions' => '[]',
                'featured_until' => $featured ? $now->copy()->addDays(7) : null,
                'is_featured' => $featured,
                'published_at' => $publishedAt,
                'expires_at' => $publishedAt->copy()->addDays(30),
                'views_count' => random_int(0, 500),
                'created_at' => $publishedAt,
                'updated_at' => $publishedAt,
            ];

            // Зарплата: 60% вакансий с вилкой, остальные без указания
            if (random_int(1, 10) <= 6) {
                $min = random_int(6, 60) * 1_000_000;
                $salaries[] = [
                    'offer_id' => $id,
                    'employment_type_id' => $refs['employmentTypes'][array_rand($refs['employmentTypes'])],
                    'currency_code' => 'UZS',
                    'amount_min' => $min,
                    'amount_max' => $min + random_int(2, 20) * 1_000_000,
                    'period' => 'month',
                    'is_gross' => true,
                ];
            }

            if ($mode !== 'remote') {
                $city = $refs['cities'][array_rand($refs['cities'])];
                $locations[] = [
                    'offer_id' => $id,
                    'city_id' => $city->id,
                    // Разброс в пределах города, чтобы маркеры не ложились друг на друга
                    'lat' => $city->lat + random_int(-450, 450) / 10000,
                    'lng' => $city->lng + random_int(-450, 450) / 10000,
                    'is_primary' => true,
                ];
            }

            foreach ((array) array_rand(array_flip($refs['skills']), random_int(3, 5)) as $skillId) {
                $offerSkills[] = ['offer_id' => $id, 'skill_id' => $skillId, 'level' => random_int(2, 5), 'is_required' => true];
            }
        }

        // PostgreSQL принимает не больше 65535 параметров в запросе,
        // поэтому размер вставки считаем от числа колонок, а не строк
        DB::transaction(function () use ($offers, $salaries, $locations, $offerSkills) {
            foreach ([['offers', $offers], ['offer_salaries', $salaries], ['offer_locations', $locations], ['offer_skills', $offerSkills]] as [$table, $rows]) {
                if (! $rows) {
                    continue;
                }

                $perInsert = max(1, (int) floor(60000 / max(1, count(reset($rows)))));

                foreach (array_chunk($rows, $perInsert) as $part) {
                    DB::table($table)->insert($part);
                }
            }
        });
    }

    /** Денормализация, статистика планировщика и сброс кэша — после всех вставок. */
    private function postProcess(): void
    {
        $this->line('Пересчёт зарплат в сумах…');
        DB::statement('SELECT recalc_offer_salary(NULL)');

        $this->line('Построение поискового вектора…');
        DB::statement('SELECT rebuild_offer_search(NULL)');

        $this->line('Обновление счётчиков…');
        foreach (['mv_category_counts', 'mv_region_counts', 'mv_bank_counts'] as $view) {
            DB::statement("REFRESH MATERIALIZED VIEW CONCURRENTLY {$view}");
        }

        // Без свежей статистики планировщик выбирает планы по старым оценкам
        $this->line('ANALYZE…');
        foreach (['offers', 'offer_salaries', 'offer_locations', 'offer_skills'] as $table) {
            DB::statement("ANALYZE {$table}");
        }

        if (! $this->option('keep-cache')) {
            Cached::flush(Cached::OFFERS, Cached::FACETS, Cached::MAP, Cached::DICTIONARIES, Cached::BANKS, Cached::COMPANIES);
        }
    }

    private function description(string $title): string
    {
        return "## О роли\n\n{$title} в банке: развитие цифровых сервисов, интеграции с АБС и процессингом.\n\n"
            ."## Требования\n\n- Опыт от года\n- Понимание банковских процессов\n\n"
            ."## Условия\n\n- ДМС\n- Обучение за счёт банка\n- Гибкое начало дня";
    }
}
