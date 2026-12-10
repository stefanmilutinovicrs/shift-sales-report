<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Data;

use App\Domain\Earnings\Enums\Shift;

final readonly class ShiftAssignment
{
    public function __construct(
        public Shift $shift,
        public string $date,
    ) {}
}
