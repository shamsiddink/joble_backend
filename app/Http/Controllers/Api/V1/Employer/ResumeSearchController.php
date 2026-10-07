<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\ExperienceLevel;
use App\Enums\ResumeVisibility;
use App\Http\Controllers\Controller;
use App\Http\Resources\ResumeCardResource;
use App\Http\Resources\ResumeResource;
use App\Models\Company;
use App\Models\Resume;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** База резюме для работодателя: опубликованные и открытые для компаний. */
class ResumeSearchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'exists:categories,slug'],
            'city' => ['nullable', 'string', 'exists:cities,slug'],
            'experience' => ['nullable', Rule::enum(ExperienceLevel::class)],
            'work_mode' => ['nullable', 'in:office,hybrid,remote'],
        ]);

        $page = $this->visible()
            ->when($request->query('q'), fn (Builder $query, string $term) => $query->whereRaw(
                "resumes.search_vector @@ to_tsquery('simple', ?)",
                [implode(' & ', array_map(fn ($token) => $token.':*', preg_split('/\s+/', mb_strtolower($term), -1, PREG_SPLIT_NO_EMPTY)))],
            ))
            ->when($request->query('category'), fn (Builder $query, string $slug) => $query
                ->whereIn('category_id', fn ($sub) => $sub->select('id')->from('categories')->where('slug', $slug)))
            ->when($request->query('city'), fn (Builder $query, string $slug) => $query
                ->whereIn('city_id', fn ($sub) => $sub->select('id')->from('cities')->where('slug', $slug)))
            ->when($request->query('experience'), fn (Builder $query, string $level) => $query->where('experience_level', $level))
            ->when($request->query('work_mode'), fn (Builder $query, string $mode) => $query
                ->whereJsonContains('work_modes', $mode))
            ->with(['category', 'city', 'skills', 'experiences'])
            ->latest('published_at')
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return ResumeCardResource::collection($page);
    }

    public function show(Resume $resume): ResumeResource
    {
        abort_unless($this->visible()->whereKey($resume->id)->exists(), 404);

        $resume->increment('views_count');

        return new ResumeResource($resume->load(['category', 'city', 'experiences', 'educations', 'languages', 'skills', 'cv', 'user']));
    }

    /**
     * Видимые резюме. Кандидат может скрыть себя от конкретных компаний
     * (анонимный режим, hidden_banks) — такие резюме этому работодателю не показываем.
     */
    private function visible(): Builder
    {
        $hiddenFrom = app(TenantContext::class)->has()
            ? Company::query()->pluck('slug')->all()
            : request()->user()?->companies()->pluck('companies.slug')->all() ?? [];

        return Resume::query()
            ->published()
            ->whereIn('visibility', [ResumeVisibility::Public->value, ResumeVisibility::Employers->value])
            ->when($hiddenFrom, fn (Builder $query) => $query->whereNotExists(
                fn ($sub) => $sub->selectRaw('1')
                    ->from('candidate_profiles as cp')
                    ->whereColumn('cp.user_id', 'resumes.user_id')
                    // jsonb_exists_any вместо оператора ?| — знак вопроса конфликтует с плейсхолдерами PDO
                    ->whereRaw('jsonb_exists_any(cp.hidden_banks, ARRAY['.implode(',', array_fill(0, count($hiddenFrom), '?')).'])', $hiddenFrom),
            ));
    }
}
