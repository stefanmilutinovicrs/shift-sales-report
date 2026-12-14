<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Creator;
use Database\Factories\ChargebackFactory;
use Database\Factories\CreatorFactory;
use Database\Factories\EarningFactory;

beforeEach(function () {
    $this->withoutVite()->travelTo('2026-12-11 17:00:00');
    $this->page = fn (array $query = []): array => $this->get('/?'.http_build_query($query))
        ->assertOk()
        ->inertiaProps('chargebacks');
});

function chargebacksFor(string $name, int $count): Creator
{
    $creator = CreatorFactory::new()->createOne(['name' => $name]);
    ChargebackFactory::new()->count($count)->create(['creator_id' => $creator->id]);

    return $creator;
}

it('splits chargebacks into pages without repeating any', function () {
    chargebacksFor('Anna', 12);

    $first = ($this->page)();
    $second = ($this->page)(['chargeback_page' => 2]);
    $ids = [...array_column($first['lines'], 'id'), ...array_column($second['lines'], 'id')];

    expect($first)->toMatchArray(['page' => 1, 'pageCount' => 2, 'total' => 12])
        ->and($first['lines'])->toHaveCount(10)
        ->and($second['lines'])->toHaveCount(2)
        ->and(array_unique($ids))->toHaveCount(12);
});

it('shows the newest chargebacks first', function () {
    $anna = CreatorFactory::new()->createOne();
    $older = ChargebackFactory::new()->createOne(['creator_id' => $anna->id, 'charged_back_at' => '2026-12-01 12:00:00']);
    $newer = ChargebackFactory::new()->createOne(['creator_id' => $anna->id, 'charged_back_at' => '2026-12-02 12:00:00']);

    expect(array_column(($this->page)()['lines'], 'id'))->toBe([$newer->id, $older->id]);
});

it('searches by part of the model name, ignoring case', function () {
    chargebacksFor('Anna Main', 2);
    chargebacksFor('Bella', 1);

    $result = ($this->page)(['chargeback_search' => ' MAIN ']);

    expect($result)->toMatchArray(['search' => 'MAIN', 'total' => 2])
        ->and(array_column($result['lines'], 'creator'))->toBe(['Anna Main', 'Anna Main']);
});

it('pages through search results', function () {
    chargebacksFor('Anna', 11);
    chargebacksFor('Bella', 5);

    $result = ($this->page)(['chargeback_search' => 'anna', 'chargeback_page' => 2]);

    expect($result)->toMatchArray(['page' => 2, 'pageCount' => 2, 'total' => 11])
        ->and($result['lines'])->toHaveCount(1);
});

it('treats wildcards in the search as plain text', function (string $search) {
    chargebacksFor('Anna', 1);

    expect(($this->page)(['chargeback_search' => $search])['total'])->toBe(0);
})->with(['%', '_', '\\']);

it('falls back to a page that exists', function (mixed $page, int $expected) {
    chargebacksFor('Anna', 12);

    expect(($this->page)(['chargeback_page' => $page])['page'])->toBe($expected);
})->with([[99, 2], [0, 1], [-3, 1], ['abc', 1]]);

it('ignores a search that is not text', function () {
    chargebacksFor('Anna', 1);

    expect(($this->page)(['chargeback_search' => ['x']])['total'])->toBe(1);
});

it('leaves out chargebacks from before the period', function () {
    ChargebackFactory::new()->createOne(['charged_back_at' => '2026-11-12 04:59:59']);

    expect(($this->page)()['total'])->toBe(0);
});

it('says whether each chargeback was deducted', function (string $soldAt, bool $saleIsKnown, string $outcome) {
    $sale = EarningFactory::new()->occurredAt($soldAt)->createOne();
    ChargebackFactory::new()->forSale($sale)->createOne();

    if (! $saleIsKnown) {
        $sale->delete();
    }

    expect(($this->page)()['lines'][0]['outcome'])->toBe($outcome);
})->with([
    ['2026-12-10 15:00:00', true, 'Deducted'],
    ['2026-12-10 15:00:00', false, 'No, sale not found'],
    ['2026-10-01 15:00:00', true, 'No, sale outside period'],
    ['2026-10-01 15:00:00', false, 'No, sale outside period'],
]);

it('lists a reversed sale before its chargeback arrives', function () {
    $sale = EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['status' => 'undo', 'refund_reason' => 'agent']);

    $result = ($this->page)();

    expect($result['total'])->toBe(1)
        ->and($result['lines'][0])->toMatchArray([
            'id' => $sale->id,
            'source' => 'status',
            'sourceLabel' => 'Sale status (no chargeback yet)',
            'status' => 'Reversed',
            'refundReason' => 'Agent',
            'chargedBackAt' => null,
            'saleOccurredAt' => '2026-12-10T15:00:00Z',
            'outcome' => 'Deducted',
        ]);
});

it('keeps one line once the chargeback of a reversed sale arrives', function () {
    $sale = EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['status' => 'undo', 'refund_reason' => 'processor']);
    $chargeback = ChargebackFactory::new()->forSale($sale)->createOne();

    $result = ($this->page)();

    expect($result['total'])->toBe(1)
        ->and($result['lines'][0])->toMatchArray([
            'id' => $chargeback->id,
            'source' => 'chargeback',
            'sourceLabel' => 'Chargeback',
            'status' => 'Reversed',
            'refundReason' => 'Processor',
            'outcome' => 'Deducted',
        ]);
});

it('shows the status of a chargeback in words and an unknown one as it came', function (string $status, string $label) {
    ChargebackFactory::new()->createOne(['status' => $status, 'charged_back_at' => '2026-12-10 16:00:00']);

    expect(($this->page)()['lines'][0]['status'])->toBe($label);
})->with([
    ['done', 'Completed'],
    ['loading', 'Payout pending'],
    ['undo', 'Reversed'],
    ['on_hold', 'on_hold'],
]);

it('shows the refund reason in words and an unknown one as it came', function (string $reason, string $label) {
    EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['status' => 'undo', 'refund_reason' => $reason]);

    expect(($this->page)()['lines'][0]['refundReason'])->toBe($label);
})->with([
    ['agent', 'Agent'],
    ['processor', 'Processor'],
    ['ethoca_alert', 'Ethoca alert'],
    ['bank_dispute', 'bank_dispute'],
]);

it('shows no refund reason when the sale of a chargeback is missing', function () {
    ChargebackFactory::new()->createOne(['charged_back_at' => '2026-12-10 16:00:00']);

    expect(($this->page)()['lines'][0])->toMatchArray(['status' => 'Reversed', 'refundReason' => null]);
});

it('leaves out reversed sales from before the period', function () {
    EarningFactory::new()->occurredAt('2026-11-12 09:59:59')->createOne(['status' => 'undo']);

    expect(($this->page)()['total'])->toBe(0);
});

it('searches reversed sales by model too', function () {
    $bella = CreatorFactory::new()->createOne(['name' => 'Bella']);
    EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['creator_id' => $bella->id, 'status' => 'undo']);
    chargebacksFor('Anna', 1);

    expect(array_column(($this->page)(['chargeback_search' => 'bel'])['lines'], 'creator'))->toBe(['Bella']);
});

it('sums up every chargeback of the period, not only the shown page', function () {
    $anna = CreatorFactory::new()->createOne(['name' => 'Anna']);
    $inPeriod = fn (int $gross) => EarningFactory::new()->occurredAt('2026-12-10 15:00:00')
        ->createOne(['creator_id' => $anna->id, 'gross_cents' => $gross, 'net_cents' => $gross * 8 / 10]);

    foreach (range(1, 11) as $cents) {
        ChargebackFactory::new()->forSale($inPeriod($cents * 100))->createOne();
    }
    $inPeriod(5000)->update(['status' => 'undo']);
    ChargebackFactory::new()->count(2)->create([
        'creator_id' => $anna->id,
        'gross_cents' => 700,
        'net_cents' => 560,
        'sale_occurred_at' => '2026-10-01 15:00:00',
    ]);

    $result = ($this->page)();

    expect($result['total'])->toBe(14)
        ->and($result['lines'])->toHaveCount(10)
        ->and($result['summary'])->toBe([
            'total' => 14,
            'deducted' => ['count' => 12, 'grossCents' => 11600, 'netCents' => 9280],
            'outsidePeriod' => ['count' => 2, 'grossCents' => 1400, 'netCents' => 1120],
            'saleNotFound' => ['count' => 0, 'grossCents' => 0, 'netCents' => 0],
        ]);
});

it('deducts in the summary exactly what the report deducts', function () {
    $anna = CreatorFactory::new()->createOne();
    ChargebackFactory::new()->forSale(EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['creator_id' => $anna->id]))->createOne();
    EarningFactory::new()->occurredAt('2026-12-09 03:00:00')->createOne(['creator_id' => $anna->id, 'status' => 'undo']);
    ChargebackFactory::new()->createOne(['creator_id' => $anna->id, 'sale_occurred_at' => '2026-10-01 15:00:00']);

    $summary = ($this->page)()['summary'];
    $report = $this->get('/')->inertiaProps('report');

    expect($summary['deducted']['grossCents'])->toBe($report['totals']['gross']['chargebacksCents'])
        ->and($summary['deducted']['netCents'])->toBe($report['totals']['net']['chargebacksCents'])
        ->and($summary['deducted']['count'])->toBe(2);
});

it('counts a chargeback whose sale is missing apart from the rest', function () {
    ChargebackFactory::new()->createOne(['sale_occurred_at' => '2026-12-10 15:00:00', 'gross_cents' => 900, 'net_cents' => 720]);

    $result = ($this->page)();

    expect($result['summary']['saleNotFound'])->toBe(['count' => 1, 'grossCents' => 900, 'netCents' => 720])
        ->and($result['lines'][0]['deducted'])->toBeFalse();
});

it('marks which lines were deducted', function () {
    ChargebackFactory::new()->forSale(EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne())->createOne(['charged_back_at' => '2026-12-11 12:00:00']);
    ChargebackFactory::new()->createOne(['sale_occurred_at' => '2026-10-01 15:00:00', 'charged_back_at' => '2026-12-11 11:00:00']);

    expect(array_column(($this->page)()['lines'], 'deducted'))->toBe([true, false]);
});

it('starts the list when the first shift of the period starts', function () {
    $atTwoInTheMorning = ChargebackFactory::new()->createOne(['charged_back_at' => '2026-11-12 07:00:00']);
    $lastNightSecond = ChargebackFactory::new()->createOne(['charged_back_at' => '2026-11-12 09:59:59']);
    $firstShiftStarts = ChargebackFactory::new()->createOne(['charged_back_at' => '2026-11-12 10:00:00']);

    $ids = array_column(($this->page)()['lines'], 'id');

    expect($ids)->toBe([$firstShiftStarts->id])
        ->not->toContain($atTwoInTheMorning->id, $lastNightSecond->id);
});

it('lists only chargebacks in US dollars', function () {
    ChargebackFactory::new()->createOne(['currency' => 'EUR']);
    EarningFactory::new()->occurredAt('2026-12-10 15:00:00')->createOne(['status' => 'undo', 'currency' => 'EUR']);
    $usd = ChargebackFactory::new()->createOne();

    $result = ($this->page)();

    expect($result['total'])->toBe(1)
        ->and($result['lines'][0]['id'])->toBe($usd->id);
});
