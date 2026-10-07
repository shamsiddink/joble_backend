<?php

namespace App\Actions;

use App\Models\Cv;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\CvPdfRenderer;
use App\Services\FileStorage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Отклик с CV GoStaff: к отклику прикладывается снимок выбранной версии CV,
 * а не живой документ — работодатель не видит ни других версий, ни последующих правок.
 */
class AttachGoStaffCvToApplication
{
    public function __construct(
        private readonly CvPdfRenderer $renderer,
        private readonly FileStorage $files,
    ) {}

    public function __invoke(?User $user, string $cvId): StoredFile
    {
        if (! $user) {
            throw ValidationException::withMessages(['gostaff_cv_id' => 'Откликнуться с CV GoStaff можно только после входа.']);
        }

        $cv = Cv::where('user_id', $user->id)->find($cvId);
        if (! $cv) {
            // Чужой или несуществующий id — одинаковый ответ, чтобы не раскрывать чужие CV
            throw ValidationException::withMessages(['gostaff_cv_id' => 'CV не найдено.']);
        }

        $document = $this->renderer->render($cv);
        $name = Str::slug($cv->full_name ?: 'cv', '_').'_GoStaff.'.$document['extension'];

        return $this->files->storeContents($document['content'], $name, $document['mime'], $user, 'cv');
    }
}
