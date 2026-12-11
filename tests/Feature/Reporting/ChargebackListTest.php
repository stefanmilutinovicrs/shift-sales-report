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
