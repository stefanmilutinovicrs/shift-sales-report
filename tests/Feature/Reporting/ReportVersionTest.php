<?php

declare(strict_types=1);

use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use Database\Factories\CreatorFactory;
use Database\Factories\EarningFactory;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo('2026-12-11 17:00:00');
    $this->creator = CreatorFactory::new()->createOne();
    $this->state = SyncState::create(['creator_id' => $this->creator->id, 'last_success_at' => now()]);
    $this->version = fn (): string => $this->getJson('/report/version')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('version');
});

it('answers with a short version that stays the same while nothing changes', function () {
    $first = ($this->version)();

    $this->travel(10)->minutes();
    EarningFactory::new()->createOne(['creator_id' => $this->creator->id]);

    expect($first)->toMatch('/^[0-9a-f]{16}$/')
        ->and(($this->version)())->toBe($first);
});

it('changes once a sync saves its work', function () {
    $before = ($this->version)();

    $this->travel(15)->minutes();
    $this->state->update(['last_success_at' => now()]);

    expect(($this->version)())->not->toBe($before);
});

it('changes when a sync fails or a chargeback check finishes', function (array $change) {
    $before = ($this->version)();

    $this->travel(1)->minutes();
    $this->state->update($change);

    expect(($this->version)())->not->toBe($before);
})->with([
    'sales error' => [['last_error' => 'Down']],
    'chargebacks error' => [['chargebacks_last_error' => 'Down']],
    'chargebacks checked' => [['chargebacks_synced_at' => '2026-12-11 17:01:00']],
]);

it('changes when the list of models changes', function () {
    $before = ($this->version)();

    $this->travel(1)->minutes();
    $this->creator->update(['is_connected' => false]);

    expect(($this->version)())->not->toBe($before);
});

it('changes when a new sync starts', function () {
    $before = ($this->version)();

    SyncRun::create(['kind' => SyncKind::Creators, 'status' => SyncRunStatus::Running, 'started_at' => now()]);

    expect(($this->version)())->not->toBe($before);
});

it('changes when a new shift day starts at 5am in New York', function () {
    $this->travelTo('2026-12-12 09:59:59');
    $before = ($this->version)();

    $this->travelTo('2026-12-12 10:00:00');

    expect(($this->version)())->not->toBe($before);
});

it('sends the same version with the page', function () {
    $this->withoutVite()->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('version', ($this->version)()));
});
