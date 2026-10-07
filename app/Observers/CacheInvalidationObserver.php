<?php

namespace App\Observers;

use App\Models\Bank;
use App\Models\Category;
use App\Models\City;
use App\Models\Company;
use App\Models\EmploymentType;
use App\Models\Offer;
use App\Models\PricingPlan;
use App\Models\Region;
use App\Models\Skill;
use App\Support\Cache\Cached;
use Illuminate\Database\Eloquent\Model;

/**
 * Сброс кэша при изменении данных: что меняли — то и чистим.
 * Вешается на модели в AppServiceProvider, поэтому работает и для API, и для админки.
 */
class CacheInvalidationObserver
{
    public function saved(Model $model): void
    {
        $this->invalidate($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    private function invalidate(Model $model): void
    {
        $tags = match (true) {
            $model instanceof Offer => [Cached::OFFERS, Cached::FACETS, Cached::MAP, Cached::BANKS, Cached::COMPANIES],
            $model instanceof Company => [Cached::COMPANIES, Cached::OFFERS],
            $model instanceof Bank => [Cached::BANKS, Cached::OFFERS, Cached::MAP],
            $model instanceof Category, $model instanceof Skill => [Cached::DICTIONARIES, Cached::OFFERS],
            $model instanceof Region, $model instanceof City => [Cached::DICTIONARIES, Cached::MAP],
            $model instanceof EmploymentType, $model instanceof PricingPlan => [Cached::DICTIONARIES],
            default => [],
        };

        if ($tags) {
            Cached::flush(...$tags);
        }
    }
}
