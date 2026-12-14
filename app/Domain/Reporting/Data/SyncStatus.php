<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

final readonly class SyncStatus
{
    public function __construct(
        public ?string $lastSyncedAt,
        public int $connectedCreators,
        public array $pendingCreatorIds,
        public ?LastSync $lastSync,
        public bool $modelListFailed,
    ) {}
}
