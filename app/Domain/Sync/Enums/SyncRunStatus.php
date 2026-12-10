<?php

declare(strict_types=1);

namespace App\Domain\Sync\Enums;

enum SyncRunStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
