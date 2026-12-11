<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use Illuminate\Database\Eloquent\Builder;

final readonly class ApiUsage
{
    private function __construct(
        public int $requests,
        public int $credits,
    ) {}

    public static function of(Builder $runs): self
    {
        return new self(
            requests: (int) (clone $runs)->sum('api_requests'),
            credits: (int) (clone $runs)->sum('credits_used'),
        );
    }
}
