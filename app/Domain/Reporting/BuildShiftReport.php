<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Earnings\Models\Creator;
use App\Domain\Reporting\Data\BestShift;
use App\Domain\Reporting\Data\CreatorSales;
use App\Domain\Reporting\Data\CreatorShiftSales;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Data\SalesGroups;
use App\Domain\Reporting\Data\ShiftReport;
use App\Domain\Reporting\Data\ShiftSales;
use App\Domain\Reporting\Queries\SalesByShift;

final readonly class BuildShiftReport
{
    public function __construct(private SalesByShift $salesByShift) {}

    public function handle(ReportPeriod $period): ShiftReport
    {
        $groups = $this->salesByShift->get($period);
        $shifts = ShiftSales::forEveryShift($groups);

        return new ShiftReport(
            period: $period,
            shifts: $shifts,
            creators: $this->creators($groups),
            totals: $groups->totals(),
            bestShift: BestShift::among($shifts),
            otherCurrencySales: $this->salesByShift->inOtherCurrencies($period),
        );
    }

    private function creators(SalesGroups $groups): array
    {
        return Creator::query()
            ->where('is_connected', true)
            ->orWhereIn('id', $groups->creatorIds())
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Creator $creator): CreatorSales => $this->creator($creator, $groups->forCreator($creator->id)))
            ->all();
    }

    private function creator(Creator $creator, SalesGroups $groups): CreatorSales
    {
        return new CreatorSales(
            id: $creator->id,
            name: $creator->name,
            isConnected: $creator->is_connected,
            shifts: CreatorShiftSales::forEveryShift($groups),
            totals: $groups->totals(),
        );
    }
}
