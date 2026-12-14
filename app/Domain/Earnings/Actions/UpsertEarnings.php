<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Actions;

use App\Domain\Earnings\Data\EarningData;
use App\Domain\Earnings\Models\Creator;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Earnings\Services\ShiftResolver;

final readonly class UpsertEarnings
{
    private const array IDENTITY = ['creator_id', 'external_id'];

    public function __construct(private ShiftResolver $shiftResolver) {}

    public function handle(Creator $creator, array $earnings): int
    {
        $rows = collect($earnings)
            ->map(fn (EarningData $earning): array => $this->row($creator, $earning))
            ->keyBy('external_id')
            ->values()
            ->all();

        if ($rows === []) {
            return 0;
        }

        Earning::upsert($rows, self::IDENTITY);

        return count($rows);
    }

    private function row(Creator $creator, EarningData $earning): array
    {
        $assignment = $this->shiftResolver->resolve($earning->occurredAt);

        return [
            'creator_id' => $creator->id,
            'external_id' => $earning->externalId,
            'type' => $earning->type->value,
            'raw_type' => $earning->rawType,
            'gross_cents' => $earning->grossCents,
            'net_cents' => $earning->netCents,
            'fee_cents' => $earning->feeCents,
            'currency' => $earning->currency,
            'status' => $earning->status,
            'refund_reason' => $earning->refundReason,
            'occurred_at' => $earning->occurredAt->toDateTimeString(),
            'shift' => $assignment->shift->value,
            'shift_date' => $assignment->date,
        ];
    }
}
