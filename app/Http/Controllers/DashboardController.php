<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Reporting\BuildShiftReport;
use App\Domain\Reporting\Data\ChargebackPage;
use App\Domain\Reporting\Data\ReportPeriod;
use App\Domain\Reporting\Data\ShiftReport;
use App\Domain\Reporting\Data\SyncStatus;
use App\Domain\Reporting\Queries\ChargebacksInPeriod;
use App\Domain\Reporting\Queries\CurrentSyncStatus;
use App\Domain\Reporting\Queries\ReportVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    private const int MAX_SEARCH_LENGTH = 100;

    public function __invoke(
        Request $request,
        BuildShiftReport $buildShiftReport,
        ChargebacksInPeriod $chargebacks,
        CurrentSyncStatus $syncStatus,
        ReportVersion $reportVersion,
    ): Response {
        $period = ReportPeriod::lastDays(config()->integer('fansapi.history_days'));

        return Inertia::render('dashboard', [
            'report' => fn (): ShiftReport => $buildShiftReport->handle($period),
            'chargebacks' => fn (): ChargebackPage => $chargebacks->page(
                $period,
                $this->search($request),
                $request->integer('chargeback_page', 1),
            ),
            'sync' => fn (): SyncStatus => $syncStatus->get(),
            'version' => fn (): string => $reportVersion->current(),
        ]);
    }

    private function search(Request $request): string
    {
        $search = $request->query('chargeback_search');

        return is_string($search) ? Str::substr(trim($search), 0, self::MAX_SEARCH_LENGTH) : '';
    }
}
