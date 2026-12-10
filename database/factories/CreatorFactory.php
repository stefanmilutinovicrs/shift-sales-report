<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Earnings\Models\Creator;
use Illuminate\Database\Eloquent\Factories\Factory;

class CreatorFactory extends Factory
{
    protected $model = Creator::class;

    public function definition(): array
    {
        return [
            'external_id' => 'acct_'.fake()->unique()->regexify('[a-z0-9]{12}'),
            'name' => fake()->firstName(),
        ];
    }
}
