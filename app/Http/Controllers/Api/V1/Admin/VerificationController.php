<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\CompanyVerification;
use App\Models\VerifiedEmailDomain;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Проверка банков в админке сайта: очередь заявок (почта банка или ручная проверка с документом)
 * и официальные почтовые домены банков. Те же правила, что в /admin на :8080.
 */
class VerificationController extends Controller
{
    private const OPEN = [CompanyVerification::PENDING_REVIEW, CompanyVerification::PENDING_CODE];

    public function __construct(private readonly AuditLogger $audit) {}

    /** ?status=pending_review|approved|rejected|all */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['pending_review', 'pending_code', 'approved', 'rejected', 'all'])]]);
        $status = $request->query('status', CompanyVerification::PENDING_REVIEW);

        $query = CompanyVerification::query()
            ->with(['company:id,name,slug', 'user:id,full_name,email'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status));
        $status === CompanyVerification::PENDING_REVIEW ? $query->oldest('id') : $query->latest('id');
        $page = $query->paginate(max(1, min(100, $request->integer('per_page', 50))));

        return response()->json([
            'data' => collect($page->items())->map(fn (CompanyVerification $item) => $this->present($item)),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function approve(Request $request, CompanyVerification $verification): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->assertOpen($verification);

        BankVerification::markVerified($verification->company, $request->user(), $data['note'] ?? null);
        $this->audit->log($request->user(), $verification, 'approved');

        return response()->json(['data' => $verification->refresh()->toApi()]);
    }

    /** Отказ — только с причиной: её видит банк в кабинете */
    public function reject(Request $request, CompanyVerification $verification): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => BankVerification::text(
            'Rad etish sababini yozing — uni bank koʻradi.',
            'Напишите причину отказа — её увидит банк.',
            'Write the reason for rejection — the bank will see it.',
        )]);
        $this->assertOpen($verification);

        $verification->forceFill([
            'status' => CompanyVerification::REJECTED,
            'code_hash' => null,
            'review_note' => $data['note'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();
        $this->audit->log($request->user(), $verification, 'rejected', ['note' => $data['note']]);

        return response()->json(['data' => $verification->toApi()]);
    }

    /**
     * Документ из ручной заявки. Ссылка подписанная и живёт 30 минут: её открывают в новой вкладке,
     * а туда токен из localStorage не попадает.
     */
    public function document(CompanyVerification $verification): StreamedResponse|Response
    {
        abort_unless($verification->document_path && Storage::disk('local')->exists($verification->document_path), 404, 'No document attached.');

        return Storage::disk('local')->download($verification->document_path);
    }

    public function domains(): JsonResponse
    {
        return response()->json(['data' => VerifiedEmailDomain::orderBy('bank_slug')->orderBy('domain')->get(['id', 'bank_slug', 'domain'])]);
    }

    public function addDomain(Request $request): JsonResponse
    {
        $request->merge(['domain' => VerifiedEmailDomain::normalize((string) $request->input('domain'))]);
        $data = $request->validate([
            'bank_slug' => ['required', Rule::exists(Bank::class, 'slug')],
            'domain' => ['required', 'max:120', 'regex:/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', Rule::unique('verified_email_domains', 'domain')],
        ], [
            'bank_slug.*' => BankVerification::text('Bankni tanlang.', 'Выберите банк из списка.', 'Choose a bank.'),
            'domain.regex' => BankVerification::text('Faqat domenni yozing, masalan kapitalbank.uz', 'Укажите только домен, например kapitalbank.uz', 'Enter just the domain, e.g. kapitalbank.uz'),
            'domain.unique' => BankVerification::text('Bu domen allaqachon qoʻshilgan.', 'Этот домен уже добавлен.', 'This domain has already been added.'),
        ]);

        $domain = VerifiedEmailDomain::create($data);
        $this->audit->log($request->user(), $domain, 'created', $data);

        return response()->json(['data' => $domain->only(['id', 'bank_slug', 'domain'])], 201);
    }

    public function removeDomain(Request $request, VerifiedEmailDomain $domain): Response
    {
        $this->audit->log($request->user(), $domain, 'deleted', $domain->only(['bank_slug', 'domain']));
        $domain->delete();

        return response()->noContent();
    }

    private function assertOpen(CompanyVerification $verification): void
    {
        if (! in_array($verification->status, self::OPEN, true)) {
            throw ValidationException::withMessages(['status' => [BankVerification::text(
                'Bu ariza boʻyicha qaror allaqachon qabul qilingan.',
                'По этой заявке уже принято решение.',
                'A decision has already been made on this request.',
            )]]);
        }
    }

    private function present(CompanyVerification $item): array
    {
        return [
            ...$item->toApi(),
            'company' => ['id' => $item->company_id, 'name' => $item->company?->name, 'slug' => $item->company?->slug],
            'requested_by' => ['name' => $item->user?->full_name, 'email' => $item->user?->email],
            'document_url' => $item->document_path
                ? URL::temporarySignedRoute('admin.verifications.document', now()->addMinutes(30), ['verification' => $item->id])
                : null,
        ];
    }
}
