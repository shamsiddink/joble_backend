<?php

namespace App\Console\Commands;

use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Support\Cache\Cached;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireOffers extends Command
{
    protected $signature = 'offers:expire';

    protected $description = 'Снять с публикации вакансии с истёкшим expires_at';

    public function handle(): int
    {
        $count = Offer::query()
            ->whereIn('status', [OfferStatus::Published, OfferStatus::Paused])
            ->where('expires_at', '<', now())
            ->update(['status' => OfferStatus::Expired, 'updated_at' => now()]);

        // Флаг «в топе» — индексируемая замена выражению с now() в сортировке ленты
        $featured = DB::update(<<<'SQL'
            UPDATE offers
               SET is_featured = (featured_until IS NOT NULL AND featured_until > now())
             WHERE is_featured <> (featured_until IS NOT NULL AND featured_until > now())
        SQL);

        if ($count || $featured) {
            Cached::flush(Cached::OFFERS, Cached::FACETS, Cached::MAP);
        }

        $this->info("Expired: {$count}, featured updated: {$featured}");

        return self::SUCCESS;
    }
}
