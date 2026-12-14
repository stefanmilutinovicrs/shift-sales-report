<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Chargeback;
use App\Domain\Sync\Actions\SyncCreatorChargebacks;
use App\Domain\Sync\Models\SyncState;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use Database\Factories\CreatorFactory;
use Illuminate\Support\Facades\Http;
use Tests\Support\FansApiFake;

beforeEach(function () {
    $this->travelTo('2026-12-10 15:00:00');
    $this->creator = CreatorFactory::new()->createOne(['external_id' => 'acct_a']);
    $this->sync = fn () => app(SyncCreatorChargebacks::class)->handle($this->creator);
});

it('links each chargeback to its sale', function () {
    Http::fake(['*' => Http::response(FansApiFake::chargebacks([FansApiFake::chargeback('tx_1')]))]);

    ($this->sync)();

    $chargeback = Chargeback::sole();

    expect($chargeback->sale_external_id)->toBe('tx_1')
        ->and($chargeback->gross_cents)->toBe(1999)
        ->and($chargeback->status)->toBe('undo')
        ->and($chargeback->charged_back_at->toDateTimeString())->toBe('2026-12-10 12:00:00')
        ->and($chargeback->sale_occurred_at->toDateTimeString())->toBe('2026-12-09 02:00:00')
        ->and(SyncState::sole()->chargebacks_synced_at)->not->toBeNull();
});

it('keeps chargebacks that share an id but belong to different sales', function () {
    Http::fake(['*' => Http::response(FansApiFake::chargebacks([
        FansApiFake::chargeback('tx_1'),
        FansApiFake::chargeback('tx_2'),
    ]))]);

    ($this->sync)();
    ($this->sync)();

    expect(Chargeback::count())->toBe(2);
});

it('reads past a full page', function () {
    $fullPage = array_map(fn (int $i): array => FansApiFake::chargeback("tx_{$i}"), range(1, 100));

    Http::fakeSequence()
        ->push(FansApiFake::chargebacks($fullPage))
        ->push(FansApiFake::chargebacks([FansApiFake::chargeback('tx_101')]));

    ($this->sync)();

    expect(Chargeback::count())->toBe(101)
        ->and(Http::recorded()->last()[0]->data()['offset'])->toBe(100);
});

it('asks for a closed date range, which the API requires', function () {
    Http::fake(['*' => Http::response(FansApiFake::chargebacks([]))]);

    ($this->sync)();

    expect(Http::recorded()->sole()[0]->data())->toMatchArray([
        'start_date' => '2026-11-10 05:00:00',
        'end_date' => '2026-12-10 15:00:00',
    ]);
});

it('stays due and keeps the error after a failure', function () {
    Http::fake(['*' => Http::response(['error' => 'Down'], 500)]);

    expect($this->sync)->toThrow(TemporaryFailure::class);

    expect(SyncState::sole())
        ->chargebacks_synced_at->toBeNull()
        ->chargebacks_last_error->toBe('Fans API responded with 500: Down')
        ->last_error->toBeNull();
});

it('clears the error once a check succeeds', function () {
    SyncState::create(['creator_id' => $this->creator->id, 'chargebacks_last_error' => 'Down']);
    Http::fake(['*' => Http::response(FansApiFake::chargebacks([]))]);

    ($this->sync)();

    expect(SyncState::sole())
        ->chargebacks_last_error->toBeNull()
        ->chargebacks_synced_at->not->toBeNull();
});
