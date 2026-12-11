<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Creator;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Sync\Jobs\SyncCreatorChargebacksJob;
use App\Domain\Sync\Jobs\SyncCreatorEarningsJob;
use App\Domain\Sync\Jobs\SyncCreatorsJob;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use App\Integrations\FansApi\DailyRequestBudget;
use Database\Factories\CreatorFactory;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FansApiFake;

it('runs every fifteen minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->firstOrFail(fn (Event $event): bool => str_contains((string) $event->command, 'sales:sync'));

    expect($event->expression)->toBe('*/15 * * * *');
});

it('queues nothing while the API is disabled', function () {
    config(['fansapi.enabled' => false]);
    Queue::fake();
    CreatorFactory::new()->createOne();

    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('queues one sync per connected creator', function () {
    Queue::fake();
    $connected = CreatorFactory::new()->createOne();
    CreatorFactory::new()->createOne(['is_connected' => false]);

    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertPushedTimes(SyncCreatorEarningsJob::class, 1);
    Queue::assertPushed(fn (SyncCreatorEarningsJob $job): bool => $job->creator->is($connected));
    Queue::assertNotPushed(SyncCreatorsJob::class);
});

it('queues nothing once the daily request limit is spent', function () {
    config(['fansapi.daily_request_limit' => 1]);
    Queue::fake();
    CreatorFactory::new()->createOne();
    app(DailyRequestBudget::class)->spend();

    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('checks chargebacks once a day', function (string $lastChecked, int $expectedJobs) {
    Queue::fake();
    SyncState::create([
        'creator_id' => CreatorFactory::new()->createOne()->id,
        'chargebacks_synced_at' => now()->modify($lastChecked),
    ]);

    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertPushedTimes(SyncCreatorChargebacksJob::class, $expectedJobs);
})->with([['-1 hour', 0], ['-25 hours', 1]]);

it('refreshes the creator list when it is missing', function () {
    Queue::fake();

    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertPushedTimes(SyncCreatorsJob::class, 1);
});

it('refreshes the creator list when it is old', function () {
    Queue::fake();
    CreatorFactory::new()->createOne();

    $this->travel(7)->hours();
    $this->artisan('sales:sync')->assertSuccessful();

    Queue::assertPushedTimes(SyncCreatorsJob::class, 1);
});

it('syncs a new creator right after discovering them', function () {
    Http::fake([
        '*/accounts' => Http::response([FansApiFake::account('acct_a')]),
        '*/transactions*' => Http::response(FansApiFake::transactions([FansApiFake::transaction('tx', now()->toIso8601String())])),
        '*/chargebacks*' => Http::response(FansApiFake::chargebacks([])),
    ]);

    $this->artisan('sales:sync')->assertSuccessful();

    expect(Earning::count())->toBe(1);
    Http::assertSentCount(3);
});

it('groups all runs of one sync, including the queued ones', function () {
    CreatorFactory::new()->count(2)->create();
    Http::fake([
        '*/transactions*' => Http::response(FansApiFake::transactions([])),
        '*/chargebacks*' => Http::response(FansApiFake::chargebacks([])),
    ]);

    $this->artisan('sales:sync')->assertSuccessful();

    $syncIds = SyncRun::pluck('sync_id');

    expect($syncIds)->toHaveCount(4)
        ->and($syncIds->unique())->toHaveCount(1)
        ->and($syncIds->first())->not->toBeNull();
});

it('imports nothing without confirmation', function () {
    Http::fake();

    $this->artisan('sales:import')
        ->expectsConfirmation('This uses paid credits. Send up to 50 requests to the live API?', 'no')
        ->assertFailed();

    Http::assertNothingSent();
});

it('imports within its request limit even while background syncing is off', function () {
    config(['fansapi.enabled' => false]);
    Storage::fake('local');
    Http::fake([
        '*/accounts' => Http::response([FansApiFake::account('acct_a'), FansApiFake::account('acct_b')]),
        '*/transactions*' => Http::response(FansApiFake::transactions([FansApiFake::transaction('tx', now()->toIso8601String())])),
        '*/chargebacks*' => Http::response(FansApiFake::chargebacks([])),
    ]);

    $this->artisan('sales:import', ['--max-requests' => 3])
        ->expectsConfirmation('This uses paid credits. Send up to 3 requests to the live API?', 'yes')
        ->expectsOutputToContain('Stopped: The limit of 3 API requests was reached.')
        ->assertFailed();

    Http::assertSentCount(3);
    expect(Creator::count())->toBe(2)
        ->and(SyncRun::count())->toBe(4)
        ->and(Storage::disk('local')->allFiles('fansapi'))->toHaveCount(3);
});
