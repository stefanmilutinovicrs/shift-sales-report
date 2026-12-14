<?php

declare(strict_types=1);

namespace App\Domain\Sync\Actions;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use Throwable;

final readonly class RecordJobFailure
{
    public function handle(SyncKind $kind, ?Creator $creator, ?Throwable $exception): void
    {
        $error = $exception?->getMessage() ?? 'The sync job failed.';

        SyncRun::query()
            ->where('kind', $kind)
            ->where('creator_id', $creator?->id)
            ->where('status', SyncRunStatus::Running)
            ->update([
                'status' => SyncRunStatus::Failed,
                'error' => $error,
                'finished_at' => now(),
            ]);

        $column = match ($kind) {
            SyncKind::Earnings => 'last_error',
            SyncKind::Chargebacks => 'chargebacks_last_error',
            SyncKind::Creators => null,
        };

        if ($creator !== null && $column !== null) {
            SyncState::updateOrCreate(['creator_id' => $creator->id], [$column => $error]);
        }
    }
}
