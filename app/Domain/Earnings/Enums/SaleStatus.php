<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Enums;

enum SaleStatus: string
{
    case Done = 'done';
    case Loading = 'loading';
    case Undo = 'undo';

    public static function labelFor(?string $status): ?string
    {
        return $status === null ? null : self::tryFrom($status)?->label() ?? $status;
    }

    public function label(): string
    {
        return match ($this) {
            self::Done => 'Completed',
            self::Loading => 'Payout pending',
            self::Undo => 'Reversed',
        };
    }
}
