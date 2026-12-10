<?php

declare(strict_types=1);

use App\Domain\Earnings\Models\Earning;
use App\Domain\Sync\Actions\SyncCreatorEarnings;
use App\Domain\Sync\Jobs\SyncCreatorEarningsJob;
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
