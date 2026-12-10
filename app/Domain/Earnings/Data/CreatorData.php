<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Data;

final readonly class CreatorData
{
    public function __construct(
        public string $externalId,
        public string $name,
    ) {}
}
