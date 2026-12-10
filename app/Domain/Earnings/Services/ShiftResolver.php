<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Services;

use App\Domain\Earnings\Data\ShiftAssignment;
use App\Domain\Earnings\Enums\Shift;
use Carbon\CarbonImmutable;

final class ShiftResolver
{
    public const string TIMEZONE = 'America/New_York';

    public function resolve(CarbonImmutable $occurredAt): ShiftAssignment
    {
        $localTime = $occurredAt->setTimezone(self::TIMEZONE);

        $shiftDate = Shift::startedPreviousDay($localTime->hour)
            ? $localTime->subDay()
            : $localTime;

        return new ShiftAssignment(
            shift: Shift::fromHour($localTime->hour),
            date: $shiftDate->toDateString(),
        );
    }
}
