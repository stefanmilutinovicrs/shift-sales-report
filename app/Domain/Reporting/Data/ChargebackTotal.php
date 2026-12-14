<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class ChargebackTotal
{
    public function __construct(
        public int $count = 0,
        public int $grossCents = 0,
        public int $netCents = 0,
    ) {}

    public function plus(int $grossCents, int $netCents): self
    {
        return new self($this->count + 1, $this->grossCents + $grossCents, $this->netCents + $netCents);
    }
}
