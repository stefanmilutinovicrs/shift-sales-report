<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Models;

use App\Domain\Sync\Models\SyncState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Creator extends Model
{
    protected $fillable = [
        'external_id',
        'name',
    ];

    public function earnings(): HasMany
    {
        return $this->hasMany(Earning::class);
    }

    public function syncState(): HasOne
    {
        return $this->hasOne(SyncState::class);
    }
}
