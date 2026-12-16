<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Models\OfferReport;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Жалобы на вакансии в админке сайта: список и решение (отклонить или снять вакансию) */
class ReportController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** ?status=open|dismissed|actioned|all — открытые сначала старые, разобранные — сначала свежие */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['open', 'dismissed', 'actioned', 'all'])]]);
        $status = $request->query('status', OfferReport::OPEN);

        $query = OfferReport::query()
            ->with(['reporter:id,full_name', 'offer' => fn ($q) => $q->withTrashed()->with('company:id,name')->withCount('reports')])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status));
        $status === OfferReport::OPEN ? $query->oldest('id') : $query->latest('id');

        $page = $query->paginate(max(1, min(100, $request->integer('per_page', config('jobflow.per_page')))));

        return response()->json([
            'data' => collect($page->items())->map(fn (OfferReport $report) => $this->present($report)),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * action=dismiss — жалоба не подтвердилась;
     * action=close_offer — вакансия снимается, все открытые жалобы на неё закрываются как «приняты меры».
     */
    public function resolve(Request $request, OfferReport $report): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['dismiss', 'close_offer'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless($report->status === OfferReport::OPEN, 409, BankVerification::text(
            'Bu shikoyat allaqachon koʻrib chiqilgan.',
            'Эта жалоба уже разобрана.',
            'This report has already been resolved.',
        ));

        DB::transaction(function () use ($request, $report, $data) {
            $resolved = ['resolved_by' => $request->user()->id, 'resolved_at' => now(), 'resolution_note' => $data['note'] ?? null];

            if ($data['action'] === 'dismiss') {
                $report->forceFill([...$resolved, 'status' => OfferReport::DISMISSED])->save();

                return;
            }

            $offer = $report->offer()->withTrashed()->first();
            if ($offer && in_array($offer->status, [OfferStatus::Published, OfferStatus::Paused, OfferStatus::Moderation], true)) {
                $offer->forceFill(['status' => OfferStatus::Closed])->save();
                $this->audit->log($request->user(), $offer, 'closed_by_report', ['report_id' => $report->id]);
            }
            OfferReport::where('offer_id', $report->offer_id)->open()->update([...$resolved, 'status' => OfferReport::ACTIONED, 'updated_at' => now()]);
        });

        $report->refresh();
        $this->audit->log($request->user(), $report, $data['action'] === 'dismiss' ? 'dismissed' : 'actioned', array_filter(['note' => $data['note'] ?? null]));

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]]);
    }

    private function present(OfferReport $report): array
    {
        $offer = $report->offer;

        return [
            'id' => $report->id,
            'reason' => $report->reason,
            'comment' => $report->comment,
            'status' => $report->status,
            'created_at' => $report->created_at?->toIso8601String(),
            'resolved_at' => $report->resolved_at?->toIso8601String(),
            'resolution_note' => $report->resolution_note,
            'reporter' => $report->reporter ? ['id' => $report->reporter->id, 'full_name' => $report->reporter->full_name] : null,
            'offer' => $offer ? [
                'id' => $offer->public_id,
                'title' => $offer->title,
                'status' => $offer->status,
                'company' => ['id' => $offer->company_id, 'name' => $offer->company?->name],
                'reports_total' => (int) $offer->reports_count,
            ] : null,
        ];
    }
}
