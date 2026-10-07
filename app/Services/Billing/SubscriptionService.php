<?php

namespace App\Services\Billing;

use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Подписки работодателя: расчёт, оформление, отмена и счета.
 * Правила совпадают с src/lib/billing/core.ts — клиент считает то же для показа, сервер решает.
 */
class SubscriptionService
{
    public function __construct(private readonly PlanCatalog $catalog) {}

    public function current(?Tenant $tenant, User $user): ?Subscription
    {
        return $this->scope($tenant, $user)
            ->whereIn('status', ['active', 'pending_payment', 'past_due'])
            ->latest('id')
            ->first();
    }

    /**
     * Расчёт оформления или смены тарифа.
     *
     * @return array<string, mixed>
     */
    public function quote(string $plan, string $period, ?Subscription $current, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $price = $this->catalog->price($plan, $period, $now);

        if (! $price) {
            throw ValidationException::withMessages(['plan' => 'Для этого тарифа цена по договорённости.']);
        }

        $paid = $current && $current->isActive() && $current->price > 0 ? $current : null;
        // «Год → месяц» — всегда с конца оплаченного года, без возврата
        $annualToMonthly = $paid?->billing_period === 'annual' && $period === 'monthly';

        $upgrade = ! $paid || (! $annualToMonthly && (
            $this->monthlyValue($price['amount'], $period) > $this->monthlyValue($paid->price, $paid->billing_period)
            || ($plan === $paid->plan && $period === 'annual' && $paid->billing_period === 'monthly')
        ));

        $scheduled = $paid && ! $upgrade && config('billing.rules.downgrade_at_period_end');
        $start = $scheduled ? CarbonImmutable::parse($paid->current_period_end) : $now;
        $end = $this->addMonths($start, $this->catalog->months($period));

        $credit = ! $scheduled && $paid && config('billing.rules.prorate_upgrades')
            ? min($this->unusedCredit($paid, $now), $price['amount'])
            : 0;

        return [
            'plan' => $plan,
            'billing_period' => $period,
            'price' => $price['amount'],
            'reference_price' => $price['reference'],
            'savings' => $price['savings'],
            'savings_percent' => $price['savings_percent'],
            'credit' => $credit,
            'due_today' => $scheduled ? 0 : max(0, $price['amount'] - $credit),
            'period_start' => $start,
            'period_end' => $end,
            'next_billing_date' => $end,
            'renewal_amount' => $price['amount'],
            'scheduled' => (bool) $scheduled,
            'effective_at' => $start,
        ];
    }

    /** Неиспользованный остаток текущего периода, округлённый вниз до тысячи. */
    public function unusedCredit(Subscription $subscription, CarbonImmutable $now): int
    {
        if (! $subscription->isActive()) {
            return 0;
        }

        $start = CarbonImmutable::parse($subscription->current_period_start)->getTimestampMs();
        $end = CarbonImmutable::parse($subscription->current_period_end)->getTimestampMs();
        $total = $end - $start;
        if ($total <= 0) {
            return 0;
        }

        $left = max(0, $end - $now->getTimestampMs());
        $step = (int) config('billing.rules.credit_rounding', 1000);

        return max(0, (int) (floor($subscription->price * $left / $total / $step) * $step));
    }

    /**
     * Оформление: повышение — сразу со счётом, понижение — отложенной сменой.
     *
     * @return array{subscription: Subscription, invoice: ?SubscriptionInvoice, payment_url: ?string}
     */
    public function checkout(
        ?Tenant $tenant,
        User $user,
        string $plan,
        string $period,
        string $paymentMethod,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $current = $this->current($tenant, $user);
        $quote = $this->quote($plan, $period, $current, $now);

        return DB::transaction(function () use ($quote, $current, $tenant, $user, $paymentMethod, $now) {
            // Понижение и «год → месяц»: текущий период дорабатывает, смена ждёт его конца
            if ($quote['scheduled'] && $current) {
                $current->forceFill([
                    'scheduled_change' => [
                        'plan' => $quote['plan'],
                        'billing_period' => $quote['billing_period'],
                        'effective_at' => $quote['effective_at']->toIso8601ZuluString(),
                    ],
                ])->save();

                return ['subscription' => $current->refresh(), 'invoice' => null, 'payment_url' => null];
            }

            $immediate = config('billing.payment_url_template') === null;

            $subscription = $current ?? new Subscription([
                'public_id' => 'sub_'.Str::lower(Str::random(16)),
                'tenant_id' => $tenant?->id,
                'owner_user_id' => $user->id,
                'started_at' => $now,
            ]);

            $subscription->forceFill([
                'public_id' => $subscription->public_id ?? 'sub_'.Str::lower(Str::random(16)),
                'tenant_id' => $tenant?->id,
                'owner_user_id' => $subscription->owner_user_id ?? $user->id,
                'started_at' => $subscription->started_at ?? $now,
                'plan' => $quote['plan'],
                'billing_period' => $quote['billing_period'],
                'price' => $quote['price'],
                'currency' => config('billing.currency'),
                'status' => $immediate ? 'active' : 'pending_payment',
                'current_period_start' => $quote['period_start'],
                'current_period_end' => $quote['period_end'],
                'next_billing_date' => $quote['next_billing_date'],
                'auto_renew' => true,
                'cancelled_at' => null,
                'payment_method' => $paymentMethod,
                'scheduled_change' => null,
            ])->save();

            $invoice = SubscriptionInvoice::create([
                'public_id' => 'inv_'.Str::lower(Str::random(16)),
                'number' => $this->invoiceNumber($now),
                'subscription_id' => $subscription->id,
                'plan' => $quote['plan'],
                'billing_period' => $quote['billing_period'],
                'issued_at' => $now,
                'period_start' => $quote['period_start'],
                'period_end' => $quote['period_end'],
                'amount' => $quote['price'],
                'credit' => $quote['credit'],
                'total' => $quote['due_today'],
                'currency' => config('billing.currency'),
                'status' => $immediate ? 'paid' : 'pending',
                'payment_method' => $paymentMethod,
                'paid_at' => $immediate ? $now : null,
            ]);

            return [
                'subscription' => $subscription->refresh(),
                'invoice' => $invoice,
                'payment_url' => $immediate ? null : $this->paymentUrl($invoice),
            ];
        });
    }

    /** Отмена: доступ до конца оплаченного периода, автопродление выключено. */
    public function cancel(Subscription $subscription, ?CarbonImmutable $now = null): Subscription
    {
        $subscription->forceFill([
            'auto_renew' => false,
            'cancelled_at' => $now ?? CarbonImmutable::now(),
            'next_billing_date' => null,
            'scheduled_change' => null,
        ])->save();

        return $subscription->refresh();
    }

    public function resume(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'auto_renew' => true,
            'cancelled_at' => null,
            'next_billing_date' => $subscription->current_period_end,
        ])->save();

        return $subscription->refresh();
    }

    public function cancelScheduledChange(Subscription $subscription): Subscription
    {
        $subscription->forceFill(['scheduled_change' => null])->save();

        return $subscription->refresh();
    }

    /** Оплата подтверждена провайдером: счёт закрыт, подписка активна. */
    public function markPaid(SubscriptionInvoice $invoice, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        DB::transaction(function () use ($invoice, $now) {
            $invoice->forceFill(['status' => 'paid', 'paid_at' => $now])->save();
            $invoice->subscription->forceFill(['status' => 'active'])->save();
        });
    }

    /** +N месяцев с сохранением дня: 31 января + 1 месяц = 28/29 февраля. */
    public function addMonths(CarbonImmutable $date, int $months): CarbonImmutable
    {
        $day = $date->day;
        $shifted = $date->startOfMonth()->addMonths($months);

        return $shifted->setDay(min($day, $shifted->daysInMonth))->setTimeFrom($date);
    }

    private function monthlyValue(int $price, string $period): float
    {
        return $price / $this->catalog->months($period);
    }

    private function scope(?Tenant $tenant, User $user)
    {
        return $tenant
            ? Subscription::where('tenant_id', $tenant->id)
            : Subscription::whereNull('tenant_id')->where('owner_user_id', $user->id);
    }

    private function invoiceNumber(CarbonImmutable $now): string
    {
        $sequence = (int) DB::table('subscription_invoices')->count() + 1;

        return sprintf('GS-%d-%06d', $now->year, $sequence);
    }

    private function paymentUrl(SubscriptionInvoice $invoice): string
    {
        return str_replace(
            ['{invoice}', '{amount}'],
            [$invoice->public_id, (string) $invoice->total],
            (string) config('billing.payment_url_template'),
        );
    }
}
