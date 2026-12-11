<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\EarningType;

final readonly class TypeSales
{
    public function __construct(
        public EarningType $type,
        public string $label,
        public SalesTotals $totals,
    ) {}
}
