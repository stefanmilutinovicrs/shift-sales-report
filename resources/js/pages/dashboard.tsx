import { ChargebackTable } from '@/components/chargeback-table';
import { CreatorTable } from '@/components/creator-table';
import { MeasureToggle } from '@/components/measure-toggle';
import { ShiftCard } from '@/components/shift-card';
import { SyncNotice } from '@/components/sync-notice';
import { formatCents, formatDay, formatOtherCurrencySales, formatSales, formatTime, formatUsage } from '@/lib/format';
import type { ChargebackPage, Measure, ShiftReport, SyncStatus } from '@/types/report';
import { useReportVersion } from '@/hooks/use-report-version';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    report: ShiftReport;
    chargebacks: ChargebackPage;
    sync: SyncStatus;
    version: string;
}

export default function Dashboard({ report, chargebacks, sync, version }: Props) {
    const [measure, setMeasure] = useState<Measure>('net');
    const bestShift = report.shifts.find((sales) => sales.shift === report.bestShift[measure]);

    useReportVersion(version);

    return (
        <>
            <Head title="Dashboard" />
            <main className="mx-auto max-w-6xl space-y-10 px-4 py-8 sm:px-8">
                <header>
                    <div className="flex items-center justify-between gap-4">
                        <h1 className="text-2xl font-semibold">Shift Sales Report</h1>
                        <MeasureToggle value={measure} onChange={setMeasure} />
                    </div>
                    <p className="text-sm text-muted">
                        {formatDay(report.period.from)} to {formatDay(report.period.to)}, New York time (ET)
                    </p>
                    {sync.lastSync && (
                        <p className="text-sm text-muted">
                            Last sync run {formatTime(sync.lastSync.at)} ET: {formatUsage(sync.lastSync.usage)}
                        </p>
                    )}
                </header>

                <section className="grid gap-x-4 gap-y-6 md:grid-cols-3">
                    <div>
                        <h2 className="text-sm text-muted">Total sales after chargebacks</h2>
                        <p className="text-4xl font-semibold">{formatCents(report.totals[measure].totalCents)}</p>
                        <p className="text-sm text-muted">{formatSales(report.totals.salesCount)}</p>
                        {report.otherCurrencySales > 0 && (
                            <p className="text-sm text-warning">
                                {formatOtherCurrencySales(report.otherCurrencySales)}
                            </p>
                        )}
                    </div>
                    <div>
                        <h2 className="text-sm text-muted">Most profitable shift</h2>
                        <p className="text-4xl font-semibold">{bestShift?.label ?? '–'}</p>
                        <p className="text-sm text-muted">
                            {bestShift
                                ? `${bestShift.hours} ET, ${formatCents(bestShift.totals[measure].totalCents)}`
                                : 'No sales yet'}
                        </p>
                    </div>
                    <SyncNotice sync={sync} />
                </section>

                <section>
                    <h2 className="mb-3 text-lg font-semibold">Sales per shift</h2>
                    <div className="grid gap-4 md:grid-cols-3">
                        {report.shifts.map((sales) => (
                            <ShiftCard
                                key={sales.shift}
                                sales={sales}
                                measure={measure}
                                isBest={sales.shift === bestShift?.shift}
                            />
                        ))}
                    </div>
                </section>

                <section>
                    <CreatorTable pendingCreatorIds={sync.pendingCreatorIds} report={report} measure={measure} />
                </section>

                <section>
                    <ChargebackTable chargebacks={chargebacks} measure={measure} />
                </section>
            </main>
        </>
    );
}
