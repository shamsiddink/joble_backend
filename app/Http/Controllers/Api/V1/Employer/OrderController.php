<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PricingPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Заказ тарифа. Создаётся в статусе pending; оплата (Payme/Click/Uzum) подключается отдельно.
 */
class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $page = Order::query()
            ->unless(app(\App\Support\Tenancy\TenantContext::class)->has(), fn ($query) => $query
                ->whereIn('company_id', $request->user()->companies()->pluck('companies.id')))
            ->with(['plan', 'offer'])
            ->latest()
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return OrderResource::collection($page);
    }

    public function store(OrderRequest $request): JsonResponse
    {
        $company = Company::findOrFail($request->integer('company_id'));
        Gate::authorize('update', $company);

        $offer = $request->filled('offer_id') ? Offer::where('public_id', $request->input('offer_id'))->firstOrFail() : null;
        abort_if($offer && $offer->company_id !== $company->id, 422, 'The offer belongs to another company.');

        $plan = PricingPlan::where('code', $request->input('plan'))->firstOrFail();

        $order = Order::create([
            'company_id' => $company->id,
            'offer_id' => $offer?->id,
            'pricing_plan_id' => $plan->id,
            'created_by' => $request->user()->id,
            'amount_uzs' => $plan->price_uzs,
            'status' => OrderStatus::Pending,
            'provider' => $request->input('provider'),
        ]);

        return (new OrderResource($order->load(['plan', 'offer'])))->response()->setStatusCode(201);
    }
}
