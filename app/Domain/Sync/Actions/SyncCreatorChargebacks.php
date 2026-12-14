<?php

declare(strict_types=1);

namespace App\Domain\Sync\Actions;

use App\Domain\Earnings\Actions\UpsertChargebacks;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Models\SyncRun;
use App\Domain\Sync\Models\SyncState;
use App\Domain\Sync\SyncRunTracker;
use App\Domain\Sync\SyncWindow;
use App\Integrations\FansApi\FansApiClient;
use Carbon\CarbonImmutable;
use Throwable;

final readonly class SyncCreatorChargebacks
{
    public function __construct(
        private FansApiClient $api,
        private UpsertChargebacks $upsertChargebacks,
        private SyncWindow $window,
        private SyncRunTracker $tracker,
    ) {}

    public function handle(Creator $creator): void
    {
        try {
            $this->sync($creator);
        } catch (Throwable $exception) {
            SyncState::updateOrCreate(['creator_id' => $creator->id], ['chargebacks_last_error' => $exception->getMessage()]);

            throw $exception;
        }
    }

    private function sync(Creator $creator): void
    {
        $this->tracker->track(SyncKind::Chargebacks, $creator, function (SyncRun $run) use ($creator): void {
            $since = $this->window->historyStart();
            $until = CarbonImmutable::now();

            for ($page = 0; $page < config()->integer('fansapi.max_pages_per_run'); $page++) {
                $chargebacks = $this->api->chargebacks(
                    $creator->external_id,
                    $since,
                    $until,
                    $page * FansApiClient::CHARGEBACKS_PAGE_SIZE,
                );

                $run->records_saved += $this->upsertChargebacks->handle($creator, $chargebacks);

                if (count($chargebacks) < FansApiClient::CHARGEBACKS_PAGE_SIZE) {
                    break;
                }
            }

            SyncState::updateOrCreate(['creator_id' => $creator->id], ['chargebacks_synced_at' => now(), 'chargebacks_last_error' => null]);
        });
    }
}
