<?php

declare(strict_types=1);

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Models\Earning;
use Database\Factories\CreatorFactory;
use Database\Factories\EarningFactory;
use Illuminate\Database\UniqueConstraintViolationException;

it('reads typed values back from the database', function () {
    $id = EarningFactory::new()->occurredAt('2026-12-10 07:00:00')->createOne()->id;

    $earning = Earning::findOrFail($id);

    expect($earning->type)->toBe(EarningType::PpvMessage)
        ->and($earning->shift)->toBe(Shift::Third)
        ->and($earning->shift_date->toDateString())->toBe('2026-12-09')
        ->and($earning->occurred_at->toIso8601ZuluString())->toBe('2026-12-10T07:00:00Z')
        ->and($earning->gross_cents)->toBeInt();
});

it('rejects the same sale twice for one creator', function () {
    $earning = EarningFactory::new()->createOne();

    EarningFactory::new()->createOne([
        'creator_id' => $earning->creator_id,
        'external_id' => $earning->external_id,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('keeps sales of different creators apart', function () {
    EarningFactory::new()->createOne(['external_id' => 'shared', 'creator_id' => CreatorFactory::new()]);
    EarningFactory::new()->createOne(['external_id' => 'shared', 'creator_id' => CreatorFactory::new()]);

    expect(Earning::count())->toBe(2);
});
