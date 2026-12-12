<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CompanyStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Api\V1\OfferController as PublicOfferController;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectOfferRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\OfferCardResource;
use App\Http\Resources\OfferResource;
use App\Models\Company;
use App\Models\Offer;
use App\Notifications\OfferModerated;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ModerationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Очередь модерации (по умолчанию status=moderation, старые сверху). */
    public function offers(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(OfferStatus::class)]]);

        $page = Offer::query()
            ->where('status', $request->query('status', OfferStatus::Moderation->value))
            ->with(PublicOfferController::CARD_RELATIONS)
            ->oldest('updated_at')
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return OfferCardResource::collection($page);
    }

    public function approve(Request $request, Offer $offer): OfferResource
    {
        abort_unless($offer->status === OfferStatus::Moderation, 409, 'Only offers in moderation can be approved.');
        // Публикуются только вакансии подтверждённого банка
        BankVerification::assertCanPublish($offer->company);

        $offer->forceFill([
            'status' => OfferStatus::Published,
            'published_at' => now(),
            'expires_at' => now()->addDays(config('jobflow.offer_ttl_days')),
            'rejection_reason' => null,
        ])->save();

        $this->audit->log($request->user(), $offer, 'moderation.approved');
        $offer->author?->notify(new OfferModerated($offer));

        return new OfferResource($offer->load([...PublicOfferController::CARD_RELATIONS, 'locations.city.region', 'salaries.employmentType']));
    }

    public function reject(RejectOfferRequest $request, Offer $offer): OfferResource
    {
        abort_unless($offer->status === OfferStatus::Moderation, 409, 'Only offers in moderation can be rejected.');

        $offer->forceFill(['status' => OfferStatus::Rejected, 'rejection_reason' => $request->input('reason')])->save();

        $this->audit->log($request->user(), $offer, 'moderation.rejected', ['reason' => $request->input('reason')]);
        $offer->author?->notify(new OfferModerated($offer));

        return new OfferResource($offer->load([...PublicOfferController::CARD_RELATIONS, 'locations.city.region', 'salaries.employmentType']));
    }

    public function verifyCompany(Request $request, Company $company): CompanyResource
    {
        // Подтверждает банк и закрывает его открытые заявки на проверку
        BankVerification::markVerified($company, $request->user());
        $this->audit->log($request->user(), $company, 'verified');

        return new CompanyResource($company);
    }

    public function blockCompany(Request $request, Company $company): CompanyResource
    {
        $company->forceFill(['status' => CompanyStatus::Blocked])->save();
        // Опубликованные вакансии заблокированной компании снимаем
        $closed = $company->offers()->whereIn('status', [OfferStatus::Published, OfferStatus::Paused, OfferStatus::Moderation])
            ->update(['status' => OfferStatus::Closed]);
        $this->audit->log($request->user(), $company, 'blocked', ['offers_closed' => $closed]);

        return new CompanyResource($company);
    }
}
