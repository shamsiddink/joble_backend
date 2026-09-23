<?php

namespace App\Console\Commands;

use App\Enums\OfferStatus;
use App\Models\Offer;
use Illuminate\Console\Command;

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

        $this->info("Expired: {$count}");

        return self::SUCCESS;
    }
}
