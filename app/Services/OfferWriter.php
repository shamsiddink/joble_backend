<?php

namespace App\Services;

use App\Enums\OfferStatus;
use App\Models\Category;
use App\Models\City;
use App\Models\Company;
use App\Models\EmploymentType;
use App\Models\Offer;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Создание и изменение вакансии вместе с зарплатами, локациями и навыками.
 * Входные данные используют slug/code справочников (category, city, employment_type, skills).
 */
class OfferWriter
{
    public function __construct(
        private readonly OfferIndexer $indexer,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Company $company, User $author, array $data): Offer
    {
        return DB::transaction(function () use ($company, $author, $data) {
            $offer = new Offer($this->attributes($data));
            $offer->company()->associate($company);
            // Банк берём у компании: лента направлений фильтрует вакансии по нему
            $offer->bank_id = $company->bank_id;
            $offer->created_by = $author->id;
            $offer->status = OfferStatus::Draft;
            $offer->slug = $this->slug($data['title'], $company);
            $offer->save();

            $this->syncRelations($offer, $data);
            $this->indexer->refresh($offer->id);
            $this->audit->log($author, $offer, 'created');

            return $offer->refresh();
        });
    }

    public function update(Offer $offer, User $actor, array $data): Offer
    {
        return DB::transaction(function () use ($offer, $actor, $data) {
            $offer->fill($this->attributes($data));
            if (isset($data['title'])) {
                $offer->slug = $this->slug($data['title'], $offer->company);
            }
            $dirty = array_keys($offer->getDirty());
            $offer->save();

            $this->syncRelations($offer, $data);
            $this->indexer->refresh($offer->id);
            $this->audit->log($actor, $offer, 'updated', ['fields' => array_values(array_unique(array_merge(
                $dirty, array_keys(Arr::only($data, ['salaries', 'locations', 'skills']))
            )))]);

            return $offer->refresh();
        });
    }

    private function attributes(array $data): array
    {
        // Флаг «в топе» держим в актуальном состоянии вместе с featured_until
        $attrs = Arr::only($data, [
            'title', 'description', 'experience_level', 'work_mode', 'work_type',
            'apply_method', 'apply_url', 'apply_email',
            // Подробности вакансии
            'responsibilities', 'requirements', 'nice_to_have', 'benefits', 'languages', 'interview_steps',
            'work_schedule', 'hours_per_week', 'probation_months', 'vacancies_count', 'team_size',
            'education_level', 'travel_required', 'accepts_students', 'accepts_disabled',
            'recruiter_name', 'recruiter_phone', 'recruiter_telegram', 'contact_visibility',
        ]);

        if (array_key_exists('featured_until', $data)) {
            $attrs['is_featured'] = $data['featured_until'] !== null && $data['featured_until'] > now();
        }

        if (isset($data['category'])) {
            $attrs['category_id'] = Category::where('slug', $data['category'])->value('id');
        }

        return $attrs;
    }

    private function syncRelations(Offer $offer, array $data): void
    {
        if (array_key_exists('salaries', $data)) {
            $types = EmploymentType::pluck('id', 'code');
            $offer->salaries()->delete();
            foreach ($data['salaries'] as $row) {
                $offer->salaries()->create([
                    'employment_type_id' => $types[$row['employment_type']],
                    'currency_code' => strtoupper($row['currency'] ?? 'UZS'),
                    'amount_min' => $row['amount_min'] ?? null,
                    'amount_max' => $row['amount_max'] ?? null,
                    'period' => $row['period'] ?? 'month',
                    'is_gross' => $row['is_gross'] ?? true,
                ]);
            }
        }

        if (array_key_exists('locations', $data)) {
            $cities = City::whereIn('slug', Arr::pluck($data['locations'], 'city'))->get()->keyBy('slug');
            $offer->locations()->delete();
            foreach (array_values($data['locations']) as $i => $row) {
                $city = $cities[$row['city']];
                $offer->locations()->create([
                    'city_id' => $city->id,
                    'address' => $row['address'] ?? null,
                    'lat' => $row['lat'] ?? $city->lat,
                    'lng' => $row['lng'] ?? $city->lng,
                    'is_primary' => $i === 0,
                ]);
            }
        }

        if (array_key_exists('skills', $data)) {
            $ids = Skill::whereIn('slug', Arr::pluck($data['skills'], 'slug'))->pluck('id', 'slug');
            $sync = [];
            foreach (array_values($data['skills']) as $i => $row) {
                $sync[$ids[$row['slug']]] = [
                    'level' => $row['level'] ?? 3,
                    'is_required' => $row['is_required'] ?? true,
                    'sort' => $i,
                ];
            }
            $offer->skills()->sync($sync);
        }
    }

    private function slug(string $title, Company $company): string
    {
        return Str::limit(Str::slug($title.' '.$company->name), 190, '');
    }
}
