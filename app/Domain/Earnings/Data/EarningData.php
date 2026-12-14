<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Data;

use App\Domain\Earnings\Enums\EarningType;
use Carbon\CarbonImmutable;

final readonly class EarningData
{
    public CarbonImmutable $occurredAt;

    public function __construct(
        public string $externalId,
        public EarningType $type,
        public string $rawType,
        public int $grossCents,
        public int $netCents,
        public int $feeCents,
        public string $currency,
        CarbonImmutable $occurredAt,
        public ?string $status = null,
        public ?string $refundReason = null,
    ) {
        $this->occurredAt = $occurredAt->utc();
    }
}
