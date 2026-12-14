<?php

declare(strict_types=1);

namespace App\Domain\Sync\Jobs;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Sync\Actions\DispatchCreatorSyncs;
use App\Domain\Sync\Actions\SyncCreators;
use App\Domain\Sync\Enums\SyncKind;

final class SyncCreatorsJob extends FansApiJob
{
    public function uniqueId(): string
    {
        return 'all';
    }

    protected function kind(): SyncKind
    {
        return SyncKind::Creators;
    }

    public function handle(SyncCreators $syncCreators, DispatchCreatorSyncs $dispatchCreatorSyncs): void
    {
        $this->callApi(function () use ($syncCreators, $dispatchCreatorSyncs): void {
            $syncCreators->handle();

            $dispatchCreatorSyncs->handle(...Creator::connected()->whereDoesntHave('syncState')->get());
        });
    }
}
