import { Pagination } from '@/components/pagination';
import { SearchField } from '@/components/search-field';
import { usePagination } from '@/hooks/use-pagination';
import { formatCents, formatSales } from '@/lib/format';
import type { Measure, SalesTotals, ShiftReport } from '@/types/report';
import { useState } from 'react';

interface Props {
    report: ShiftReport;
    measure: Measure;
    pendingCreatorIds: number[];
}

function TotalsCell({ totals, measure }: { totals: SalesTotals; measure: Measure }) {
    return (
        <td className="px-4 py-3 text-right tabular-nums">
            <div>{formatCents(totals[measure].totalCents)}</div>
            <div className="text-xs font-normal text-muted">{formatSales(totals.salesCount)}</div>
        </td>
    );
}

export function CreatorTable({ report, measure, pendingCreatorIds }: Props) {
    const [search, setSearch] = useState('');
    const term = search.trim().toLowerCase();
    const creators = report.creators
        .filter((creator) => creator.name.toLowerCase().includes(term))
        .toSorted((a, b) => b.totals[measure].totalCents - a.totals[measure].totalCents);
    const { pageRows, pagination } = usePagination(creators);

    const searchFor = (value: string) => {
        setSearch(value);
        pagination.setPage(1);
    };

    return (
        <>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">Sales per model per shift</h2>
                <SearchField label="Search models" value={search} onChange={searchFor} />
            </div>
            <div className="overflow-x-auto rounded-xl border border-line bg-panel">
                <table className="w-full min-w-2xl text-sm">
                    <thead className="bg-ink text-panel">
                        <tr>
                            <th scope="col" className="px-4 py-3 text-left font-semibold">Model</th>
                            {report.shifts.map((sales) => (
                                <th key={sales.shift} scope="col" className="px-4 py-3 text-right font-semibold">
                                    {sales.label}
                                    <div className="text-xs font-normal opacity-75">{sales.hours}</div>
                                </th>
                            ))}
                            <th scope="col" className="px-4 py-3 text-right font-semibold">Total</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {pageRows.map((creator) => (
                            <tr key={creator.id}>
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    {creator.name}
                                    {!creator.isConnected && <div className="text-xs font-normal text-muted">Disconnected</div>}
                                    {pendingCreatorIds.includes(creator.id) && <div className="text-xs font-normal text-warning">Sync pending</div>}
                                </th>
                                {creator.shifts.map((sales) => (
                                    <TotalsCell key={sales.shift} totals={sales.totals} measure={measure} />
                                ))}
                                <TotalsCell totals={creator.totals} measure={measure} />
                            </tr>
                        ))}
                        {creators.length === 0 && (
                            <tr>
                                <td colSpan={report.shifts.length + 2} className="px-4 py-8 text-center text-muted">
                                    {term ? `No models match "${search.trim()}".` : 'No models have been synced yet.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                    <tfoot className="border-t-2 border-line font-semibold">
                        <tr>
                            <th scope="row" className="px-4 py-3 text-left">All models</th>
                            {report.shifts.map((sales) => (
                                <TotalsCell key={sales.shift} totals={sales.totals} measure={measure} />
                            ))}
                            <TotalsCell totals={report.totals} measure={measure} />
                        </tr>
                    </tfoot>
                </table>
            </div>
            <Pagination label="Model pages" pagination={pagination} />
        </>
    );
}
