<?php

namespace App\Services;

use App\Models\Cv;
use Illuminate\Support\Facades\View;

/**
 * Снимок CV для отклика. Шаблон — resources/views/cv/pdf.blade.php
 * («Классика»: одна колонка, текстовый PDF — читается ATS-системами).
 *
 * PDF собирает barryvdh/laravel-dompdf. Пакет необязательный: без него
 * прикладывается тот же документ в HTML, а в логе появляется подсказка.
 */
class CvPdfRenderer
{
    private const RELATIONS = ['experiences', 'educations', 'skills', 'languages', 'certifications', 'projects'];

    /** @return array{content: string, extension: string, mime: string} */
    public function render(Cv $cv): array
    {
        $cv->loadMissing(self::RELATIONS);
        $html = View::make('cv.pdf', ['cv' => $cv])->render();

        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            logger()->info('CV прикреплён в HTML: для PDF выполните composer require barryvdh/laravel-dompdf');

            return ['content' => $html, 'extension' => 'html', 'mime' => 'text/html'];
        }

        return [
            'content' => \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4')->output(),
            'extension' => 'pdf',
            'mime' => 'application/pdf',
        ];
    }
}
