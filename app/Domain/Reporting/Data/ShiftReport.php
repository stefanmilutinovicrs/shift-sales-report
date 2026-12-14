<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class ShiftReport
{
    public function __construct(
        public ReportPeriod $period,
        public array $shifts,
        public array $creators,
        public SalesTotals $totals,
        public BestShift $bestShift,
        public int $otherCurrencySales,
    ) {}
}
