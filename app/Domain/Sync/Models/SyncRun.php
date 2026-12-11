<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Sync\Enums\SyncKind;
use App\Domain\Sync\Enums\SyncRunStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class SyncRun extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'sync_id',
        'creator_id',
        'kind',
        'status',
        'api_requests',
        'credits_used',
        'records_saved',
        'error',
        'error_details',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'kind' => SyncKind::class,
        'status' => SyncRunStatus::class,
        'error_details' => 'array',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
    ];

    public function prunable(): Builder
    {
        return self::query()->where('started_at', '<', now()->subDays(30));
    }
}
