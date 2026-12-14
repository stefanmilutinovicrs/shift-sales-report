<?php

declare(strict_types=1);

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Reporting\BuildShiftReport;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Data\ShiftReport;
use Database\Factories\ChargebackFactory;
use Database\Factories\CreatorFactory;
use Database\Factories\EarningFactory;

const FIRST_SHIFT = '2026-12-10 15:00:00';
const SECOND_SHIFT = '2026-12-10 20:00:00';
const THIRD_SHIFT = '2026-12-11 04:00:00';

beforeEach(fn () => $this->travelTo('2026-12-11 17:00:00'));

function shiftReport(): ShiftReport
{
    return app(BuildShiftReport::class)->handle(ReportPeriod::lastDays(30));
}

function sale(Creator $creator, string $utcTime, int $grossCents, array $attributes = []): Earning
{
    return EarningFactory::new()->occurredAt($utcTime)->createOne([
        'creator_id' => $creator->id,
        'gross_cents' => $grossCents,
        'net_cents' => intdiv($grossCents * 8, 10),
        ...$attributes,
    ]);
}

function creator(string $name = 'Anna', bool $connected = true): Creator
{
    return CreatorFactory::new()->createOne(['name' => $name, 'is_connected' => $connected]);
}

it('splits sales by creator and shift', function () {
    $anna = creator('Anna');
    $bella = creator('Bella');
    sale($anna, FIRST_SHIFT, 1000);
    sale($anna, FIRST_SHIFT, 500);
    sale($anna, THIRD_SHIFT, 700);
    sale($bella, SECOND_SHIFT, 2000);

    $report = shiftReport();
    $gross = fn (array $shifts): array => array_map(fn ($sales) => $sales->totals->gross->totalCents, $shifts);

    expect(array_column($report->creators, 'name'))->toBe(['Anna', 'Bella'])
        ->and($gross($report->creators[0]->shifts))->toBe([1500, 0, 700])
        ->and($gross($report->creators[1]->shifts))->toBe([0, 2000, 0])
        ->and($gross($report->shifts))->toBe([1500, 2000, 700])
        ->and($report->totals->gross->totalCents)->toBe(4200)
        ->and($report->totals->net->totalCents)->toBe(3360)
        ->and($report->totals->salesCount)->toBe(4);
});

it('counts a whole night shift together across midnight', function () {
    $anna = creator();
    sale($anna, '2026-12-11 02:00:00', 100);
    sale($anna, '2026-12-11 09:59:59', 100);

    expect(shiftReport()->shifts[2]->totals->gross->totalCents)->toBe(200);
});

it('splits a shift by sale type', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000, ['type' => EarningType::Subscription]);
    sale($anna, FIRST_SHIFT, 300, ['type' => EarningType::Tip]);

    $types = collect(shiftReport()->shifts[0]->types)->mapWithKeys(
        fn ($sales) => [$sales->type->value => $sales->totals->gross->totalCents],
    );

    expect($types->all())->toBe(['subscription' => 1000, 'tip' => 300, 'ppv_message' => 0, 'other' => 0]);
});

it('covers exactly the last 30 shift days', function () {
    $anna = creator();
    sale($anna, '2026-11-12 09:59:59', 1);
    sale($anna, '2026-11-12 10:00:00', 10);
    sale($anna, '2026-12-11 16:00:00', 100);

    $report = shiftReport();

    expect($report->period->from)->toBe('2026-11-12')
        ->and($report->period->to)->toBe('2026-12-11')
        ->and($report->totals->gross->totalCents)->toBe(110);
});

it('keeps the running night shift in the period after midnight', function () {
    $this->travelTo('2026-12-11 08:00:00');
    sale(creator(), '2026-12-11 07:00:00', 100);

    $report = shiftReport();

    expect($report->period->to)->toBe('2026-12-10')
        ->and($report->totals->gross->totalCents)->toBe(100);
});

it('deducts a chargeback from the shift that made the sale', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    ChargebackFactory::new()->forSale(sale($anna, FIRST_SHIFT, 400))->createOne(['charged_back_at' => SECOND_SHIFT]);

    $report = shiftReport();
    $totals = $report->shifts[0]->totals;

    expect($totals->gross->salesCents)->toBe(1400)
        ->and($totals->gross->chargebacksCents)->toBe(400)
        ->and($totals->gross->totalCents)->toBe(1000)
        ->and($totals->net->totalCents)->toBe(800)
        ->and($report->shifts[1]->totals->gross->totalCents)->toBe(0);
});

it('does not deduct a chargeback of another creator', function () {
    $sale = sale(creator('Anna'), FIRST_SHIFT, 1000);
    ChargebackFactory::new()->forSale($sale)->createOne(['creator_id' => creator('Bella')->id]);

    expect(shiftReport()->totals->gross->totalCents)->toBe(1000);
});

it('does not guess between two identical sales', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    ChargebackFactory::new()->forSale(sale($anna, FIRST_SHIFT, 1000))->createOne();

    expect(shiftReport()->totals->gross->totalCents)->toBe(2000);
});

it('tells apart sales made in the same second by their amount', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    ChargebackFactory::new()->forSale(sale($anna, FIRST_SHIFT, 400))->createOne();

    expect(shiftReport()->totals->gross->totalCents)->toBe(1000);
});

it('deducts a sale once even when its chargeback is recorded twice', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    $sale = sale($anna, FIRST_SHIFT, 400);
    ChargebackFactory::new()->forSale($sale)->count(2)->create();

    $totals = shiftReport()->totals;

    expect($totals->gross->totalCents)->toBe(1000)
        ->and($totals->salesCount)->toBe(2);
});

it('picks the best shift after chargebacks', function () {
    $anna = creator();
    ChargebackFactory::new()->forSale(sale($anna, FIRST_SHIFT, 5000))->createOne();
    sale($anna, SECOND_SHIFT, 1000);

    $report = shiftReport();

    expect($report->bestShift->net)->toBe(Shift::Second)
        ->and($report->bestShift->gross)->toBe(Shift::Second);
});

it('picks the best shift separately for gross and net', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000, ['net_cents' => 500]);
    sale($anna, SECOND_SHIFT, 900, ['net_cents' => 800]);

    $report = shiftReport();

    expect($report->bestShift->gross)->toBe(Shift::First)
        ->and($report->bestShift->net)->toBe(Shift::Second);
});

it('has no best shift without sales', function () {
    $report = shiftReport();

    expect($report->bestShift->net)->toBeNull()
        ->and($report->totals->salesCount)->toBe(0);
});

it('shows connected creators and disconnected ones with sales', function () {
    creator('Connected');
    creator('Gone', connected: false);
    sale(creator('Left', connected: false), FIRST_SHIFT, 100);

    expect(array_column(shiftReport()->creators, 'name'))->toBe(['Connected', 'Left']);
});

it('deducts a reversed sale once before its chargeback arrives', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    sale($anna, FIRST_SHIFT, 400, ['status' => 'undo']);

    $totals = shiftReport()->totals;

    expect($totals->gross->salesCents)->toBe(1400)
        ->and($totals->gross->chargebacksCents)->toBe(400)
        ->and($totals->gross->totalCents)->toBe(1000)
        ->and($totals->salesCount)->toBe(2);
});

it('deducts a reversed sale once when its chargeback has arrived too', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    ChargebackFactory::new()->forSale(sale($anna, FIRST_SHIFT, 400, ['status' => 'undo']))->createOne();

    expect(shiftReport()->totals->gross->chargebacksCents)->toBe(400);
});

it('deducts a completed sale once its chargeback arrives', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    $sale = sale($anna, FIRST_SHIFT, 400, ['status' => 'done']);

    expect(shiftReport()->totals->gross->totalCents)->toBe(1400);

    ChargebackFactory::new()->forSale($sale)->createOne();

    expect(shiftReport()->totals->gross->totalCents)->toBe(1000);
});

it('counts a sale whose payout is pending', function () {
    sale(creator(), FIRST_SHIFT, 1000, ['status' => 'loading']);

    $totals = shiftReport()->totals;

    expect($totals->gross->totalCents)->toBe(1000)
        ->and($totals->gross->chargebacksCents)->toBe(0);
});

it('takes the same sales off gross and net', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    sale($anna, SECOND_SHIFT, 500, ['status' => 'undo', 'net_cents' => 410]);
    ChargebackFactory::new()->forSale(sale($anna, THIRD_SHIFT, 300, ['net_cents' => 230]))->createOne();

    $totals = shiftReport()->totals;

    expect($totals->gross->chargebacksCents)->toBe(800)
        ->and($totals->net->chargebacksCents)->toBe(640)
        ->and($totals->gross->totalCents)->toBe(1000)
        ->and($totals->net->totalCents)->toBe(800);
});

it('sums only US dollars and counts the sales it leaves out', function () {
    $anna = creator();
    sale($anna, FIRST_SHIFT, 1000);
    sale($anna, FIRST_SHIFT, 700, ['currency' => 'EUR']);
    sale($anna, SECOND_SHIFT, 300, ['currency' => 'GBP', 'status' => 'undo']);
    sale($anna, '2026-10-01 15:00:00', 500, ['currency' => 'EUR']);

    $report = shiftReport();

    expect($report->totals->gross->salesCents)->toBe(1000)
        ->and($report->totals->gross->chargebacksCents)->toBe(0)
        ->and($report->totals->salesCount)->toBe(1)
        ->and($report->creators[0]->totals->gross->totalCents)->toBe(1000)
        ->and($report->otherCurrencySales)->toBe(2);
});

it('picks the earliest shift when two shifts sell the same', function () {
    $anna = creator();
    sale($anna, SECOND_SHIFT, 1000);
    sale($anna, THIRD_SHIFT, 1000);
    sale($anna, FIRST_SHIFT, 400);

    $report = shiftReport();

    expect($report->bestShift->gross)->toBe(Shift::Second)
        ->and($report->bestShift->net)->toBe(Shift::Second);
});
