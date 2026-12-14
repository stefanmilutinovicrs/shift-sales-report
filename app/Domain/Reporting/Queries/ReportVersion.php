<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;

final class ReportVersion
{
    private const int LENGTH = 16;

    public function current(): string
    {
        $parts = [
            ReportPeriod::lastDays(config()->integer('fansapi.history_days'))->to,
            SyncState::max('updated_at'),
            Creator::max('updated_at'),
            SyncRun::max('id'),
        ];

        return substr(hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR)), 0, self::LENGTH);
    }
}
