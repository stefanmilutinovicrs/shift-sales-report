<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\DispatchCreatorSyncs;
use App\Domain\Sync\Actions\SyncCreators;
use App\Domain\Sync\CurrentSync;
use App\Domain\Sync\Jobs\SyncCreatorChargebacksJob;
use App\Domain\Sync\Jobs\SyncCreatorEarningsJob;
use App\Domain\Sync\Jobs\SyncCreatorsJob;
use App\Integrations\FansApi\DailyRequestBudget;
use App\Integrations\FansApi\Exceptions\FansApiException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncSales extends Command
{
    protected $signature = 'sales:sync {--account= : Sync only this Fans API account id, after refreshing the list of models}';

    protected $description = 'Queue a sales sync for every connected creator, or for one account';

    public function handle(
        DispatchCreatorSyncs $dispatchCreatorSyncs,
        CurrentSync $currentSync,
        DailyRequestBudget $dailyBudget,
        SyncCreators $syncCreators,
    ): int {
        if (! config()->boolean('fansapi.enabled')) {
            $this->info('Fans API is disabled, nothing was synced.');
            Log::info('sync.skipped', ['reason' => 'api_disabled']);

            return self::SUCCESS;
        }

        if ($dailyBudget->isSpent()) {
            $this->warn('The daily Fans API request limit is spent, nothing was synced.');
            Log::warning('sync.skipped', ['reason' => 'daily_limit_spent']);

            return self::SUCCESS;
        }

        $currentSync->start();

        $account = $this->option('account');

        if (is_string($account)) {
            return $this->syncAccount($account, $syncCreators);
        }

        $creators = Creator::connected()->get();
        $dispatchCreatorSyncs->handle(...$creators);
        Log::info('sync.started', ['creators' => $creators->count()]);

        if ($this->creatorsAreDue()) {
            SyncCreatorsJob::dispatch();
        }

        return self::SUCCESS;
    }

    private function syncAccount(string $account, SyncCreators $syncCreators): int
    {
        try {
            $syncCreators->handle();
        } catch (FansApiException $failure) {
            $this->error("The list of models could not be refreshed, nothing was synced: {$failure->getMessage()}");

            return self::FAILURE;
        }

        $creator = Creator::connected()->firstWhere('external_id', $account);

        if ($creator === null) {
            $this->error("No connected Fans API account has the id {$account}, nothing was synced.");
            $this->line('Run sales:accounts to see the connected accounts.');

            return self::FAILURE;
        }

        SyncCreatorEarningsJob::dispatch($creator);
        SyncCreatorChargebacksJob::dispatch($creator);
        Log::info('sync.started', ['creators' => 1, 'account' => $account]);
        $this->info("Queued the sales and chargeback sync of {$creator->name}.");

        return self::SUCCESS;
    }

    private function creatorsAreDue(): bool
    {
        $dueSince = now()->subHours(config()->integer('fansapi.creators_refresh_hours'));

        return Creator::where('updated_at', '>', $dueSince)->doesntExist();
    }
}
