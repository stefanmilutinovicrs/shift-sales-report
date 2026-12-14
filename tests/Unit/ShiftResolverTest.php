<?php

declare(strict_types=1);

use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Services\ShiftResolver;
use Carbon\CarbonImmutable;

function expectShift(string $time, string $timezone, Shift $shift, string $date): void
{
    $assignment = (new ShiftResolver)->resolve(CarbonImmutable::parse($time, $timezone));

    expect($assignment->shift)->toBe($shift)
        ->and($assignment->date)->toBe($date);
}

it('places shift boundaries in New York time', function (string $time, Shift $shift, string $date) {
    expectShift($time, 'America/New_York', $shift, $date);
})->with([
    'last second of the previous night' => ['2026-12-10 04:59:59', Shift::Third, '2026-12-09'],
    'first shift starts' => ['2026-12-10 05:00:00', Shift::First, '2026-12-10'],
    'first shift ends' => ['2026-12-10 12:59:59', Shift::First, '2026-12-10'],
    'second shift starts' => ['2026-12-10 13:00:00', Shift::Second, '2026-12-10'],
    'second shift ends' => ['2026-12-10 20:59:59', Shift::Second, '2026-12-10'],
    'third shift starts' => ['2026-12-10 21:00:00', Shift::Third, '2026-12-10'],
]);

it('assigns a night sale to the date the shift started', function (string $time, string $date) {
    expectShift($time, 'America/New_York', Shift::Third, $date);
})->with([
    'before midnight' => ['2026-12-09 23:59:59', '2026-12-09'],
    'at midnight' => ['2026-12-10 00:00:00', '2026-12-09'],
    'at two in the morning' => ['2026-12-10 02:00:00', '2026-12-09'],
    'across a month' => ['2026-12-01 02:00:00', '2026-11-30'],
    'across a year' => ['2027-01-01 02:00:00', '2026-12-31'],
    'across a leap day' => ['2028-03-01 02:00:00', '2028-02-29'],
]);

it('follows New York through standard and daylight time', function (string $utc, Shift $shift, string $date) {
    expectShift($utc, 'UTC', $shift, $date);
})->with([
    'winter night' => ['2026-12-10 09:59:59', Shift::Third, '2026-12-09'],
    'winter morning' => ['2026-12-10 10:00:00', Shift::First, '2026-12-10'],
    'summer night' => ['2026-07-10 08:59:59', Shift::Third, '2026-07-09'],
    'summer morning' => ['2026-07-10 09:00:00', Shift::First, '2026-07-10'],
]);

it('keeps the night shift whole when clocks spring forward', function (string $utc, Shift $shift, string $date) {
    expectShift($utc, 'UTC', $shift, $date);
})->with([
    'shift starts in standard time' => ['2027-03-14 02:00:00', Shift::Third, '2027-03-13'],
    'just before the jump' => ['2027-03-14 06:59:59', Shift::Third, '2027-03-13'],
    'just after the jump' => ['2027-03-14 07:00:00', Shift::Third, '2027-03-13'],
    'shift ends in daylight time' => ['2027-03-14 08:59:59', Shift::Third, '2027-03-13'],
    'next shift starts' => ['2027-03-14 09:00:00', Shift::First, '2027-03-14'],
]);

it('keeps the night shift whole when clocks fall back', function (string $utc, Shift $shift, string $date) {
    expectShift($utc, 'UTC', $shift, $date);
})->with([
    'shift starts in daylight time' => ['2026-11-01 01:00:00', Shift::Third, '2026-10-31'],
    'first pass through the repeated hour' => ['2026-11-01 05:30:00', Shift::Third, '2026-10-31'],
    'second pass through the repeated hour' => ['2026-11-01 06:30:00', Shift::Third, '2026-10-31'],
    'shift ends in standard time' => ['2026-11-01 09:59:59', Shift::Third, '2026-10-31'],
    'next shift starts' => ['2026-11-01 10:00:00', Shift::First, '2026-11-01'],
]);

it('gives the same result whatever timezone the timestamp carries', function () {
    expectShift('2026-12-10 08:00:00', 'Europe/Belgrade', Shift::Third, '2026-12-09');
    expectShift('2026-12-10 07:00:00', 'UTC', Shift::Third, '2026-12-09');
});

it('splits a regular day into three equal shifts', function () {
    $start = CarbonImmutable::parse('2026-12-10 00:00:00', 'America/New_York');

    $hoursPerShift = collect(range(0, 23))
        ->map(fn (int $hour) => (new ShiftResolver)->resolve($start->addHours($hour))->shift->value)
        ->countBy()
        ->all();

    expect($hoursPerShift)->toBe([3 => 8, 1 => 8, 2 => 8]);
});

function hoursPerShift(string $fromUtc, string $toUtc): array
{
    $hours = [];

    for ($time = CarbonImmutable::parse($fromUtc, 'UTC'); $time->lessThan(CarbonImmutable::parse($toUtc, 'UTC')); $time = $time->addMinutes(30)) {
        $assignment = (new ShiftResolver)->resolve($time);
        $key = "{$assignment->date} {$assignment->shift->name}";
        $hours[$key] = ($hours[$key] ?? 0) + 0.5;
    }

    return $hours;
}

it('gives the night shift 7 hours on the 23-hour day in March', function () {
    expect(hoursPerShift('2026-03-07 10:00:00', '2026-03-08 09:00:00'))->toBe([
        '2026-03-07 First' => 8.0,
        '2026-03-07 Second' => 8.0,
        '2026-03-07 Third' => 7.0,
    ]);
});

it('gives the night shift 9 hours on the 25-hour day in November', function () {
    expect(hoursPerShift('2026-10-31 09:00:00', '2026-11-01 10:00:00'))->toBe([
        '2026-10-31 First' => 8.0,
        '2026-10-31 Second' => 8.0,
        '2026-10-31 Third' => 9.0,
    ]);
});
