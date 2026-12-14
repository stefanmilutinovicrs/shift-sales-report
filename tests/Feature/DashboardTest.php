<?php

declare(strict_types=1);

use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use Database\Factories\CreatorFactory;
use Database\Factories\EarningFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->withoutVite());

it('renders an empty dashboard before the first sync', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')
            ->has('report.shifts', 3)
            ->where('report.bestShift', ['gross' => null, 'net' => null])
            ->where('sync', ['lastSyncedAt' => null, 'connectedCreators' => 0, 'pendingCreatorIds' => [], 'lastSync' => null, 'modelListFailed' => false]));
});

it('sends the report to the page', function () {
    $this->travelTo('2026-12-11 17:00:00');
    EarningFactory::new()->occurredAt('2026-12-11 15:00:00')->createOne(['gross_cents' => 1000, 'net_cents' => 800]);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('report.period', ['from' => '2026-11-12', 'to' => '2026-12-11'])
        ->where('report.bestShift', ['gross' => 1, 'net' => 1])
        ->where('report.totals.gross.totalCents', 1000)
        ->where('report.totals.net.totalCents', 800)
        ->has('report.creators', 1)
        ->has('report.shifts.0.types', 4));
});

it('sends only the shift and its totals for each creator', function () {
    EarningFactory::new()->createOne();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('report.creators.0.shifts', 3)
        ->has('report.creators.0.shifts.0', fn (AssertableInertia $shift) => $shift->hasAll(['shift', 'totals'])));
});

it('reports the oldest successful sync among connected creators', function () {
    foreach (['2026-12-11 12:00:00', '2026-12-11 11:45:00'] as $time) {
        SyncState::create(['creator_id' => CreatorFactory::new()->createOne()->id, 'last_success_at' => $time]);
    }
    SyncState::create([
        'creator_id' => CreatorFactory::new()->createOne(['is_connected' => false])->id,
        'last_success_at' => '2026-12-01 00:00:00',
    ]);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sync.lastSyncedAt', '2026-12-11T11:45:00Z'));
});

it('marks creators that are not up to date without exposing the error', function () {
    $upToDate = CreatorFactory::new()->createOne();
    $failing = CreatorFactory::new()->createOne();
    $neverSynced = CreatorFactory::new()->createOne();
    SyncState::create(['creator_id' => $upToDate->id, 'last_success_at' => now()]);
    SyncState::create(['creator_id' => $failing->id, 'last_success_at' => now(), 'last_error' => 'secret detail']);

    $this->get('/')
        ->assertDontSee('secret detail')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sync.connectedCreators', 3)
            ->where('sync.pendingCreatorIds', [$failing->id, $neverSynced->id]));
});

it('shows what the last sync used, across all of its runs', function () {
    foreach ([['old', 9, 9, '10:00'], ['new', 2, 2, '11:00'], ['new', 1, 0, '11:01']] as [$sync, $requests, $credits, $time]) {
        SyncRun::create([
            'sync_id' => $sync === 'new' ? '01939c5e-0000-7000-8000-000000000002' : '01939c5e-0000-7000-8000-000000000001',
            'kind' => SyncKind::Earnings,
            'status' => SyncRunStatus::Succeeded,
            'api_requests' => $requests,
            'credits_used' => $credits,
            'started_at' => "2026-12-11 {$time}:00",
            'finished_at' => "2026-12-11 {$time}:30",
        ]);
    }

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sync.lastSync', ['at' => '2026-12-11T11:01:30Z', 'usage' => ['requests' => 3, 'credits' => 2]]));
});

it('runs against a dedicated PostgreSQL test database', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('testing');
});

it('tells the page how many sales in other currencies were left out', function () {
    $this->travelTo('2026-12-11 17:00:00');
    EarningFactory::new()->occurredAt('2026-12-11 15:00:00')->createOne(['currency' => 'EUR']);
    EarningFactory::new()->occurredAt('2026-12-11 15:00:00')->createOne();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('report.otherCurrencySales', 1)
        ->where('report.totals.salesCount', 1));
});

it('marks a creator whose chargeback check failed as not up to date', function () {
    $creator = CreatorFactory::new()->createOne();
    SyncState::create(['creator_id' => $creator->id, 'last_success_at' => now(), 'chargebacks_last_error' => 'secret detail']);

    $this->get('/')
        ->assertDontSee('secret detail')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sync.pendingCreatorIds', [$creator->id]));
});

it('says when the latest refresh of the model list failed', function (SyncRunStatus $latest, bool $failed) {
    foreach ([SyncRunStatus::Succeeded, $latest] as $minutesAgo => $status) {
        SyncRun::create(['kind' => SyncKind::Creators, 'status' => $status, 'started_at' => now()->subMinutes(10 - $minutesAgo)]);
    }

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('sync.modelListFailed', $failed));
})->with([
    [SyncRunStatus::Failed, true],
    [SyncRunStatus::Succeeded, false],
]);

it('indexes sales by creator and time for matching chargebacks', function () {
    expect(Schema::hasIndex('earnings', ['creator_id', 'occurred_at']))->toBeTrue();
});
