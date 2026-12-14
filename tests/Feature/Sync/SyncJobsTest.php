<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Earning;
use App\Domain\Sync\Actions\SyncCreatorEarnings;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Jobs\SyncCreatorChargebacksJob;
use App\Domain\Sync\Jobs\SyncCreatorEarningsJob;
use App\Domain\Sync\Jobs\SyncCreatorsJob;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use Database\Factories\CreatorFactory;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FansApiFake;

beforeEach(function () {
    $this->job = (new SyncCreatorEarningsJob(CreatorFactory::new()->createOne()))->withFakeQueueInteractions();
    $this->run = fn () => $this->job->handle(app(SyncCreatorEarnings::class));
});

it('saves sales', function () {
    Http::fake(['*' => Http::response(FansApiFake::transactions([FansApiFake::transaction('tx', now()->toIso8601String())]))]);

    ($this->run)();

    $this->job->assertNotFailed();
    expect(Earning::count())->toBe(1);
});

it('lets the queue retry an outage', function () {
    Http::fake(['*' => Http::response([], 503)]);

    expect($this->run)->toThrow(TemporaryFailure::class);
    $this->job->assertNotFailed();
});

it('waits as long as the rate limit asks', function () {
    Http::fake(['*' => Http::response([], 429, ['Retry-After' => '600'])]);

    ($this->run)();

    $this->job->assertReleased(delay: 600);
});

it('gives up at once when retrying cannot help', function () {
    Http::fake(['*' => Http::response(['error' => 'Insufficient credits'], 402)]);

    ($this->run)();

    $this->job->assertFailed();
    Http::assertSentCount(1);
});

it('gives up without calling the API once the daily limit is spent', function () {
    config(['fansapi.daily_request_limit' => 0]);
    Http::fake();

    ($this->run)();

    $this->job->assertFailed();
    Http::assertNothingSent();
});

it('backs off longer after each attempt', function () {
    [$first, $second, $third] = $this->job->backoff();

    expect($this->job->maxExceptions)->toBe(4)
        ->and($first)->toBeBetween(30, 45)
        ->and($second)->toBeBetween(120, 135)
        ->and($third)->toBeBetween(300, 315);
});

it('never syncs one creator twice at the same time', function () {
    Queue::fake();
    $creator = CreatorFactory::new()->createOne();

    SyncCreatorEarningsJob::dispatch($creator);
    SyncCreatorEarningsJob::dispatch($creator);

    Queue::assertPushedTimes(SyncCreatorEarningsJob::class, 1);
    expect($this->job->middleware()[0])->toBeInstanceOf(WithoutOverlapping::class);
});

it('holds jobs above the rate limit without calling the API', function () {
    config(['fansapi.jobs_per_minute' => 1]);
    Http::fake(['*' => Http::response(FansApiFake::transactions([]))]);

    SyncCreatorEarningsJob::dispatch(CreatorFactory::new()->createOne());
    SyncCreatorEarningsJob::dispatch(CreatorFactory::new()->createOne());

    Http::assertSentCount(1);
});

it('does not count waiting for the rate limit as a failed attempt', function () {
    expect($this->job)->not->toHaveProperty('tries')
        ->and($this->job->retryUntil()->diffInMinutes(now(), absolute: true))->toBeGreaterThan(29);
});

function runningSync(SyncKind $kind, ?int $creatorId): SyncRun
{
    return SyncRun::create([
        'creator_id' => $creatorId,
        'kind' => $kind,
        'status' => SyncRunStatus::Running,
        'started_at' => now()->subMinutes(6),
    ]);
}

it('closes the run and keeps the error when the worker gives up on a job', function (string $job, SyncKind $kind, string $column) {
    $creator = CreatorFactory::new()->createOne();
    $run = runningSync($kind, $creator->id);
    $otherCreatorRun = runningSync($kind, CreatorFactory::new()->createOne()->id);

    (new $job($creator))->failed(new RuntimeException('Job has timed out.'));

    expect($run->fresh())
        ->status->toBe(SyncRunStatus::Failed)
        ->error->toBe('Job has timed out.')
        ->finished_at->not->toBeNull()
        ->and($otherCreatorRun->fresh()->status)->toBe(SyncRunStatus::Running)
        ->and(SyncState::sole()->getAttribute($column))->toBe('Job has timed out.');
})->with([
    'sales' => [SyncCreatorEarningsJob::class, SyncKind::Earnings, 'last_error'],
    'chargebacks' => [SyncCreatorChargebacksJob::class, SyncKind::Chargebacks, 'chargebacks_last_error'],
]);

it('closes the run of the model list when the worker gives up on it', function () {
    $run = runningSync(SyncKind::Creators, null);

    (new SyncCreatorsJob)->failed(new RuntimeException('Job has timed out.'));

    expect($run->fresh()->status)->toBe(SyncRunStatus::Failed)
        ->and(SyncState::count())->toBe(0);
});

it('fits every page of a run into the job timeout', function () {
    $worstCasePerPage = config()->integer('fansapi.timeout_seconds') + 10;

    expect(config()->integer('fansapi.max_pages_per_run') * $worstCasePerPage)->toBeLessThan($this->job->timeout);
});
