<?php

declare(strict_types=1);

namespace App\Domain\Earnings\Actions;

use App\Domain\Earnings\Data\ChargebackData;
use App\Domain\Earnings\Models\Chargeback;
use App\Domain\Earnings\Models\Creator;

final readonly class UpsertChargebacks
{
    private const array IDENTITY = ['creator_id', 'sale_external_id'];

    public function handle(Creator $creator, array $chargebacks): int
    {
        $rows = collect($chargebacks)
            ->map(fn (ChargebackData $chargeback): array => $this->row($creator, $chargeback))
            ->keyBy('sale_external_id')
            ->values()
            ->all();

        if ($rows === []) {
            return 0;
        }

        Chargeback::upsert($rows, self::IDENTITY);

        return count($rows);
    }

    private function row(Creator $creator, ChargebackData $chargeback): array
    {
        return [
            'creator_id' => $creator->id,
            'external_id' => $chargeback->externalId,
            'sale_external_id' => $chargeback->saleExternalId,
            'type' => $chargeback->type->value,
            'raw_type' => $chargeback->rawType,
            'gross_cents' => $chargeback->grossCents,
            'net_cents' => $chargeback->netCents,
            'fee_cents' => $chargeback->feeCents,
            'currency' => $chargeback->currency,
            'status' => $chargeback->status,
            'sale_occurred_at' => $chargeback->saleOccurredAt->toDateTimeString(),
            'charged_back_at' => $chargeback->chargedBackAt->toDateTimeString(),
        ];
    }
}
