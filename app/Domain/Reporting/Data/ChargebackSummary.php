<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Reporting\Enums\ChargebackOutcome;

final readonly class ChargebackSummary
{
    public int $total;

    public function __construct(
        public ChargebackTotal $deducted = new ChargebackTotal,
        public ChargebackTotal $outsidePeriod = new ChargebackTotal,
        public ChargebackTotal $saleNotFound = new ChargebackTotal,
    ) {
        $this->total = $deducted->count + $outsidePeriod->count + $saleNotFound->count;
    }

    public function with(ChargebackOutcome $outcome, int $grossCents, int $netCents): self
    {
        return match ($outcome) {
            ChargebackOutcome::Deducted => new self($this->deducted->plus($grossCents, $netCents), $this->outsidePeriod, $this->saleNotFound),
            ChargebackOutcome::SaleOutsidePeriod => new self($this->deducted, $this->outsidePeriod->plus($grossCents, $netCents), $this->saleNotFound),
            ChargebackOutcome::SaleNotFound => new self($this->deducted, $this->outsidePeriod, $this->saleNotFound->plus($grossCents, $netCents)),
        };
    }
}
