<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Data;

use App\Domain\Earnings\Enums\EarningType;
use Carbon\CarbonImmutable;

final readonly class ChargebackData
{
    public function __construct(
        public string $externalId,
        public string $saleExternalId,
        public EarningType $type,
        public string $rawType,
        public int $grossCents,
        public int $netCents,
        public int $feeCents,
        public string $currency,
        public ?string $status,
        public CarbonImmutable $saleOccurredAt,
        public CarbonImmutable $chargedBackAt,
    ) {}
}
