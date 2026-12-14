<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Services\ShiftResolver;
use Carbon\CarbonImmutable;

final readonly class ReportPeriod
{
    private function __construct(
        public string $from,
        public string $to,
    ) {}

    public static function lastDays(int $days): self
    {
        $today = (new ShiftResolver)->resolve(CarbonImmutable::now())->date;

        return new self(
            CarbonImmutable::parse($today)->subDays($days - 1)->toDateString(),
            $today,
        );
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->from, ShiftResolver::TIMEZONE)->setTime(Shift::FIRST_STARTS_AT, 0)->utc();
    }

    public function contains(string $shiftDate): bool
    {
        return $shiftDate >= $this->from && $shiftDate <= $this->to;
    }
}
