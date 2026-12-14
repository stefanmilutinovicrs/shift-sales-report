<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

enum ChargebackSource: string
{
    case Chargeback = 'chargeback';
    case Status = 'status';

    public function label(): string
    {
        return match ($this) {
            self::Chargeback => 'Chargeback',
            self::Status => 'Sale status (no chargeback yet)',
        };
    }
}
