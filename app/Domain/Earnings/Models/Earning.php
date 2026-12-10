<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Models;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Earning extends Model
{
    protected $fillable = [
        'creator_id',
        'external_id',
        'type',
        'raw_type',
        'gross_cents',
        'net_cents',
        'fee_cents',
        'currency',
        'status',
        'occurred_at',
        'charged_back_at',
        'shift',
        'shift_date',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }

    protected function casts(): array
    {
        return [
            'type' => EarningType::class,
            'shift' => Shift::class,
            'shift_date' => 'immutable_date',
            'occurred_at' => 'immutable_datetime',
            'charged_back_at' => 'immutable_datetime',
        ];
    }
}
