<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Models;

use App\Domain\Sync\Models\SyncState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Creator extends Model
{
    protected $fillable = [
        'external_id',
        'name',
        'is_connected',
    ];

    protected $casts = [
        'is_connected' => 'boolean',
    ];

    public function earnings(): HasMany
    {
        return $this->hasMany(Earning::class);
    }

    public function syncState(): HasOne
    {
        return $this->hasOne(SyncState::class);
    }

    public function scopeConnected(Builder $query): void
    {
        $query->where('is_connected', true);
    }
}
