<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\RefundReason;
use App\Domain\Earnings\Enums\SaleStatus;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Earnings\Services\ShiftResolver;
use App\Domain\Reporting\Data\ChargebackLine;
use App\Domain\Reporting\Data\ChargebackPage;
use App\Domain\Reporting\Data\ChargebackSummary;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Enums\ChargebackOutcome;
use App\Domain\Reporting\Enums\ChargebackSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use stdClass;

final readonly class ChargebacksInPeriod
{
    public function __construct(
        private ShiftResolver $shiftResolver,
        private ChargedBackSales $chargedBackSales,
    ) {}

    public function page(ReportPeriod $period, string $search, int $page): ChargebackPage
    {
        $lines = DB::query()->fromSub(
            $this->chargebacks($period, $search)->unionAll($this->reversedWithoutChargeback($period, $search)),
            'lines',
        );

        $result = new ChargebackPage($search, $this->summary($lines, $period), $page);

        return $result->withLines($lines
            ->orderByDesc('sorted_at')
            ->orderBy('source')
            ->orderByDesc('id')
            ->forPage($result->page, ChargebackPage::SIZE)
            ->get()
            ->map(fn (stdClass $row): ChargebackLine => $this->line(new Fluent((array) $row), $period))
            ->all());
    }

    private function chargebacks(ReportPeriod $period, string $search): Builder
    {
        return $this->withCreator(DB::table('chargebacks'), 'chargebacks', $search)
            ->leftJoinSub($this->chargedBackSales->query(), 'charged_back_sales', 'charged_back_sales.chargeback_id', 'chargebacks.id')
            ->leftJoin('earnings', 'earnings.id', 'charged_back_sales.earning_id')
            ->where('chargebacks.charged_back_at', '>=', $period->startsAt())
            ->where('chargebacks.currency', Earning::REPORT_CURRENCY)
            ->selectRaw('?::text as source', [ChargebackSource::Chargeback->value])
            ->addSelect([
                'chargebacks.id',
                'creators.name as creator_name',
                'chargebacks.type',
                'chargebacks.gross_cents',
                'chargebacks.net_cents',
                'chargebacks.status',
                'earnings.refund_reason',
                'chargebacks.sale_occurred_at',
                'chargebacks.charged_back_at',
                'charged_back_sales.earning_id',
                'chargebacks.charged_back_at as sorted_at',
            ]);
    }

    private function reversedWithoutChargeback(ReportPeriod $period, string $search): Builder
    {
        return $this->withCreator(DB::table('earnings'), 'earnings', $search)
            ->where('earnings.status', Earning::REVERSED_STATUS)
            ->where('earnings.currency', Earning::REPORT_CURRENCY)
            ->whereBetween('earnings.shift_date', [$period->from, $period->to])
            ->whereNotExists(fn (Builder $query) => $query
                ->fromSub($this->chargedBackSales->query(), 'matched')
                ->whereColumn('matched.earning_id', 'earnings.id'))
            ->selectRaw('?::text as source', [ChargebackSource::Status->value])
            ->addSelect([
                'earnings.id',
                'creators.name as creator_name',
                'earnings.type',
                'earnings.gross_cents',
                'earnings.net_cents',
                'earnings.status',
                'earnings.refund_reason',
                'earnings.occurred_at as sale_occurred_at',
                DB::raw('null::timestamptz as charged_back_at'),
                'earnings.id as earning_id',
                'earnings.occurred_at as sorted_at',
            ]);
    }

    private function withCreator(Builder $query, string $table, string $search): Builder
    {
        return $query
            ->join('creators', 'creators.id', "{$table}.creator_id")
            ->when($search !== '', fn (Builder $query) => $query
                ->whereLike('creators.name', '%'.addcslashes($search, '%_\\').'%'));
    }

    private function summary(Builder $lines, ReportPeriod $period): ChargebackSummary
    {
        return (clone $lines)
            ->get(['sale_occurred_at', 'earning_id', 'gross_cents', 'net_cents'])
            ->map(fn (stdClass $row): Fluent => new Fluent((array) $row))
            ->reduce(fn (ChargebackSummary $summary, Fluent $row): ChargebackSummary => $summary->with(
                $this->outcome($row, $period),
                $row->integer('gross_cents'),
                $row->integer('net_cents'),
            ), new ChargebackSummary);
    }

    private function outcome(Fluent $row, ReportPeriod $period): ChargebackOutcome
    {
        return match (true) {
            ! $period->contains($this->shiftResolver->resolve($this->saleOccurredAt($row))->date) => ChargebackOutcome::SaleOutsidePeriod,
            $row->get('earning_id') === null => ChargebackOutcome::SaleNotFound,
            default => ChargebackOutcome::Deducted,
        };
    }

    private function saleOccurredAt(Fluent $row): CarbonImmutable
    {
        return CarbonImmutable::parse($row->string('sale_occurred_at')->toString())->utc();
    }

    private function line(Fluent $row, ReportPeriod $period): ChargebackLine
    {
        $source = ChargebackSource::from($row->string('source')->toString());
        $saleOccurredAt = $this->saleOccurredAt($row);

        return new ChargebackLine(
            id: $row->integer('id'),
            source: $source,
            creator: $row->string('creator_name')->toString(),
            type: EarningType::from($row->string('type')->toString())->label(),
            shift: $this->shiftResolver->resolve($saleOccurredAt)->shift->label(),
            grossCents: $row->integer('gross_cents'),
            netCents: $row->integer('net_cents'),
            status: SaleStatus::labelFor($this->optionalString($row, 'status')),
            refundReason: RefundReason::labelFor($this->optionalString($row, 'refund_reason')),
            saleOccurredAt: $saleOccurredAt->toIso8601ZuluString(),
            chargedBackAt: $this->optionalString($row, 'charged_back_at') === null
                ? null
                : CarbonImmutable::parse($row->string('charged_back_at')->toString())->utc()->toIso8601ZuluString(),
            outcome: $this->outcome($row, $period),
        );
    }

    private function optionalString(Fluent $row, string $key): ?string
    {
        return $row->filled($key) ? $row->string($key)->toString() : null;
    }
}
