<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Domain\Earnings\Models\Creator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncState extends Model
{
    protected $fillable = [
        'creator_id',
        'synced_through',
        'pending_synced_through',
        'pending_page_marker',
        'chargebacks_synced_at',
        'last_success_at',
        'last_error',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }

    protected function casts(): array
    {
        return [
            'synced_through' => 'immutable_datetime',
            'pending_synced_through' => 'immutable_datetime',
            'chargebacks_synced_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
        ];
    }
}
