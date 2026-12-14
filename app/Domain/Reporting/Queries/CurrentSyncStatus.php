<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Reporting\Data\ApiUsage;
use App\Domain\Reporting\Data\LastSync;
use App\Domain\Reporting\Data\SyncStatus;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;

final class CurrentSyncStatus
{
    public function get(): SyncStatus
    {
        $connected = Creator::connected()->orderBy('id')->pluck('id');
        $synced = SyncState::whereIn('creator_id', $connected)
            ->whereNotNull('last_success_at')
            ->oldest('last_success_at')
            ->get();
        $everyCreatorSynced = $synced->count() === $connected->count();

        return new SyncStatus(
            lastSyncedAt: $everyCreatorSynced ? $synced->first()?->last_success_at?->toIso8601ZuluString() : null,
            connectedCreators: $connected->count(),
            pendingCreatorIds: $connected->diff($synced->whereNull('last_error')->whereNull('chargebacks_last_error')->pluck('creator_id'))->values()->all(),
            lastSync: $this->lastSync(),
            modelListFailed: $this->modelListFailed(),
        );
    }

    private function modelListFailed(): bool
    {
        return SyncRun::where('kind', SyncKind::Creators)->latest('started_at')->latest('id')->value('status') === SyncRunStatus::Failed;
    }

    private function lastSync(): ?LastSync
    {
        $run = SyncRun::whereNotNull('sync_id')->latest('started_at')->latest('id')->first();

        if ($run === null) {
            return null;
        }

        return new LastSync(
            at: ($run->finished_at ?? $run->started_at)->toIso8601ZuluString(),
            usage: ApiUsage::of(SyncRun::where('sync_id', $run->sync_id)),
        );
    }
}
