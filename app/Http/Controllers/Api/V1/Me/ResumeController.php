<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Enums\ResumeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResumeRequest;
use App\Http\Resources\ResumeCardResource;
use App\Http\Resources\ResumeResource;
use App\Models\Resume;
use App\Services\FileStorage;
use App\Services\ResumeWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Конструктор резюме кандидата. */
class ResumeController extends Controller
{
    private const RELATIONS = ['category', 'city', 'experiences', 'educations', 'languages', 'skills', 'cv', 'user'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $resumes = $request->user()->resumes()
            ->with(['category', 'city', 'skills', 'experiences'])
            ->latest('updated_at')
            ->get();

        return ResumeCardResource::collection($resumes);
    }

    public function store(ResumeRequest $request, ResumeWriter $writer): JsonResponse
    {
        abort_if($request->user()->resumes()->count() >= 10, 422, 'Resume limit reached (10).');

        $resume = $writer->create($request->user(), $request->validated());

        return (new ResumeResource($resume->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Resume $resume): ResumeResource
    {
        $this->ensureOwner($request, $resume);

        return new ResumeResource($resume->load(self::RELATIONS));
    }

    public function update(ResumeRequest $request, Resume $resume, ResumeWriter $writer): ResumeResource
    {
        $this->ensureOwner($request, $resume);

        return new ResumeResource($writer->update($resume, $request->validated())->load(self::RELATIONS));
    }

    public function destroy(Request $request, Resume $resume): Response
    {
        $this->ensureOwner($request, $resume);
        $resume->delete();

        return response()->noContent();
    }

    /** Публикация и снятие с публикации: черновик виден только владельцу. */
    public function publish(Request $request, Resume $resume): ResumeResource
    {
        $this->ensureOwner($request, $resume);
        abort_if($resume->experiences()->count() === 0 && blank($resume->about), 422,
            'Add work experience or a summary before publishing.');

        $resume->forceFill([
            'status' => ResumeStatus::Published,
            'published_at' => $resume->published_at ?? now(),
        ])->save();

        return new ResumeResource($resume->load(self::RELATIONS));
    }

    public function hide(Request $request, Resume $resume): ResumeResource
    {
        $this->ensureOwner($request, $resume);
        $resume->forceFill(['status' => ResumeStatus::Hidden])->save();

        return new ResumeResource($resume->load(self::RELATIONS));
    }

    public function uploadFile(Request $request, Resume $resume, FileStorage $files): ResumeResource
    {
        $this->ensureOwner($request, $resume);
        $request->validate([
            'cv' => ['nullable', 'file', 'mimes:'.implode(',', config('jobflow.cv_mimes')), 'max:'.config('jobflow.cv_max_kb')],
            'photo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.config('jobflow.logo_max_kb')],
        ]);

        if ($file = $request->file('cv')) {
            $resume->cv_file_id = $files->store($file, $request->user(), 'cv')->id;
        }
        if ($photo = $request->file('photo')) {
            $resume->photo_file_id = $files->store($photo, $request->user(), 'photos')->id;
        }
        $resume->save();

        return new ResumeResource($resume->load(self::RELATIONS));
    }

    private function ensureOwner(Request $request, Resume $resume): void
    {
        abort_unless($resume->user_id === $request->user()->id, 404);
    }
}
