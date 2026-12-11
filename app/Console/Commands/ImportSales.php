<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Earnings\Models\Chargeback;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Sync\Actions\SyncCreatorChargebacks;
use App\Domain\Sync\Actions\SyncCreatorEarnings;
use App\Domain\Sync\Actions\SyncCreators;
use App\Domain\Sync\CurrentSync;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use App\Integrations\FansApi\Exceptions\RequestLimitReached;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use App\Integrations\FansApi\FansApiClient;
use Closure;
use Illuminate\Console\Command;
use Throwable;

class ImportSales extends Command
{
    private const array RETRY_DELAYS_MS = [5_000, 20_000, 60_000];

    protected $signature = 'sales:import {--max-requests=50 : Stop after this many paid API requests}';

    protected $description = 'Import the sales history once and keep the raw responses on this machine';

    public function handle(
        FansApiClient $api,
        SyncCreators $syncCreators,
        SyncCreatorEarnings $syncEarnings,
        SyncCreatorChargebacks $syncChargebacks,
        CurrentSync $currentSync,
    ): int {
        $maxRequests = (int) $this->option('max-requests');

        if (config()->string('fansapi.key') === '') {
            $this->error('FANSAPI_KEY is empty.');

            return self::FAILURE;
        }

        if (! $this->confirm("This uses paid credits. Send up to {$maxRequests} requests to the live API?")) {
            $this->info('Cancelled, no requests were sent.');

            return self::FAILURE;
        }

        config(['fansapi.enabled' => true, 'fansapi.record_responses' => true]);
        $currentSync->start();
        $api->limitRequests($maxRequests);

        try {
            $succeeded = $this->attempt('creators', fn () => $syncCreators->handle());

            foreach (Creator::connected()->get() as $creator) {
                $earningsImported = $this->attempt("{$creator->name}: sales", fn () => $syncEarnings->handle($creator));
                $chargebacksImported = $this->attempt("{$creator->name}: chargebacks", fn () => $syncChargebacks->handle($creator));

                $succeeded = $succeeded && $earningsImported && $chargebacksImported;
            }
        } catch (RequestLimitReached $limitReached) {
            $this->error("Stopped: {$limitReached->getMessage()}");
            $succeeded = false;
        }

        $this->table(['Requests', 'Credits', 'Creators', 'Sales', 'Chargebacks'], [[
            $api->requestsSent(),
            $api->creditsUsed(),
            Creator::count(),
            Earning::count(),
            Chargeback::count(),
        ]]);

        return $succeeded ? self::SUCCESS : self::FAILURE;
    }

    private function attempt(string $label, Closure $sync): bool
    {
        try {
            retry(self::RETRY_DELAYS_MS, $sync, when: fn (Throwable $exception): bool => $exception instanceof TemporaryFailure);
        } catch (PermanentFailure|TemporaryFailure $exception) {
            $this->error("{$label}: {$exception->getMessage()}");

            return false;
        }

        $this->info("{$label}: done");

        return true;
    }
}
