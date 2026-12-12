<?php

namespace App\Console\Commands;

use App\Services\OfferIndexer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Загружает набор вакансий реальных банков (database/data/bank-vacancies.json):
 * 10 банков, 29 опубликованных вакансий с зарплатами, навыками и офисами на карте.
 *
 * Компания банка ищется по slug (её создаёт DemoSeeder или рекрутер) и привязывается к справочнику
 * banks; если компании нет — создаётся. Повторный запуск не создаёт дублей: вакансия с тем же slug
 * пропускается. С --fresh сначала удаляет вакансии этого набора и заливает заново (свежие даты, срок 60 дней).
 *
 * Контакты рекрутера из набора не сохраняются: в этой схеме у вакансии нет полей recruiter_*.
 */
class LoadBankVacancies extends Command
{
    protected $signature = 'jobflow:load-vacancies {--fresh : удалить вакансии этого набора и загрузить заново}';

    protected $description = 'Загрузить вакансии реальных банков из database/data/bank-vacancies.json';

    public function handle(OfferIndexer $indexer): int
    {
        $path = database_path('data/bank-vacancies.json');
        if (! is_file($path)) {
            $this->error("Нет файла {$path}");

            return self::FAILURE;
        }
        $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $categories = DB::table('categories')->pluck('id', 'slug');
        $cities = DB::table('cities')->pluck('id', 'slug');
        $employmentTypes = DB::table('employment_types')->pluck('id', 'code');
        $banks = DB::table('banks')->pluck('id', 'slug');

        if (! $categories->has('banking') || $cities->isEmpty() || $employmentTypes->isEmpty()) {
            $this->error('Справочники пусты. Сначала выполните: php artisan db:seed --class=DictionarySeeder');

            return self::FAILURE;
        }

        $slugs = array_column($data['offers'], 'slug');

        if ($this->option('fresh')) {
            $ids = DB::table('offers')->whereIn('slug', $slugs)->pluck('id');
            DB::table('applications')->whereIn('offer_id', $ids)->delete();
            $removed = DB::table('offers')->whereIn('id', $ids)->delete();
            $this->line("Удалено прежних вакансий набора: {$removed}");
        }

        $existing = DB::table('offers')->whereIn('slug', $slugs)->pluck('slug')->flip();
        $createdIds = [];

        DB::transaction(function () use ($data, $categories, $cities, $employmentTypes, $banks, $existing, &$createdIds) {
            /** @var array<string, object{id: int, bank_id: ?int, tenant_id: ?int}> $companies */
            $companies = [];

            foreach ($data['companies'] as $company) {
                $bankId = $banks[$company['bank_key']] ?? null;
                $row = DB::table('companies')->where('slug', $company['slug'])->first(['id', 'bank_id', 'tenant_id']);

                if ($row) {
                    // Компания банка уже есть — только привязываем к справочнику, если ещё не привязана
                    if (! $row->bank_id && $bankId) {
                        DB::table('companies')->where('id', $row->id)->update(['bank_id' => $bankId]);
                        $row->bank_id = $bankId;
                    }
                } else {
                    $id = DB::table('companies')->insertGetId([
                        'slug' => $company['slug'],
                        'name' => $company['name'],
                        'legal_name' => $company['legal_name'],
                        'tin' => $company['tin'],
                        'website' => $company['website'],
                        'description' => $company['description'],
                        'size_range' => $company['size_range'],
                        'bank_id' => $bankId,
                        'status' => 'active',
                        'verified_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $row = (object) ['id' => $id, 'bank_id' => $bankId, 'tenant_id' => null];
                }

                $companies[$company['slug']] = $row;
            }

            foreach ($data['offers'] as $offer) {
                if ($existing->has($offer['slug'])) {
                    continue;
                }
                $company = $companies[$offer['company']];
                $publishedAt = now()->subDays(min((int) $offer['days_ago'], 20))->subMinutes(random_int(0, 600));

                $offerId = DB::table('offers')->insertGetId([
                    'public_id' => (string) Str::uuid7(),
                    'slug' => $offer['slug'],
                    'company_id' => $company->id,
                    'bank_id' => $company->bank_id,
                    'tenant_id' => $company->tenant_id,
                    'category_id' => $categories[$offer['category']] ?? $categories['banking'],
                    'title' => $offer['title'],
                    'description' => $offer['description'],
                    'experience_level' => $offer['experience_level'],
                    'work_mode' => $offer['work_mode'],
                    'work_type' => $offer['work_type'],
                    'status' => 'published',
                    'apply_method' => $offer['apply_method'],
                    'apply_url' => $offer['apply_url'],
                    'apply_email' => $offer['apply_email'],
                    'published_at' => $publishedAt,
                    'expires_at' => now()->addDays(60),
                    'responsibilities' => $offer['responsibilities'],
                    'requirements' => $offer['requirements'],
                    'nice_to_have' => $offer['nice_to_have'],
                    'benefits' => json_encode($offer['benefits'] ?? [], JSON_UNESCAPED_UNICODE),
                    'languages' => json_encode($offer['languages'] ?? [], JSON_UNESCAPED_UNICODE),
                    'interview_steps' => json_encode($offer['interview_steps'] ?? [], JSON_UNESCAPED_UNICODE),
                    'work_schedule' => $offer['work_schedule'],
                    'hours_per_week' => $offer['hours_per_week'],
                    'probation_months' => $offer['probation_months'],
                    'vacancies_count' => $offer['vacancies_count'] ?? 1,
                    'team_size' => $offer['team_size'],
                    'education_level' => $offer['education_level'],
                    'travel_required' => $offer['travel_required'],
                    'accepts_students' => (bool) $offer['accepts_students'],
                    'accepts_disabled' => (bool) $offer['accepts_disabled'],
                    'created_at' => $publishedAt,
                    'updated_at' => $publishedAt,
                ]);

                foreach ($offer['locations'] ?? [] as $location) {
                    DB::table('offer_locations')->insert([
                        'offer_id' => $offerId,
                        'city_id' => $cities[$location['city']] ?? $cities->first(),
                        'address' => $location['address'],
                        'lat' => $location['lat'],
                        'lng' => $location['lng'],
                        'is_primary' => (bool) $location['is_primary'],
                    ]);
                }

                foreach ($offer['salaries'] ?? [] as $salary) {
                    DB::table('offer_salaries')->insert([
                        'offer_id' => $offerId,
                        'employment_type_id' => $employmentTypes[$salary['employment_type']] ?? $employmentTypes->first(),
                        'currency_code' => $salary['currency'],
                        'amount_min' => $salary['min'],
                        'amount_max' => $salary['max'],
                        'period' => $salary['period'],
                        'is_gross' => (bool) $salary['is_gross'],
                    ]);
                }

                foreach ($offer['skills'] ?? [] as $skill) {
                    $skillId = DB::table('skills')->where('slug', $skill['slug'])->value('id')
                        ?? DB::table('skills')->insertGetId([
                            'name' => $skill['name'],
                            'slug' => $skill['slug'],
                            'category_id' => $categories['banking'],
                            'aliases' => '[]',
                        ]);
                    DB::table('offer_skills')->insertOrIgnore([
                        'offer_id' => $offerId,
                        'skill_id' => $skillId,
                        'level' => $skill['level'],
                        'is_required' => (bool) $skill['is_required'],
                        'sort' => $skill['sort'],
                    ]);
                }

                $createdIds[] = $offerId;
            }
        });

        // Зарплата в сумах и поисковый индекс считаются функциями БД; затем — счётчики категорий и банков
        foreach ($createdIds as $id) {
            $indexer->refresh($id);
        }
        $indexer->refreshCounters();
        // Лента и карта закэшированы — без сброса новые вакансии появятся только через несколько минут
        $this->call('cache:warm', ['--fresh' => true]);

        $created = count($createdIds);
        $skipped = count($data['offers']) - $created;
        $this->info("Загружено вакансий: {$created}".($skipped ? ", уже были: {$skipped}" : '').'.');

        return self::SUCCESS;
    }
}
