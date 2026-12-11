<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\Shift;
use Closure;

final readonly class BestShift
{
    private function __construct(
        public ?Shift $gross,
        public ?Shift $net,
    ) {}

    public static function among(array $shifts): self
    {
        return new self(
            gross: self::highest($shifts, fn (ShiftSales $sales): int => $sales->totals->gross->totalCents),
            net: self::highest($shifts, fn (ShiftSales $sales): int => $sales->totals->net->totalCents),
        );
    }

    private static function highest(array $shifts, Closure $total): ?Shift
    {
        $best = collect($shifts)
            ->filter(fn (ShiftSales $sales): bool => $sales->totals->salesCount > 0)
            ->sortByDesc($total)
            ->first();

        return $best instanceof ShiftSales ? $best->shift : null;
    }
}
