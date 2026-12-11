<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class Amount
{
    public int $totalCents;

    public function __construct(
        public int $salesCents = 0,
        public int $chargebacksCents = 0,
    ) {
        $this->totalCents = $salesCents - $chargebacksCents;
    }

    public function plus(self $other): self
    {
        return new self(
            $this->salesCents + $other->salesCents,
            $this->chargebacksCents + $other->chargebacksCents,
        );
    }
}
