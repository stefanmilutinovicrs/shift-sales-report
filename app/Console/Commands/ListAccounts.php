<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\SyncCreators;
use App\Integrations\FansApi\DailyRequestBudget;
use App\Integrations\FansApi\Exceptions\FansApiException;
use Illuminate\Console\Command;

class ListAccounts extends Command
{
    protected $signature = 'sales:accounts';

    protected $description = 'Refresh the list of models and show the connected Fans API accounts with their ids';

    public function handle(SyncCreators $syncCreators, DailyRequestBudget $dailyBudget): int
    {
        $refreshed = $this->refresh($syncCreators, $dailyBudget);

        $accounts = Creator::connected()->orderBy('name')->orderBy('external_id')->get(['name', 'external_id']);

        if ($accounts->isEmpty()) {
            $this->info('No connected accounts.');
        } else {
            $this->table(['Name', 'Account id'], $accounts->map(fn (Creator $creator): array => [$creator->name, $creator->external_id])->all());
        }

        return $refreshed ? self::SUCCESS : self::FAILURE;
    }

    private function refresh(SyncCreators $syncCreators, DailyRequestBudget $dailyBudget): bool
    {
        if (! config()->boolean('fansapi.enabled')) {
            $this->warn('Fans API is disabled, so this is the list saved earlier and it may be out of date.');

            return true;
        }

        if ($dailyBudget->isSpent()) {
            $this->warn('The daily Fans API request limit is spent, so this is the list saved earlier and it may be out of date.');

            return true;
        }

        try {
            $syncCreators->handle();
        } catch (FansApiException $failure) {
            $this->error("The list of models could not be refreshed, so this is the list saved earlier: {$failure->getMessage()}");

            return false;
        }

        return true;
    }
}
