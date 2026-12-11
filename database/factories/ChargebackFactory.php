<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Models\Chargeback;
use App\Domain\Earnings\Models\Earning;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChargebackFactory extends Factory
{
    protected $model = Chargeback::class;

    public function definition(): array
    {
        return [
            'creator_id' => CreatorFactory::new(),
            'external_id' => fake()->unique()->uuid(),
            'sale_external_id' => fake()->unique()->uuid(),
            'type' => EarningType::PpvMessage,
            'raw_type' => 'message',
            'gross_cents' => 2000,
            'net_cents' => 1600,
            'fee_cents' => 400,
            'currency' => 'USD',
            'status' => 'undo',
            'sale_occurred_at' => CarbonImmutable::now('UTC')->subDay(),
            'charged_back_at' => CarbonImmutable::now('UTC'),
        ];
    }

    public function forSale(Earning $sale): static
    {
        return $this->state([
            ...$sale->only(['creator_id', 'type', 'raw_type', 'gross_cents', 'net_cents', 'fee_cents', 'currency']),
            'sale_occurred_at' => $sale->occurred_at,
        ]);
    }
}
