<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Enums;

enum Shift: int
{
    case First = 1;
    case Second = 2;
    case Third = 3;

    private const int FIRST_STARTS_AT = 5;

    private const int SECOND_STARTS_AT = 13;

    private const int THIRD_STARTS_AT = 21;

    public static function fromHour(int $hour): self
    {
        return match (true) {
            $hour >= self::FIRST_STARTS_AT && $hour < self::SECOND_STARTS_AT => self::First,
            $hour >= self::SECOND_STARTS_AT && $hour < self::THIRD_STARTS_AT => self::Second,
            default => self::Third,
        };
    }

    public static function startedPreviousDay(int $hour): bool
    {
        return $hour < self::FIRST_STARTS_AT;
    }

    public function label(): string
    {
        return "Shift {$this->value}";
    }

    public function hours(): string
    {
        return match ($this) {
            self::First => '5am – 1pm',
            self::Second => '1pm – 9pm',
            self::Third => '9pm – 5am',
        };
    }
}
