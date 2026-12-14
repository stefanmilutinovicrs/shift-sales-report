<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Enums\EarningType;
use App\Domain\Earnings\Enums\Shift;
use App\Domain\Earnings\Models\Earning;
use App\Domain\Reporting\Data\Amount;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Data\SalesGroup;
use App\Domain\Reporting\Data\SalesGroups;
use App\Domain\Reporting\Data\SalesTotals;
use Illuminate\Support\Fluent;
use stdClass;

final readonly class SalesByShift
{
    private const string REVERSED = 'charged_back_sales.earning_id is not null or earnings.status = ?';

    public function __construct(private ChargedBackSales $chargedBackSales) {}

    public function get(ReportPeriod $period): SalesGroups
    {
        $rows = Earning::query()
            ->leftJoinSub($this->chargedBackSales->query(), 'charged_back_sales', 'charged_back_sales.earning_id', 'earnings.id')
            ->whereBetween('earnings.shift_date', [$period->from, $period->to])
            ->where('earnings.currency', Earning::REPORT_CURRENCY)
            ->groupBy('earnings.creator_id', 'earnings.shift', 'earnings.type')
            ->select('earnings.creator_id', 'earnings.shift', 'earnings.type')
            ->selectRaw('count(*) as sales_count')
            ->selectRaw('sum(earnings.gross_cents)::bigint as gross_cents')
            ->selectRaw('sum(earnings.net_cents)::bigint as net_cents')
            ->selectRaw('coalesce(sum(earnings.gross_cents) filter (where '.self::REVERSED.'), 0)::bigint as chargeback_gross_cents', [Earning::REVERSED_STATUS])
            ->selectRaw('coalesce(sum(earnings.net_cents) filter (where '.self::REVERSED.'), 0)::bigint as chargeback_net_cents', [Earning::REVERSED_STATUS])
            ->toBase()
            ->get()
            ->map(fn (stdClass $row): SalesGroup => $this->group(new Fluent((array) $row)));

        return new SalesGroups(...$rows->all());
    }

    public function inOtherCurrencies(ReportPeriod $period): int
    {
        return Earning::query()
            ->whereBetween('shift_date', [$period->from, $period->to])
            ->where('currency', '!=', Earning::REPORT_CURRENCY)
            ->count();
    }

    private function group(Fluent $row): SalesGroup
    {
        return new SalesGroup(
            creatorId: $row->integer('creator_id'),
            shift: Shift::from($row->integer('shift')),
            type: EarningType::from($row->string('type')->toString()),
            totals: new SalesTotals(
                salesCount: $row->integer('sales_count'),
                gross: new Amount($row->integer('gross_cents'), $row->integer('chargeback_gross_cents')),
                net: new Amount($row->integer('net_cents'), $row->integer('chargeback_net_cents')),
            ),
        );
    }
}
