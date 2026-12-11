<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class ChargebackLine
{
    public function __construct(
        public int $id,
        public string $creator,
        public string $type,
        public string $shift,
        public int $grossCents,
        public int $netCents,
        public ?string $status,
        public string $saleOccurredAt,
        public string $chargedBackAt,
        public string $outcome,
    ) {}
}
