<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;

final readonly class ShiftSales
{
    public function __construct(
        public Shift $shift,
        public string $label,
        public string $hours,
        public SalesTotals $totals,
        public array $types,
    ) {}

    public static function forEveryShift(SalesGroups $groups): array
    {
        return array_map(
            fn (Shift $shift): self => self::forShift($shift, $groups->forShift($shift)),
            Shift::cases(),
        );
    }

    private static function forShift(Shift $shift, SalesGroups $groups): self
    {
        return new self(
            shift: $shift,
            label: $shift->label(),
            hours: $shift->hours(),
            totals: $groups->totals(),
            types: array_map(
                fn (EarningType $type): TypeSales => new TypeSales($type, $type->label(), $groups->forType($type)->totals()),
                EarningType::cases(),
            ),
        );
    }
}
