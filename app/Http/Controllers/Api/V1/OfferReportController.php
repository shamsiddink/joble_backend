<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\OfferReport;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Кандидат жалуется на вакансию — жалоба попадает в /admin/reports */
class OfferReportController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Offer $offer): JsonResponse
    {
        abort_unless($offer->isPublished(), 404);

        $data = $request->validate([
            'reason' => ['required', Rule::in(OfferReport::REASONS)],
            'comment' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('reason') === 'other')],
        ], [
            'reason.*' => BankVerification::text('Shikoyat sababini tanlang.', 'Выберите причину жалобы.', 'Choose a reason.'),
            'comment.required' => BankVerification::text('Nima notoʻgʻri ekanini qisqacha yozing.', 'Коротко опишите, что не так.', 'Briefly describe what is wrong.'),
        ]);

        // Одна открытая жалоба от человека на вакансию
        if (OfferReport::open()->where('offer_id', $offer->id)->where('user_id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages(['reason' => [BankVerification::text(
                'Siz bu vakansiya haqida allaqachon xabar bergansiz — moderator koʻrib chiqadi.',
                'Вы уже пожаловались на эту вакансию — модератор её проверит.',
                'You have already reported this vacancy — a moderator will review it.',
            )]]);
        }

        $report = OfferReport::create([...$data, 'offer_id' => $offer->id, 'user_id' => $request->user()->id]);

        // Много жалоб от разных людей — вакансию снимаем с показа до решения модератора
        $threshold = (int) config('jobflow.reports.auto_moderation');
        if ($threshold > 0 && OfferReport::open()->where('offer_id', $offer->id)->distinct()->count('user_id') >= $threshold) {
            $offer->forceFill(['status' => OfferStatus::Moderation])->save();
            $this->audit->log(null, $offer, 'moderation.by_reports', ['reports' => $threshold]);
        }

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]], 201);
    }
}
