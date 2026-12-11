import { formatCents, formatDeduction, formatSales } from '@/lib/format';
import type { Measure, ShiftSales } from '@/types/report';

interface Props {
    sales: ShiftSales;
    measure: Measure;
    isBest: boolean;
}

export function ShiftCard({ sales, measure, isBest }: Props) {
    const amount = sales.totals[measure];

    return (
        <article className={`rounded-xl border bg-panel p-5 ${isBest ? 'border-accent ring-1 ring-accent' : 'border-line'}`}>
            <header className="flex items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{sales.label}</h3>
                    <p className="text-sm text-muted">{sales.hours} ET</p>
                </div>
                {isBest && (
                    <span className="rounded-full bg-accent px-3 py-1 text-xs font-medium text-white">Most profitable</span>
                )}
            </header>
            <p className="mt-4 text-3xl font-semibold">{formatCents(amount.totalCents)}</p>
            <p className="text-sm text-muted">{formatSales(sales.totals.salesCount)}</p>
            <dl className="mt-4 space-y-1.5 border-t border-line pt-4 text-sm">
                {sales.types.map((type) => (
                    <div key={type.type} className="flex justify-between gap-4">
                        <dt className="text-muted">{type.label}</dt>
                        <dd className="tabular-nums">{formatCents(type.totals[measure].salesCents)}</dd>
                    </div>
                ))}
                <div className="flex justify-between gap-4">
                    <dt className="text-muted">Chargebacks</dt>
                    <dd className="tabular-nums">{formatDeduction(amount.chargebacksCents)}</dd>
                </div>
            </dl>
        </article>
    );
}
