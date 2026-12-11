<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Queries;

use App\Domain\Earnings\Models\Chargeback;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class ChargedBackSales
{
    public function query(): Builder
    {
        return Chargeback::query()
            ->join('earnings', fn (JoinClause $join) => $join
                ->on('earnings.creator_id', 'chargebacks.creator_id')
                ->on('earnings.occurred_at', 'chargebacks.sale_occurred_at')
                ->on('earnings.gross_cents', 'chargebacks.gross_cents')
                ->on('earnings.net_cents', 'chargebacks.net_cents'))
            ->groupBy('earnings.creator_id', 'earnings.occurred_at', 'earnings.gross_cents', 'earnings.net_cents')
            ->havingRaw('count(distinct earnings.id) = 1')
            ->selectRaw('min(earnings.id) as earning_id')
            ->selectRaw('min(chargebacks.id) as chargeback_id');
    }
}
