<?php

declare(strict_types=1);

namespace App\Domain\Sync\Actions;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Jobs\SyncCreatorChargebacksJob;
use App\Domain\Sync\Jobs\SyncCreatorEarningsJob;

final readonly class DispatchCreatorSyncs
{
    public function handle(Creator ...$creators): void
    {
        foreach ($creators as $creator) {
            SyncCreatorEarningsJob::dispatch($creator);

            if ($this->chargebacksAreDue($creator)) {
                SyncCreatorChargebacksJob::dispatch($creator);
            }
        }
    }

    private function chargebacksAreDue(Creator $creator): bool
    {
        $dueSince = now()->subHours(config()->integer('fansapi.chargebacks_refresh_hours'));

        return $creator->syncState()->where('chargebacks_synced_at', '>', $dueSince)->doesntExist();
    }
}
