<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use Closure;

final readonly class SalesGroups
{
    private array $groups;

    public function __construct(SalesGroup ...$groups)
    {
        $this->groups = $groups;
    }

    public function forCreator(int $creatorId): self
    {
        return $this->filter(fn (SalesGroup $group): bool => $group->creatorId === $creatorId);
    }

    public function forShift(Shift $shift): self
    {
        return $this->filter(fn (SalesGroup $group): bool => $group->shift === $shift);
    }

    public function forType(EarningType $type): self
    {
        return $this->filter(fn (SalesGroup $group): bool => $group->type === $type);
    }

    public function creatorIds(): array
    {
        return array_unique(array_column($this->groups, 'creatorId'));
    }

    public function totals(): SalesTotals
    {
        return array_reduce(
            $this->groups,
            fn (SalesTotals $totals, SalesGroup $group): SalesTotals => $totals->plus($group->totals),
            new SalesTotals,
        );
    }

    private function filter(Closure $matches): self
    {
        return new self(...array_values(array_filter($this->groups, $matches)));
    }
}
