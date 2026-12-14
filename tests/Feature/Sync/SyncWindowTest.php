<?php

declare(strict_types=1);

use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Sync\SyncWindow;

it('reads chargebacks from no later than the start of the report', function (string $now) {
    $this->travelTo($now);

    $syncStart = app(SyncWindow::class)->historyStart();
    $reportStart = ReportPeriod::lastDays(config()->integer('fansapi.history_days'))->startsAt();

    expect($syncStart->lessThanOrEqualTo($reportStart))->toBeTrue();
})->with([
    'just after midnight in New York' => '2026-12-11 05:30:00',
    'last second of the night shift' => '2026-12-11 09:59:59',
    'first shift' => '2026-12-11 10:00:00',
    'late evening' => '2026-12-12 04:59:59',
    'day after clocks fall back' => '2026-11-02 05:30:00',
    'day after clocks spring forward' => '2027-03-15 04:30:00',
]);
