<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Earnings\Services\ShiftResolver;
use Carbon\CarbonImmutable;

final class SyncWindow
{
    public function historyStart(): CarbonImmutable
    {
        return CarbonImmutable::now(ShiftResolver::TIMEZONE)
            ->startOfDay()
            ->subDays(config()->integer('fansapi.history_days'))
            ->utc();
    }

    public function earningsStart(?CarbonImmutable $syncedThrough): CarbonImmutable
    {
        return $syncedThrough?->subMinutes(config()->integer('fansapi.overlap_minutes'))
            ?? $this->historyStart();
    }
}
