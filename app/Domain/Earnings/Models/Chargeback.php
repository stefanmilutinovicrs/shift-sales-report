<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Models;

use App\Domain\Earnings\Enums\EarningType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Chargeback extends Model
{
    protected $fillable = [
        'creator_id',
        'external_id',
        'sale_external_id',
        'type',
        'raw_type',
        'gross_cents',
        'net_cents',
        'fee_cents',
        'currency',
        'status',
        'sale_occurred_at',
        'charged_back_at',
    ];

    protected $casts = [
        'type' => EarningType::class,
        'sale_occurred_at' => 'immutable_datetime',
        'charged_back_at' => 'immutable_datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }
}
