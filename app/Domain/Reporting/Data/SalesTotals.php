<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class SalesTotals
{
    public function __construct(
        public int $salesCount = 0,
        public Amount $gross = new Amount,
        public Amount $net = new Amount,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->salesCount + $other->salesCount,
            $this->gross->plus($other->gross),
            $this->net->plus($other->net),
        );
    }
}
