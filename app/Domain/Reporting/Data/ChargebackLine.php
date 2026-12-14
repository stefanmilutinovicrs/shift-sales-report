<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Reporting\Enums\ChargebackOutcome;
use App\Domain\Reporting\Enums\ChargebackSource;

final readonly class ChargebackLine
{
    public string $sourceLabel;

    public string $outcome;

    public bool $deducted;

    public function __construct(
        public int $id,
        public ChargebackSource $source,
        public string $creator,
        public string $type,
        public string $shift,
        public int $grossCents,
        public int $netCents,
        public ?string $status,
        public ?string $refundReason,
        public string $saleOccurredAt,
        public ?string $chargedBackAt,
        ChargebackOutcome $outcome,
    ) {
        $this->sourceLabel = $source->label();
        $this->outcome = $outcome->label();
        $this->deducted = $outcome === ChargebackOutcome::Deducted;
    }
}
