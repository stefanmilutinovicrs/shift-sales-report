<?php

declare(strict_types=1);

namespace App\Domain\Sync\Jobs;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\SyncCreatorChargebacks;
use App\Domain\Sync\Enums\SyncKind;

final class SyncCreatorChargebacksJob extends FansApiJob
{
    public function __construct(public readonly Creator $creator) {}

    public function uniqueId(): string
    {
        return (string) $this->creator->id;
    }

    protected function kind(): SyncKind
    {
        return SyncKind::Chargebacks;
    }

    protected function syncedCreator(): Creator
    {
        return $this->creator;
    }

    public function handle(SyncCreatorChargebacks $sync): void
    {
        $this->callApi(fn () => $sync->handle($this->creator));
    }
}
