<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BankResource;
use App\Models\Bank;
use App\Services\FileStorage;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Support\Cache\Cached;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Банки: лента направлений и страница банка. */
class BankController extends Controller
{
    /** Список со счётчиками вакансий (mv_bank_counts). */
    public function index(): AnonymousResourceCollection
    {
        $banks = Cached::remember(
            Cached::BANKS,
            Cached::key('banks', ['locale' => app()->getLocale()]),
            Cached::ttl('banks'),
            fn () => Bank::query()
            ->where('banks.is_active', true)
            ->leftJoin('mv_bank_counts as mv', 'mv.bank_id', '=', 'banks.id')
            ->select('banks.*', DB::raw('coalesce(mv.offers, 0) as offers_count'))
            ->orderBy('banks.sort')
            ->get(),
        );

        return BankResource::collection($banks)
            ->additional(['meta' => ['total_offers' => (int) $banks->sum('offers_count')]]);
    }

    public function show(Bank $bank): BankResource
    {
        abort_unless($bank->is_active, 404);

        $bank = Cached::remember(
            Cached::BANKS,
            Cached::key('bank', ['slug' => $bank->slug, 'locale' => app()->getLocale()]),
            Cached::ttl('banks'),
            function () use ($bank) {
                $bank->loadCount(['offers as offers_count' => fn ($query) => $query->where('status', OfferStatus::Published)]);
                $bank->load(['city', 'companies' => fn ($query) => $query->orderBy('name')]);

                return $bank;
            },
        );

        return new BankResource($bank);
    }

    public function logo(Bank $bank, FileStorage $files): StreamedResponse
    {
        abort_unless($bank->logoFile, 404);

        return $files->download($bank->logoFile)->setPublic()->setMaxAge(86400);
    }
}
