<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Enums;

enum EarningType: string
{
    case Subscription = 'subscription';
    case Tip = 'tip';
    case PpvMessage = 'ppv_message';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Subscription => 'Subscriptions',
            self::Tip => 'Tips',
            self::PpvMessage => 'PPV messages',
            self::Other => 'Other',
        };
    }
}
