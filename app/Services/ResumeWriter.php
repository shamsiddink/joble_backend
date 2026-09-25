<?php

namespace App\Services;

use App\Models\Resume;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Сборка резюме: сам документ плюс блоки опыта, образования, языков и навыков. */
class ResumeWriter
{
    public function create(User $user, array $data): Resume
    {
        return DB::transaction(function () use ($user, $data) {
            $resume = new Resume($this->attributes($data));
            $resume->user()->associate($user);
            $resume->save();

            $this->syncBlocks($resume, $data);
            $this->reindex($resume);

            return $resume->refresh();
        });
    }

    public function update(Resume $resume, array $data): Resume
    {
        return DB::transaction(function () use ($resume, $data) {
            $resume->fill($this->attributes($data))->save();

            $this->syncBlocks($resume, $data);
            $this->reindex($resume);

            return $resume->refresh();
        });
    }

    public function reindex(Resume $resume): void
    {
        DB::scalar('SELECT rebuild_resume_search(?)', [$resume->id]);
    }

    private function attributes(array $data): array
    {
        $attributes = Arr::only($data, [
            'title', 'experience_level', 'relocation', 'travel_ready', 'employment_types', 'work_modes',
            'salary_expectation', 'about', 'contacts', 'visibility',
        ]);

        if (array_key_exists('category', $data)) {
            $attributes['category_id'] = $data['category']
                ? DB::table('categories')->where('slug', $data['category'])->value('id')
                : null;
        }
        if (array_key_exists('city', $data)) {
            $attributes['city_id'] = $data['city']
                ? DB::table('cities')->where('slug', $data['city'])->value('id')
                : null;
        }
        if (array_key_exists('salary_currency', $data)) {
            $attributes['salary_currency'] = $data['salary_currency'] ? strtoupper($data['salary_currency']) : null;
        }

        return $attributes;
    }

    private function syncBlocks(Resume $resume, array $data): void
    {
        if (array_key_exists('experiences', $data)) {
            $resume->experiences()->delete();
            foreach (array_values($data['experiences']) as $index => $row) {
                $resume->experiences()->create([...Arr::only($row, [
                    'company', 'position', 'city', 'website', 'started_on', 'finished_on', 'description',
                ]), 'sort' => $index]);
            }
        }

        if (array_key_exists('educations', $data)) {
            $resume->educations()->delete();
            foreach (array_values($data['educations']) as $index => $row) {
                $resume->educations()->create([...Arr::only($row, [
                    'kind', 'institution', 'faculty', 'degree', 'finished_year',
                ]), 'sort' => $index]);
            }
        }

        if (array_key_exists('languages', $data)) {
            $resume->languages()->delete();
            foreach ($data['languages'] as $row) {
                $resume->languages()->create(['code' => strtolower($row['code']), 'level' => $row['level']]);
            }
        }

        if (array_key_exists('skills', $data)) {
            $ids = Skill::whereIn('slug', Arr::pluck($data['skills'], 'slug'))->pluck('id', 'slug');
            $resume->skills()->sync(collect($data['skills'])->mapWithKeys(fn ($skill) => [
                $ids[$skill['slug']] => ['level' => $skill['level'] ?? 3],
            ])->all());
        }
    }
}
