<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\Shift;

final readonly class CreatorShiftSales
{
    public function __construct(
        public Shift $shift,
        public SalesTotals $totals,
    ) {}

    public static function forEveryShift(SalesGroups $groups): array
    {
        return array_map(
            fn (Shift $shift): self => new self($shift, $groups->forShift($shift)->totals()),
            Shift::cases(),
        );
    }
}
