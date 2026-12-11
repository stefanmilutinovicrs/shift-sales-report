<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class LastSync
{
    public function __construct(
        public string $at,
        public ApiUsage $usage,
    ) {}
}
