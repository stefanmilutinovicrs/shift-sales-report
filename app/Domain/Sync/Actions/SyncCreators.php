<?php

declare(strict_types=1);

namespace App\Domain\Sync\Actions;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\SyncRunTracker;
use App\Integrations\FansApi\Data\AccountData;
use App\Integrations\FansApi\FansApiClient;
use Illuminate\Support\Facades\Log;

final readonly class SyncCreators
{
    public function __construct(
        private FansApiClient $api,
        private SyncRunTracker $tracker,
    ) {}

    public function handle(): void
    {
        $this->tracker->track(SyncKind::Creators, null, function (SyncRun $run): void {
            $accounts = $this->api->accounts();

            if ($accounts === []) {
                Log::warning('fansapi.empty_account_list');

                return;
            }

            $rows = collect($accounts)->map(fn (AccountData $account): array => [
                'external_id' => $account->id,
                'name' => $account->name,
                'is_connected' => $account->isConnected,
            ]);

            Creator::upsert($rows->all(), ['external_id']);
            Creator::whereNotIn('external_id', $rows->pluck('external_id'))->update(['is_connected' => false]);

            $run->records_saved = $rows->count();
        });
    }
}
