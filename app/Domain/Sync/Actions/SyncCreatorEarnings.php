<?php

declare(strict_types=1);

namespace App\Domain\Sync\Actions;

use App\Domain\Earnings\Actions\UpsertEarnings;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use App\Domain\Sync\SyncRunTracker;
use App\Domain\Sync\SyncWindow;
use App\Integrations\FansApi\Data\EarningPage;
use App\Integrations\FansApi\Exceptions\PermanentFailure;
use App\Integrations\FansApi\FansApiClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class SyncCreatorEarnings
{
    public function __construct(
        private FansApiClient $api,
        private UpsertEarnings $upsertEarnings,
        private SyncWindow $window,
        private SyncRunTracker $tracker,
    ) {}

    public function handle(Creator $creator): void
    {
        $state = SyncState::firstOrCreate(['creator_id' => $creator->id])->refresh();

        try {
            $this->tracker->track(
                SyncKind::Earnings,
                $creator,
                fn (SyncRun $run) => $this->sync($creator, $state, $run),
            );
        } catch (Throwable $exception) {
            $this->recordFailure($state, $exception);

            throw $exception;
        }
    }

    private function sync(Creator $creator, SyncState $state, SyncRun $run): void
    {
        $since = $this->window->earningsStart($state->synced_through);

        if ($state->pending_synced_through === null) {
            $state->update(['pending_synced_through' => now()]);
        }

        for ($pages = 0; $pages < config()->integer('fansapi.max_pages_per_run'); $pages++) {
            $page = $this->fetchPageOrStartOver($creator, $state, $since);

            if ($page === null) {
                continue;
            }

            $isLastPage = $page->nextMarker === null || $page->reachesBefore($since);

            $run->records_saved += $this->savePage($creator, $state, $page, $isLastPage);

            if ($isLastPage) {
                return;
            }
        }
    }

    private function fetchPageOrStartOver(Creator $creator, SyncState $state, CarbonImmutable $since): ?EarningPage
    {
        try {
            return $this->fetchPage($creator, $state, $since);
        } catch (PermanentFailure $failure) {
            if ($state->pending_page_marker === null || ! $failure->rejectedRequest()) {
                throw $failure;
            }

            Log::warning('fansapi.marker_rejected', [
                'creator_id' => $creator->id,
                'status' => $failure->status,
                'error' => $failure->getMessage(),
            ]);

            $state->update(['pending_page_marker' => null, 'pending_synced_through' => now()]);

            return null;
        }
    }

    private function fetchPage(Creator $creator, SyncState $state, CarbonImmutable $since): EarningPage
    {
        $page = $this->api->earnings($creator->external_id, $since->subDay(), $state->pending_page_marker);

        if ($page->nextMarker !== null && $page->nextMarker === $state->pending_page_marker) {
            throw PermanentFailure::unexpectedResponse('the same page marker was returned twice');
        }

        return $page;
    }

    private function savePage(Creator $creator, SyncState $state, EarningPage $page, bool $isLastPage): int
    {
        return DB::transaction(function () use ($creator, $state, $page, $isLastPage): int {
            $saved = $this->upsertEarnings->handle($creator, $page->earnings);

            $state->update($isLastPage ? [
                'synced_through' => $state->pending_synced_through,
                'pending_synced_through' => null,
                'pending_page_marker' => null,
                'last_success_at' => now(),
                'last_error' => null,
            ] : [
                'pending_page_marker' => $page->nextMarker,
            ]);

            return $saved;
        });
    }

    private function recordFailure(SyncState $state, Throwable $exception): void
    {
        $state->refresh()->update(['last_error' => $exception->getMessage()]);
    }
}
