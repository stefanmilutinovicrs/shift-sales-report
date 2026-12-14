<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Models;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Earning extends Model
{
    public const string REVERSED_STATUS = 'undo';

    public const string REPORT_CURRENCY = 'USD';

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
        'refund_reason',
        'occurred_at',
        'shift',
        'shift_date',
    ];

    protected $casts = [
        'type' => EarningType::class,
        'shift' => Shift::class,
        'shift_date' => 'immutable_date',
        'occurred_at' => 'immutable_datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Creator::class);
    }
}
