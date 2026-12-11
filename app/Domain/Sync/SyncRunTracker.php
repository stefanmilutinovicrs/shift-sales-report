<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use App\Domain\Sync\Models\SyncRun;
use App\Integrations\FansApi\Exceptions\FansApiException;
use App\Integrations\FansApi\FansApiClient;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class SyncRunTracker
{
    public function __construct(
        private FansApiClient $api,
        private CurrentSync $currentSync,
    ) {}

    public function track(SyncKind $kind, ?Creator $creator, Closure $sync): void
    {
        $run = SyncRun::create([
            'sync_id' => $this->currentSync->id(),
            'creator_id' => $creator?->id,
            'kind' => $kind,
            'status' => SyncRunStatus::Running,
            'api_requests' => 0,
            'credits_used' => 0,
            'records_saved' => 0,
            'started_at' => now(),
        ]);

        $requestsBefore = $this->api->requestsSent();
        $creditsBefore = $this->api->creditsUsed();
        $failure = null;

        try {
            $sync($run);
        } catch (Throwable $exception) {
            $failure = $exception;

            throw $exception;
        } finally {
            $run->fill([
                'status' => $failure === null ? SyncRunStatus::Succeeded : SyncRunStatus::Failed,
                'api_requests' => $this->api->requestsSent() - $requestsBefore,
                'credits_used' => $this->api->creditsUsed() - $creditsBefore,
                'error' => $failure?->getMessage(),
                'error_details' => $this->detailsOf($failure),
                'finished_at' => now(),
            ])->save();

            $this->log($run);
        }
    }

    private function detailsOf(?Throwable $failure): ?array
    {
        return $failure instanceof FansApiException && $failure->details() !== [] ? $failure->details() : null;
    }

    private function log(SyncRun $run): void
    {
        Log::log(
            $run->status === SyncRunStatus::Failed ? 'error' : 'info',
            'sync.finished',
            $run->only(['creator_id', 'kind', 'status', 'api_requests', 'credits_used', 'error', 'error_details']),
        );
    }
}
