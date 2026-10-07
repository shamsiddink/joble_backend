<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubscriptionCheckoutRequest;
use App\Http\Resources\SubscriptionInvoiceResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\SubscriptionInvoice;
use App\Services\AuditLogger;
use App\Services\Billing\SubscriptionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Подписка рабочего пространства: тариф, счета, отмена и отложенная смена.
 * Суммы считает сервер — клиентский расчёт только для показа.
 */
class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $billing,
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /** null — подписки нет, кабинет на Free. */
    public function show(Request $request): JsonResponse
    {
        $subscription = $this->billing->current($this->tenant->get(), $request->user());

        return response()->json(['data' => $subscription ? new SubscriptionResource($subscription) : null]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $subscription = $this->billing->current($this->tenant->get(), $request->user());

        return response()->json([
            'data' => $subscription
                ? SubscriptionInvoiceResource::collection($subscription->invoices()->get())
                : [],
        ]);
    }

    /** Оформление или смена тарифа. */
    public function store(SubscriptionCheckoutRequest $request): JsonResponse
    {
        $result = $this->billing->checkout(
            $this->tenant->get(),
            $request->user(),
            $request->input('plan'),
            $request->input('billing_period'),
            $request->input('payment_method'),
        );

        $this->audit->log($request->user(), $result['subscription'], 'subscription.checkout', [
            'plan' => $request->input('plan'),
            'period' => $request->input('billing_period'),
        ]);

        return response()->json([
            'data' => [
                'subscription' => new SubscriptionResource($result['subscription']),
                'invoice' => $result['invoice'] ? new SubscriptionInvoiceResource($result['invoice']) : null,
                'payment_url' => $result['payment_url'],
            ],
        ], 201);
    }

    public function cancel(Request $request): JsonResponse
    {
        return $this->respond($request, fn ($subscription) => $this->billing->cancel($subscription), 'subscription.cancelled');
    }

    public function resume(Request $request): JsonResponse
    {
        return $this->respond($request, fn ($subscription) => $this->billing->resume($subscription), 'subscription.resumed');
    }

    public function destroyScheduledChange(Request $request): JsonResponse
    {
        return $this->respond(
            $request,
            fn ($subscription) => $this->billing->cancelScheduledChange($subscription),
            'subscription.scheduled_change_cancelled',
        );
    }

    /** Подтверждение оплаты провайдером (вызывается платёжным вебхуком). */
    public function markPaid(Request $request, string $invoice): JsonResponse
    {
        $record = SubscriptionInvoice::where('public_id', $invoice)->firstOrFail();
        abort_unless(
            $record->subscription->tenant_id === $this->tenant->id()
                || $record->subscription->owner_user_id === $request->user()->id,
            403,
        );

        $this->billing->markPaid($record);

        return response()->json(['data' => new SubscriptionInvoiceResource($record->refresh())]);
    }

    private function respond(Request $request, callable $action, string $event): JsonResponse
    {
        $subscription = $this->billing->current($this->tenant->get(), $request->user());
        abort_unless($subscription, 404, 'No subscription.');

        $updated = $action($subscription);
        $this->audit->log($request->user(), $updated, $event);

        return response()->json(['data' => new SubscriptionResource($updated)]);
    }
}
