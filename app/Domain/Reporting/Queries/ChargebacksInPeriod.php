<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Models\Chargeback;
use App\Domain\Earnings\Services\ShiftResolver;
use App\Domain\Reporting\Data\ChargebackLine;
use App\Domain\Reporting\Data\ChargebackPage;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Enums\ChargebackOutcome;
use Illuminate\Database\Eloquent\Builder;

final readonly class ChargebacksInPeriod
{
    public function __construct(
        private ShiftResolver $shiftResolver,
        private ChargedBackSales $chargedBackSales,
    ) {}

    public function page(ReportPeriod $period, string $search, int $page): ChargebackPage
    {
        $query = Chargeback::query()
            ->join('creators', 'creators.id', 'chargebacks.creator_id')
            ->where('chargebacks.charged_back_at', '>=', $period->startsAt())
            ->when($search !== '', fn (Builder $query) => $query
                ->whereLike('creators.name', '%'.addcslashes($search, '%_\\').'%'));

        $result = new ChargebackPage($search, $query->count(), $page);

        $lines = $query
            ->leftJoinSub($this->chargedBackSales->query(), 'charged_back_sales', 'charged_back_sales.chargeback_id', 'chargebacks.id')
            ->select('chargebacks.*', 'creators.name as creator_name', 'charged_back_sales.earning_id')
            ->latest('chargebacks.charged_back_at')
            ->latest('chargebacks.id')
            ->forPage($result->page, ChargebackPage::SIZE)
            ->get()
            ->map(fn (Chargeback $chargeback): ChargebackLine => $this->line($chargeback, $period))
            ->all();

        return $result->withLines($lines);
    }

    private function line(Chargeback $chargeback, ReportPeriod $period): ChargebackLine
    {
        $creator = $chargeback->getAttribute('creator_name');
        $sale = $this->shiftResolver->resolve($chargeback->sale_occurred_at);

        $outcome = match (true) {
            ! $period->contains($sale->date) => ChargebackOutcome::SaleOutsidePeriod,
            $chargeback->getAttribute('earning_id') === null => ChargebackOutcome::SaleNotFound,
            default => ChargebackOutcome::Deducted,
        };

        return new ChargebackLine(
            id: $chargeback->id,
            creator: is_string($creator) ? $creator : '',
            type: $chargeback->type->label(),
            shift: $sale->shift->label(),
            grossCents: $chargeback->gross_cents,
            netCents: $chargeback->net_cents,
            status: $chargeback->status,
            saleOccurredAt: $chargeback->sale_occurred_at->toIso8601ZuluString(),
            chargedBackAt: $chargeback->charged_back_at->toIso8601ZuluString(),
            outcome: $outcome->label(),
        );
    }
}
