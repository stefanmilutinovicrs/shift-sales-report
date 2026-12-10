<?php

declare(strict_types=1);

namespace App\Domain\Sync\Jobs;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\SyncCreatorEarnings;

final class SyncCreatorEarningsJob extends FansApiJob
{
    public function __construct(public readonly Creator $creator) {}

    public function uniqueId(): string
    {
        return (string) $this->creator->id;
    }

    public function handle(SyncCreatorEarnings $sync): void
    {
        $this->callApi(fn () => $sync->handle($this->creator));
    }
}
