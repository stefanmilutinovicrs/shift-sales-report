<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class CreatorSales
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $isConnected,
        public array $shifts,
        public SalesTotals $totals,
    ) {}
}
