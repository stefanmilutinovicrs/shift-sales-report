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
            self::Status => 'Reversed (reported by status, chargeback not received yet)',
        };
    }
}
