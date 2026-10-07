<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;

/**
 * Прайс тарифов: цена периода с учётом промо, как в src/lib/billing/core.ts на фронте.
 */
class PlanCatalog
{
    /** @return array{amount: int, list: int, reference: int, savings: int, savings_percent: int, promo: ?string}|null */
    public function price(string $plan, string $period, ?CarbonImmutable $now = null): ?array
    {
        $config = config("billing.plans.{$plan}");
        $months = config("billing.periods.{$period}");
        if (! $config || ! $months || ($config['custom'] ?? false)) {
            return null;
        }

        $list = $config['prices'][$period] ?? null;
        if ($list === null) {
            return null;
        }

        $promo = $this->promotion($plan, $period, $now ?? CarbonImmutable::now());
        // Скидка округляется до тысячи — тем же правилом, что и на фронте
        $amount = $promo ? (int) (round($list * (100 - $promo['percent_off']) / 100 / 1000) * 1000) : (int) $list;

        $monthly = $config['prices']['monthly'] ?? ($list / $months);
        $reference = (int) round($monthly * $months);
        $savings = max(0, $reference - $amount);

        return [
            'amount' => $amount,
            'list' => (int) $list,
            'reference' => $reference,
            'savings' => $savings,
            'savings_percent' => $reference > 0 ? (int) round($savings / $reference * 100) : 0,
            'promo' => $promo['label'] ?? null,
        ];
    }

    public function rank(string $plan): int
    {
        return (int) (config("billing.plans.{$plan}.rank") ?? 0);
    }

    public function months(string $period): int
    {
        return (int) (config("billing.periods.{$period}") ?? 1);
    }

    public function exists(string $plan): bool
    {
        return config("billing.plans.{$plan}") !== null;
    }

    private function promotion(string $plan, string $period, CarbonImmutable $now): ?array
    {
        foreach (config('billing.promotions', []) as $promo) {
            $plansOk = empty($promo['plans']) || in_array($plan, $promo['plans'], true);
            $periodsOk = empty($promo['periods']) || in_array($period, $promo['periods'], true);
            $startedOk = empty($promo['starts_at']) || $now->greaterThanOrEqualTo($promo['starts_at']);
            $notEndedOk = empty($promo['ends_at']) || $now->lessThanOrEqualTo($promo['ends_at']);

            if ($plansOk && $periodsOk && $startedOk && $notEndedOk) {
                return $promo;
            }
        }

        return null;
    }
}
