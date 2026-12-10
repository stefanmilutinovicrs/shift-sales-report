<?php

declare(strict_types=1);

namespace App\Integrations\FansApi\Data;

use App\Domain\Earnings\Data\EarningData;
use Carbon\CarbonImmutable;

final readonly class EarningPage
{
    public function __construct(
        public array $earnings,
        public ?string $nextMarker,
    ) {}

    public function reachesBefore(CarbonImmutable $time): bool
    {
        return array_any(
            $this->earnings,
            fn (EarningData $earning): bool => $earning->occurredAt->lessThan($time),
        );
    }
}
