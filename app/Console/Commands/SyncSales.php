<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\DispatchCreatorSyncs;
use App\Domain\Sync\CurrentSync;
use App\Domain\Sync\Jobs\SyncCreatorsJob;
use App\Integrations\FansApi\DailyRequestBudget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncSales extends Command
{
    protected $signature = 'sales:sync';

    protected $description = 'Queue a sales sync for every connected creator';

    public function handle(
        DispatchCreatorSyncs $dispatchCreatorSyncs,
        CurrentSync $currentSync,
        DailyRequestBudget $dailyBudget,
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

        $creators = Creator::connected()->get();
        $dispatchCreatorSyncs->handle(...$creators);
        Log::info('sync.started', ['creators' => $creators->count()]);

        if ($this->creatorsAreDue()) {
            SyncCreatorsJob::dispatch();
        }

        return self::SUCCESS;
    }

    private function creatorsAreDue(): bool
    {
        $dueSince = now()->subHours(config()->integer('fansapi.creators_refresh_hours'));

        return Creator::where('updated_at', '>', $dueSince)->doesntExist();
    }
}
