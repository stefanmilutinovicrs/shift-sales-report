<?php

declare(strict_types=1);

namespace App\Domain\Sync\Enums;

enum SyncKind: string
{
    case Creators = 'creators';
    case Earnings = 'earnings';
    case Chargebacks = 'chargebacks';
}
