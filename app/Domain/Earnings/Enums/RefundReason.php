<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Enums;

enum RefundReason: string
{
    case Agent = 'agent';
    case Processor = 'processor';
    case EthocaAlert = 'ethoca_alert';

    public static function labelFor(?string $reason): ?string
    {
        return $reason === null ? null : self::tryFrom($reason)?->label() ?? $reason;
    }

    public function label(): string
    {
        return match ($this) {
            self::Agent => 'Agent',
            self::Processor => 'Processor',
            self::EthocaAlert => 'Ethoca alert',
        };
    }
}
