<?php

namespace App\Http\Controllers\Api\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\CvRequest;
use App\Http\Resources\CvResource;
use App\Models\Cv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * CV кандидата: /me/cvs. Все запросы — от имени вошедшего пользователя (auth:sanctum),
 * выборки ограничены его user_id, а доступ к конкретному CV проверяет CvPolicy.
 */
class CvController extends Controller
{
    private const RELATIONS = ['experiences', 'educations', 'skills', 'languages', 'certifications', 'projects'];

    private const PHOTO_DISK = 'local'; // приватный диск: фото отдаются только по подписанной ссылке

    public function index(Request $request)
    {
        $cvs = Cv::where('user_id', $request->user()->id)
            ->with(self::RELATIONS)
            ->orderByDesc('is_default')->orderByDesc('updated_at')
            ->get();

        return CvResource::collection($cvs);
    }

    public function store(CvRequest $request)
    {
        $user = $request->user();
        abort_if(Cv::where('user_id', $user->id)->count() >= 20, 422, 'Можно хранить до 20 версий CV.');

        $cv = DB::transaction(function () use ($request, $user) {
            $cv = new Cv(['title' => $request->input('title', 'Основное CV'), 'template' => $request->input('template', 'classic')]);
            $cv->user_id = $user->id;
            $cv->is_default = ! Cv::where('user_id', $user->id)->exists();
            $this->fill($cv, $request->validated());
            $cv->save();
            $this->syncSections($cv, $request->validated());

            return $cv;
        });

        return (new CvResource($cv->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Cv $cv)
    {
        Gate::authorize('view', $cv);

        return new CvResource($cv->load(self::RELATIONS));
    }

    /** Автосохранение: полный снимок CV, разделы заменяются целиком в одной транзакции */
    public function update(CvRequest $request, Cv $cv)
    {
        Gate::authorize('update', $cv);
        DB::transaction(function () use ($request, $cv) {
            $this->fill($cv, $request->validated());
            $cv->touch();
            $cv->save();
            $this->syncSections($cv, $request->validated());
        });

        return new CvResource($cv->fresh(self::RELATIONS));
    }

    public function destroy(Request $request, Cv $cv)
    {
        Gate::authorize('delete', $cv);
        DB::transaction(function () use ($cv) {
            $wasDefault = $cv->is_default;
            $userId = $cv->user_id;
            if ($cv->photo_path) {
                Storage::disk(self::PHOTO_DISK)->delete($cv->photo_path);
            }
            $cv->delete();
            if ($wasDefault) {
                Cv::where('user_id', $userId)->orderByDesc('updated_at')->first()?->update(['is_default' => true]);
            }
        });

        return response()->noContent();
    }

    public function duplicate(Request $request, Cv $cv)
    {
        Gate::authorize('view', $cv);
        abort_if(Cv::where('user_id', $cv->user_id)->count() >= 20, 422, 'Можно хранить до 20 версий CV.');

        $copy = DB::transaction(function () use ($cv) {
            $copy = $cv->replicate(['is_default']);
            $copy->title = mb_substr($cv->title.' (копия)', 0, 120);
            $copy->is_default = false;
            if ($cv->photo_path) {
                $copy->photo_path = 'cv-photos/'.$cv->user_id.'/'.bin2hex(random_bytes(16)).'.jpg';
                Storage::disk(self::PHOTO_DISK)->copy($cv->photo_path, $copy->photo_path);
            }
            $copy->save();
            foreach (self::RELATIONS as $relation) {
                foreach ($cv->{$relation} as $item) {
                    $copy->{$relation}()->create($item->only($item->getFillable()));
                }
            }

            return $copy;
        });

        return (new CvResource($copy->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function makeDefault(Request $request, Cv $cv)
    {
        Gate::authorize('update', $cv);
        DB::transaction(function () use ($cv) {
            Cv::where('user_id', $cv->user_id)->where('id', '!=', $cv->id)->update(['is_default' => false]);
            $cv->update(['is_default' => true]);
        });

        return response()->noContent();
    }

    public function uploadPhoto(Request $request, Cv $cv)
    {
        Gate::authorize('update', $cv);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:3072', 'dimensions:min_width=100,min_height=100']]);
        if ($cv->photo_path) {
            Storage::disk(self::PHOTO_DISK)->delete($cv->photo_path);
        }
        $cv->photo_path = $request->file('photo')->store('cv-photos/'.$cv->user_id, self::PHOTO_DISK);
        $cv->save();

        return response()->json(['data' => ['photo_url' => (new CvResource($cv->load(self::RELATIONS)))->toArray($request)['personal']['photo_url']]]);
    }

    /** Отдача фото по временной подписанной ссылке (middleware 'signed' на маршруте) */
    public function photo(Cv $cv)
    {
        abort_unless($cv->photo_path && Storage::disk(self::PHOTO_DISK)->exists($cv->photo_path), 404);

        return Storage::disk(self::PHOTO_DISK)->response($cv->photo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function fill(Cv $cv, array $data): void
    {
        foreach (['title', 'template'] as $key) {
            if (array_key_exists($key, $data)) {
                $cv->{$key} = $data[$key];
            }
        }
        if (array_key_exists('summary', $data)) {
            $cv->summary = $data['summary'];
        }
        if (isset($data['personal'])) {
            foreach (['full_name', 'headline', 'email', 'phone', 'city', 'linkedin', 'github', 'portfolio'] as $key) {
                if (array_key_exists($key, $data['personal'])) {
                    $cv->{$key} = (string) ($data['personal'][$key] ?? '');
                }
            }
            // photo_url из запроса не принимаем: фото меняется только через uploadPhoto; null — удалить
            if (array_key_exists('photo_url', $data['personal'] ?? []) && $data['personal']['photo_url'] === null && $cv->photo_path) {
                Storage::disk(self::PHOTO_DISK)->delete($cv->photo_path);
                $cv->photo_path = null;
            }
        }
    }

    private function syncSections(Cv $cv, array $data): void
    {
        $map = [
            'experiences' => fn ($i, $n) => ['position' => $n, 'company' => $i['company'] ?? '', 'job_title' => $i['position'] ?? '', 'city' => $i['city'] ?? '',
                'start_month' => ($i['start'] ?? null) ?: null, 'end_month' => ($i['current'] ?? false) ? null : ($i['end'] ?? null), 'is_current' => (bool) ($i['current'] ?? false), 'description' => $i['description'] ?? ''],
            'educations' => fn ($i, $n) => ['position' => $n, 'institution' => $i['institution'] ?? '', 'degree' => $i['degree'] ?? '', 'field' => $i['field'] ?? '',
                'start_month' => ($i['start'] ?? null) ?: null, 'end_month' => $i['end'] ?? null],
            'skills' => fn ($i, $n) => ['position' => $n, 'name' => $i['name']],
            'languages' => fn ($i, $n) => ['position' => $n, 'name' => $i['name'], 'level' => $i['level']],
            'certifications' => fn ($i, $n) => ['position' => $n, 'name' => $i['name'] ?? '', 'issuer' => $i['issuer'] ?? '', 'issued_month' => ($i['date'] ?? null) ?: null, 'url' => $i['url'] ?? ''],
            'projects' => fn ($i, $n) => ['position' => $n, 'name' => $i['name'] ?? '', 'role' => $i['role'] ?? '', 'url' => $i['url'] ?? '', 'description' => $i['description'] ?? ''],
        ];
        $input = ['experiences' => 'experiences', 'educations' => 'education', 'skills' => 'skills', 'languages' => 'languages', 'certifications' => 'certifications', 'projects' => 'projects'];
        foreach ($input as $relation => $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $cv->{$relation}()->delete();
            foreach (array_values($data[$key]) as $n => $item) {
                $cv->{$relation}()->create($map[$relation]($item, $n));
            }
        }
    }
}
