<?php

declare(strict_types=1);

use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Reporting\BuildShiftReport;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Sync\Actions\SyncCreatorEarnings;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use App\Integrations\FansApi\Exceptions\FansApiException;
use Database\Factories\CreatorFactory;
use Illuminate\Support\Facades\Http;
use Tests\Support\FansApiFake;

beforeEach(function () {
    $this->travelTo('2026-12-10 15:00:00');
    $this->creator = CreatorFactory::new()->createOne(['external_id' => 'acct_a']);
});

function syncEarnings(Creator $creator): void
{
    app(SyncCreatorEarnings::class)->handle($creator);
}

function syncEarningsExpectingFailure(Creator $creator): void
{
    expect(fn () => syncEarnings($creator))->toThrow(FansApiException::class);
}

function sentQueries(): array
{
    return Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->values()->all();
}

function savedIds(): array
{
    return Earning::orderBy('external_id')->pluck('external_id')->all();
}

it('imports every page of the history', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_3', '2026-12-10 07:00:00')], nextMarker: 300))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-01 18:00:00')], nextMarker: 200))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_1', '2026-11-20 10:00:00')]));

    syncEarnings($this->creator);

    expect(savedIds())->toBe(['tx_1', 'tx_2', 'tx_3'])
        ->and(array_column(sentQueries(), 'marker'))->toBe(['300', '200']);
});

it('places each sale in its New York shift', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('night', '2026-12-10 07:00:00'),
    ]))]);

    syncEarnings($this->creator);

    $earning = Earning::sole();

    expect($earning->shift)->toBe(Shift::Third)
        ->and($earning->shift_date->toDateString())->toBe('2026-12-09')
        ->and($earning->occurred_at->toIso8601ZuluString())->toBe('2026-12-10T07:00:00Z')
        ->and($earning->gross_cents)->toBe(1999);
});

it('saves a sale once when the same data arrives twice', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10 14:30:00'),
    ]))]);

    syncEarnings($this->creator);
    syncEarnings($this->creator);

    expect(Earning::count())->toBe(1);
});

it('saves a sale once when pages overlap or repeat it', function () {
    $repeated = FansApiFake::transaction('tx_2', '2026-12-09 15:00:00');

    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_3', '2026-12-10 07:00:00'), $repeated, $repeated], nextMarker: 200))
        ->push(FansApiFake::transactions([$repeated, FansApiFake::transaction('tx_1', '2026-12-01 10:00:00')]));

    syncEarnings($this->creator);

    expect(savedIds())->toBe(['tx_1', 'tx_2', 'tx_3']);
});

it('updates a sale whose status changed', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 14:30:00', ['status' => 'loading'])]))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 14:30:00', ['status' => 'done'])]));

    syncEarnings($this->creator);
    syncEarnings($this->creator);

    expect(Earning::sole()->status)->toBe('done');
});

it('does not move the cursor when a later page fails', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-10 07:00:00')], nextMarker: 200))
        ->push(['error' => 'Down'], 503);

    syncEarningsExpectingFailure($this->creator);

    $state = SyncState::sole();

    expect($state->synced_through)->toBeNull()
        ->and($state->pending_page_marker)->toBe('200')
        ->and($state->last_error)->toContain('503')
        ->and(savedIds())->toBe(['tx_2']);
});

it('resumes from the failed page without paying for saved pages again', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-10 07:00:00')], nextMarker: 200))
        ->push(['error' => 'Down'], 503)
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_1', '2026-11-20 10:00:00')]));

    syncEarningsExpectingFailure($this->creator);
    syncEarnings($this->creator);

    expect(savedIds())->toBe(['tx_1', 'tx_2'])
        ->and(sentQueries())->toHaveCount(3)
        ->and(sentQueries()[2]['marker'])->toBe('200')
        ->and(SyncState::sole()->last_error)->toBeNull();
});

it('catches sales made while an interrupted sync was waiting', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-10 14:00:00')], nextMarker: 200))
        ->push(['error' => 'Down'], 503)
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_1', '2026-11-20 10:00:00')]))
        ->push(FansApiFake::transactions([
            FansApiFake::transaction('tx_3', '2026-12-10 16:00:00'),
            FansApiFake::transaction('tx_2', '2026-12-10 14:00:00'),
        ]));

    syncEarningsExpectingFailure($this->creator);

    $this->travelTo('2026-12-10 18:00:00');
    syncEarnings($this->creator);

    expect(SyncState::sole()->synced_through->toDateTimeString())->toBe('2026-12-10 15:00:00');

    syncEarnings($this->creator);

    expect(savedIds())->toBe(['tx_1', 'tx_2', 'tx_3']);
});

it('reads one page after the first sync even when the API offers more', function () {
    SyncState::create(['creator_id' => $this->creator->id, 'synced_through' => '2026-12-10 14:45:00']);

    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx_new', '2026-12-10 14:50:00'),
        FansApiFake::transaction('tx_old', '2026-12-10 13:00:00'),
    ], nextMarker: 100))]);

    syncEarnings($this->creator);

    Http::assertSentCount(1);
    expect(sentQueries()[0]['startDate'])->toBe('2026-12-09 13:45:00')
        ->and(SyncState::sole()->synced_through->toDateTimeString())->toBe('2026-12-10 15:00:00');
});

it('reads on until it reaches the previous sync after a long outage', function () {
    SyncState::create(['creator_id' => $this->creator->id, 'synced_through' => '2026-12-08 15:00:00']);

    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_3', '2026-12-10 14:00:00')], nextMarker: 300))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-09 14:00:00')], nextMarker: 200))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_1', '2026-12-08 13:00:00')], nextMarker: 100));

    syncEarnings($this->creator);

    expect(savedIds())->toBe(['tx_1', 'tx_2', 'tx_3']);
    Http::assertSentCount(3);
});

it('pauses at the page cap and continues on the next run', function () {
    config(['fansapi.max_pages_per_run' => 1]);
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_2', '2026-12-10 07:00:00')], nextMarker: 200))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx_1', '2026-12-01 07:00:00')]));

    syncEarnings($this->creator);
    expect(SyncState::sole()->synced_through)->toBeNull();

    syncEarnings($this->creator);
    expect(SyncState::sole()->synced_through)->not->toBeNull()
        ->and(savedIds())->toBe(['tx_1', 'tx_2']);
});

it('stops paying when the API keeps returning the same marker', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([
        FansApiFake::transaction('tx', '2026-12-10 07:00:00'),
    ], nextMarker: 200))]);

    syncEarningsExpectingFailure($this->creator);

    Http::assertSentCount(2);
});

it('starts over when the API rejects a saved marker', function () {
    SyncState::create([
        'creator_id' => $this->creator->id,
        'pending_synced_through' => '2026-12-10 14:00:00',
        'pending_page_marker' => '200',
    ]);
    Http::fakeSequence()
        ->push(['error' => 'Invalid marker'], 400)
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 07:00:00')]));

    syncEarningsExpectingFailure($this->creator);
    syncEarnings($this->creator);

    expect(sentQueries()[1])->not->toHaveKey('marker')
        ->and(savedIds())->toBe(['tx']);
});

it('reports requests and credits for each run', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 07:00:00')], nextMarker: 200), 200, ['x-ofapi-credits-used' => '1'])
        ->push(['error' => 'Down'], 503, ['x-ofapi-credits-used' => '1']);

    syncEarningsExpectingFailure($this->creator);

    $run = SyncRun::sole();

    expect($run->status)->toBe(SyncRunStatus::Failed)
        ->and($run->api_requests)->toBe(2)
        ->and($run->credits_used)->toBe(2)
        ->and($run->records_saved)->toBe(1);
});

it('saves what the API answered when a run fails', function () {
    Http::fake(['*' => Http::response(['error' => 'VALIDATION_ERROR', 'message' => 'Bad date'], 422)]);

    syncEarningsExpectingFailure($this->creator);

    $run = SyncRun::sole();

    expect($run->error)->toBe('Fans API responded with 422: VALIDATION_ERROR')
        ->and($run->error_details['status'])->toBe(422)
        ->and($run->error_details['body'])->toBe(['error' => 'VALIDATION_ERROR', 'message' => 'Bad date']);
});

it('saves no details for a run that succeeds', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);

    syncEarnings($this->creator);

    expect(SyncRun::sole()->error_details)->toBeNull();
});

it('deducts a sale once when the next sync reports it reversed', function () {
    Http::fakeSequence()
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 14:30:00', ['status' => 'done'])]))
        ->push(FansApiFake::transactions([FansApiFake::transaction('tx', '2026-12-10 14:30:00', ['status' => 'undo', 'refundReason' => 'ethoca_alert'])]));

    syncEarnings($this->creator);
    $this->travelTo('2026-12-10 15:15:00');
    syncEarnings($this->creator);

    $totals = app(BuildShiftReport::class)->handle(ReportPeriod::lastDays(30))->totals;

    expect(Earning::sole())->status->toBe('undo')->refund_reason->toBe('ethoca_alert')
        ->and($totals->gross->salesCents)->toBe(1999)
        ->and($totals->gross->chargebacksCents)->toBe(1999)
        ->and($totals->gross->totalCents)->toBe(0);
});
