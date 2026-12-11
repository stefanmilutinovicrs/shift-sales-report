<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;

final readonly class SalesGroup
{
    public function __construct(
        public int $creatorId,
        public Shift $shift,
        public EarningType $type,
        public SalesTotals $totals,
    ) {}
}
