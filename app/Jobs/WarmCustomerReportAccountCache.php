<?php

namespace App\Jobs;

use App\Services\BroarbandAccount\AccountInfoService;
use App\Services\BroarbandAccount\BroadbandApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class WarmCustomerReportAccountCache implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;

    /**
     * @param  list<array{service_type: string, account: string, cache_key: string}>  $lookups
     */
    public function __construct(public readonly array $lookups)
    {
        $this->onConnection('redis')->onQueue('reports');
    }

    public function handle(AccountInfoService $accountInfoService): void
    {
        foreach ($this->lookups as $lookup) {
            try {
                $account = $accountInfoService->findAccount(
                    $lookup['service_type'],
                    $lookup['account'],
                );
            } catch (ConnectionException | BroadbandApiException) {
                continue;
            }

            $productId = is_array($account) ? ($account['productID'] ?? null) : null;
            $productId = is_string($productId) || is_int($productId) ? trim((string) $productId) : '';
            Cache::put($lookup['cache_key'], $productId, now()->addHours(24));
        }
    }
}
