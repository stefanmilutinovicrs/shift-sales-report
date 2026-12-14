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
use Illuminate\Http\Client\Request;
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

it('syncs only the given account after refreshing the list of models', function () {
    Queue::fake();
    Http::fake(['*/accounts' => Http::response([FansApiFake::account('acct_a'), FansApiFake::account('acct_b', 'Bella')])]);

    $this->artisan('sales:sync', ['--account' => 'acct_b'])
        ->expectsOutput('Queued the sales and chargeback sync of Bella.')
        ->assertSuccessful();

    $bella = Creator::where('external_id', 'acct_b')->sole();

    expect(Creator::count())->toBe(2);
    Http::assertSentCount(1);
    Queue::assertPushedTimes(SyncCreatorEarningsJob::class, 1);
    Queue::assertPushed(fn (SyncCreatorEarningsJob $job): bool => $job->creator->is($bella));
    Queue::assertPushedTimes(SyncCreatorChargebacksJob::class, 1);
    Queue::assertPushed(fn (SyncCreatorChargebacksJob $job): bool => $job->creator->is($bella));
    Queue::assertNotPushed(SyncCreatorsJob::class);
});

it('reads no sales for an account the key does not have', function () {
    Http::fake([
        '*/accounts' => Http::response([FansApiFake::account('acct_a')]),
        '*/transactions*' => Http::response(FansApiFake::transactions([])),
        '*/chargebacks*' => Http::response(FansApiFake::chargebacks([])),
    ]);

    $this->artisan('sales:sync', ['--account' => 'acct_missing'])
        ->expectsOutput('No connected Fans API account has the id acct_missing, nothing was synced.')
        ->expectsOutput('Run sales:accounts to see the connected accounts.')
        ->assertFailed();

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/transactions'));
});

it('syncs no account when the list of models cannot be refreshed', function () {
    Queue::fake();
    Http::fake(['*/accounts' => Http::response(['error' => 'Unauthorized'], 401)]);

    $this->artisan('sales:sync', ['--account' => 'acct_a'])->assertFailed();

    Queue::assertNothingPushed();
});

it('lists the connected accounts by name after refreshing them', function () {
    Http::fake(['*/accounts' => Http::response([
        FansApiFake::account('acct_b', 'Zoe'),
        FansApiFake::account('acct_a', 'Anna'),
        FansApiFake::account('acct_c', 'Carla', connected: false),
    ])]);

    $this->artisan('sales:accounts')
        ->expectsTable(['Name', 'Account id'], [['Anna', 'acct_a'], ['Zoe', 'acct_b']])
        ->assertSuccessful();

    Http::assertSentCount(1);
});

it('lists the saved accounts without a request while the API is disabled', function () {
    config(['fansapi.enabled' => false]);
    Http::fake();
    CreatorFactory::new()->createOne(['name' => 'Anna', 'external_id' => 'acct_a']);

    $this->artisan('sales:accounts')
        ->expectsOutput('Fans API is disabled, so this is the list saved earlier and it may be out of date.')
        ->expectsTable(['Name', 'Account id'], [['Anna', 'acct_a']])
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('lists the saved accounts without a request once the daily limit is spent', function () {
    config(['fansapi.daily_request_limit' => 1]);
    Http::fake();
    app(DailyRequestBudget::class)->spend();

    $this->artisan('sales:accounts')
        ->expectsOutput('No connected accounts.')
        ->assertSuccessful();

    Http::assertNothingSent();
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
