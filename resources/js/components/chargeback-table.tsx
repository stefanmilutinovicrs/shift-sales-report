import { Pagination } from '@/components/pagination';
import { SearchField } from '@/components/search-field';
import { useChargebackFilters } from '@/hooks/use-chargeback-filters';
import { formatDeduction, formatTime } from '@/lib/format';
import type { ChargebackPage, Measure } from '@/types/report';

interface Props {
    chargebacks: ChargebackPage;
    measure: Measure;
}

const COLUMNS = ['Charged back', 'Model', 'Type', 'Sale made', 'Sale shift', 'Status', 'In totals'];

export function ChargebackTable({ chargebacks, measure }: Props) {
    const { search, searchFor, pagination } = useChargebackFilters(chargebacks);

    return (
        <>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">Chargebacks</h2>
                <SearchField label="Search chargebacks by model" value={search} onChange={searchFor} />
            </div>
            <div className="overflow-x-auto rounded-xl border border-line bg-panel">
                <table className="w-full min-w-3xl text-sm">
                    <thead className="bg-ink text-left text-panel">
                        <tr>
                            {COLUMNS.map((column) => (
                                <th key={column} scope="col" className="px-4 py-3 font-semibold">{column}</th>
                            ))}
                            <th scope="col" className="px-4 py-3 text-right font-semibold">Amount</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {chargebacks.lines.map((line) => (
                            <tr key={line.id}>
                                <td className="px-4 py-3">{formatTime(line.chargedBackAt)}</td>
                                <td className="px-4 py-3 font-medium">{line.creator}</td>
                                <td className="px-4 py-3">{line.type}</td>
                                <td className="px-4 py-3">{formatTime(line.saleOccurredAt)}</td>
                                <td className="px-4 py-3">{line.shift}</td>
                                <td className="px-4 py-3">{line.status ?? '–'}</td>
                                <td className="px-4 py-3">{line.outcome}</td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    {formatDeduction(measure === 'net' ? line.netCents : line.grossCents)}
                                </td>
                            </tr>
                        ))}
                        {chargebacks.total === 0 && (
                            <tr>
                                <td colSpan={COLUMNS.length + 1} className="px-4 py-8 text-center text-muted">
                                    {chargebacks.search
                                        ? `No chargebacks for models matching "${chargebacks.search}".`
                                        : 'No chargebacks in this period.'}
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pagination label="Chargeback pages" pagination={pagination} />
        </>
    );
}
