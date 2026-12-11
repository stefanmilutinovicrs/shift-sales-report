<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

enum ChargebackOutcome: string
{
    case Deducted = 'deducted';
    case SaleOutsidePeriod = 'sale_outside_period';
    case SaleNotFound = 'sale_not_found';

    public function label(): string
    {
        return match ($this) {
            self::Deducted => 'Deducted',
            self::SaleOutsidePeriod => 'No, sale outside period',
            self::SaleNotFound => 'No, sale not found',
        };
    }
}
