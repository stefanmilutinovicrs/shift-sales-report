<?php

declare(strict_types=1);

namespace App\Domain\Sync\Jobs;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\RecordJobFailure;
use App\Domain\Sync\Enums\SyncKind;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use App\Integrations\FansApi\Exceptions\RequestLimitReached;
use App\Integrations\FansApi\Exceptions\TemporaryFailure;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

abstract class FansApiJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const string RATE_LIMITER = 'fansapi';

    private const array BACKOFF_SECONDS = [30, 120, 300];

    private const int MAX_JITTER_SECONDS = 15;

    private const int RETRY_WINDOW_MINUTES = 30;

    public int $maxExceptions = 4;

    public int $timeout = 300;

    public int $uniqueFor = self::RETRY_WINDOW_MINUTES * 60;

    abstract public function uniqueId(): string;

    abstract protected function kind(): SyncKind;

    protected function syncedCreator(): ?Creator
    {
        return null;
    }

    public function failed(?Throwable $exception): void
    {
        app(RecordJobFailure::class)->handle($this->kind(), $this->syncedCreator(), $exception);
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->uniqueId()))->dontRelease()->expireAfter($this->timeout + 60),
            new RateLimited(self::RATE_LIMITER),
        ];
    }

    public function backoff(): array
    {
        return array_map(
            fn (int $seconds): int => $seconds + random_int(0, self::MAX_JITTER_SECONDS),
            self::BACKOFF_SECONDS,
        );
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(self::RETRY_WINDOW_MINUTES);
    }

    protected function callApi(Closure $sync): void
    {
        try {
            $sync();
        } catch (PermanentFailure|RequestLimitReached $failure) {
            $this->fail($failure);
        } catch (TemporaryFailure $failure) {
            $this->retryLater($failure);
        }
    }

    private function retryLater(TemporaryFailure $failure): void
    {
        $backoff = self::BACKOFF_SECONDS[$this->attempts() - 1] ?? null;

        if ($failure->retryAfterSeconds === null || $backoff === null) {
            throw $failure;
        }

        $this->release(max($failure->retryAfterSeconds, $backoff));
    }
}
