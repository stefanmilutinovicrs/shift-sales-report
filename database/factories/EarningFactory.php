<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Earnings\Services\ShiftResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

class EarningFactory extends Factory
{
    protected $model = Earning::class;

    public function definition(): array
    {
        $grossCents = fake()->numberBetween(5, 200) * 100;
        $feeCents = intdiv($grossCents, 5);

        return [
            'creator_id' => CreatorFactory::new(),
            'external_id' => fake()->unique()->uuid(),
            'type' => EarningType::PpvMessage,
            'raw_type' => 'message',
            'gross_cents' => $grossCents,
            'net_cents' => $grossCents - $feeCents,
            'fee_cents' => $feeCents,
            'currency' => 'USD',
            'status' => 'done',
            ...$this->timing(CarbonImmutable::now('UTC')),
        ];
    }

    public function occurredAt(string $utcTime): static
    {
        return $this->state($this->timing(CarbonImmutable::parse($utcTime, 'UTC')));
    }

    private function timing(CarbonImmutable $occurredAt): array
    {
        $assignment = (new ShiftResolver)->resolve($occurredAt);

        return [
            'occurred_at' => $occurredAt,
            'shift' => $assignment->shift,
            'shift_date' => $assignment->date,
        ];
    }
}
