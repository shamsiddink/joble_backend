<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\OfferStatus;
use App\Http\Controllers\Api\V1\OfferController as PublicOfferController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureVerifiedEmployer;
use App\Http\Requests\OfferRequest;
use App\Http\Requests\OfferTransitionRequest;
use App\Http\Resources\OfferCardResource;
use App\Http\Resources\OfferResource;
use App\Models\Company;
use App\Models\Offer;
use App\Services\AuditLogger;
use App\Services\OfferWriter;
use App\Support\BankVerification;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OfferController extends Controller
{
    private const DETAIL_RELATIONS = ['locations.city.region', 'salaries.employmentType'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Вакансии всех моих компаний. ?company_id=&status=&q= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'company_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(OfferStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        // В рабочем пространстве видны все его вакансии (глобальный скоуп тенанта),
        // без пространства — только вакансии компаний, где пользователь состоит
        $tenant = app(TenantContext::class);

        $page = Offer::query()
            ->unless($tenant->has(), fn ($query) => $query
                ->whereIn('company_id', $request->user()->companies()->pluck('companies.id')))
            ->when($request->query('company_id'), fn ($q, $id) => $q->where('company_id', $id))
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $text) => $q->where('title', 'ILIKE', '%'.addcslashes($text, '%_\\').'%'))
            ->with(PublicOfferController::CARD_RELATIONS)
            ->latest('updated_at')
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return OfferCardResource::collection($page);
    }

    public function store(OfferRequest $request, OfferWriter $writer): JsonResponse
    {
        $company = Company::findOrFail($request->integer('company_id'));
        Gate::authorize('createOffer', $company);

        $offer = $writer->create($company, $request->user(), $request->validated());

        return (new OfferResource($this->loadDetail($offer)))->response()->setStatusCode(201);
    }

    public function show(Offer $offer): OfferResource
    {
        Gate::authorize('manage', $offer);

        return new OfferResource($this->loadDetail($offer));
    }

    public function update(OfferRequest $request, Offer $offer, OfferWriter $writer): OfferResource
    {
        Gate::authorize('manage', $offer);
        // Вакансию, которая уже в ленте, правит только подтверждённый банк:
        // иначе через неё можно увести кандидатов на чужую ссылку для отклика
        abort_if(
            in_array($offer->status, [OfferStatus::Published, OfferStatus::Paused], true)
                && $offer->company?->verified_at === null && ! $request->user()->is_admin,
            403,
            EnsureVerifiedEmployer::message(),
        );
        abort_if(in_array($offer->status, [OfferStatus::Closed, OfferStatus::Expired], true), 409,
            'Closed or expired offers cannot be edited. Create a new offer instead.');

        return new OfferResource($this->loadDetail($writer->update($offer, $request->user(), $request->validated())));
    }

    public function destroy(Request $request, Offer $offer): Response
    {
        Gate::authorize('delete', $offer);

        $offer->delete();
        $this->audit->log($request->user(), $offer, 'deleted');

        return response()->noContent();
    }

    /** submit (на модерацию) / pause / resume / close */
    public function transition(OfferTransitionRequest $request, Offer $offer): OfferResource
    {
        Gate::authorize('manage', $offer);

        $action = $request->input('action');
        $rule = OfferStatus::employerTransitions()[$action];
        $from = $offer->status;

        abort_unless(in_array($from, $rule['from'], true), 409, "Action '{$action}' is not allowed for status '{$from->value}'.");
        abort_if($action === 'resume' && $offer->expires_at?->isPast(), 409, 'The offer has expired.');
        // Снова опубликовать можно только от подтверждённого банка (например, после смены банка в профиле)
        if ($rule['to'] === OfferStatus::Published) {
            BankVerification::assertCanPublish($offer->company);
        }

        $offer->status = $rule['to'];
        if ($action === 'submit') {
            $offer->rejection_reason = null;
        }
        $offer->save();
        $this->audit->log($request->user(), $offer, "status.{$action}", ['from' => $from->value, 'to' => $offer->status->value]);

        return new OfferResource($this->loadDetail($offer));
    }

    /** Статистика за последние 30 дней. */
    public function stats(Offer $offer): JsonResponse
    {
        Gate::authorize('manage', $offer);

        $days = DB::table('offer_daily_stats')
            ->where('offer_id', $offer->id)
            ->where('day', '>=', now()->subDays(29)->toDateString())
            ->orderBy('day')
            ->get(['day', 'views', 'apply_clicks', 'bookmarks'])
            ->map(fn ($r) => [
                'day' => $r->day,
                'views' => (int) $r->views,
                'apply_clicks' => (int) $r->apply_clicks,
                'bookmarks' => (int) $r->bookmarks,
            ]);

        return response()->json([
            'data' => $days,
            'meta' => [
                'views_total' => $offer->views_count,
                'applications_total' => $offer->applications_count,
            ],
        ]);
    }

    private function loadDetail(Offer $offer): Offer
    {
        return $offer->load([...PublicOfferController::CARD_RELATIONS, ...self::DETAIL_RELATIONS]);
    }
}
