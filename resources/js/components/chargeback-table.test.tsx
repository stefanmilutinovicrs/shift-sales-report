import { ChargebackTable } from '@/components/chargeback-table';
import type { ChargebackLine, ChargebackPage, ChargebackSummary } from '@/types/report';
import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { get: vi.fn() } }));

const line: ChargebackLine = {
    id: 1,
    source: 'chargeback',
    sourceLabel: 'Chargeback',
    creator: 'Anna',
    type: 'Tip',
    shift: 'Shift 2',
    grossCents: 1000,
    netCents: 800,
    status: 'Reversed',
    refundReason: null,
    saleOccurredAt: '2026-12-10T20:00:00Z',
    chargedBackAt: '2026-12-11T15:00:00Z',
    outcome: 'Deducted',
    deducted: true,
};

const summary: ChargebackSummary = {
    total: 1,
    deducted: { count: 1, grossCents: 1000, netCents: 800 },
    outsidePeriod: { count: 0, grossCents: 0, netCents: 0 },
    saleNotFound: { count: 0, grossCents: 0, netCents: 0 },
};

const page = (overrides: Partial<ChargebackPage> = {}): ChargebackPage => ({
    lines: [line],
    summary,
    search: '',
    page: 1,
    pageCount: 1,
    total: 1,
    ...overrides,
});

const visit = () => vi.mocked(router.get).mock.calls.map(([, params]) => params);

describe('ChargebackTable', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.mocked(router.get).mockClear();
    });

    it('shows the amount taken off for the chosen measure', () => {
        const { rerender } = render(<ChargebackTable chargebacks={page()} measure="net" />);

        expect(screen.getByText('-$8.00')).toBeInTheDocument();

        rerender(<ChargebackTable chargebacks={page()} measure="gross" />);

        expect(screen.getByText('-$10.00')).toBeInTheDocument();
    });

    it('asks the server once the typing stops, only for the chargebacks', () => {
        vi.useFakeTimers();
        render(<ChargebackTable chargebacks={page()} measure="net" />);
        const search = screen.getByRole('searchbox', { name: 'Search chargebacks by model' });

        fireEvent.change(search, { target: { value: 'An' } });
        fireEvent.change(search, { target: { value: 'Ann ' } });
        act(() => vi.advanceTimersByTime(300));

        expect(visit()).toEqual([{ chargeback_search: 'Ann' }]);
        expect(vi.mocked(router.get).mock.calls[0]?.[2]).toMatchObject({ only: ['chargebacks'], preserveState: true });
    });

    it('keeps the search when moving to another page', async () => {
        render(<ChargebackTable chargebacks={page({ search: 'Ann', pageCount: 3, total: 25 })} measure="net" />);

        await userEvent.click(screen.getByRole('button', { name: 'Next' }));

        expect(visit()).toEqual([{ chargeback_search: 'Ann', chargeback_page: 2 }]);
    });

    it('shows a sale reversed by its status before the chargeback arrives', () => {
        const reversed: ChargebackLine = {
            ...line,
            source: 'status',
            sourceLabel: 'Sale status (no chargeback yet)',
            refundReason: 'Agent',
            chargedBackAt: null,
        };

        render(<ChargebackTable chargebacks={page({ lines: [line, reversed], total: 2 })} measure="net" />);

        const rows = screen.getAllByRole('row').slice(1);

        expect(rows).toHaveLength(2);
        expect(rows[0]).not.toHaveTextContent('Reason:');
        expect(rows[1]).toHaveTextContent('Sale status (no chargeback yet)');
        expect(rows[0]).toHaveTextContent('Reversed');
        expect(rows[1]).toHaveTextContent('Reason: Agent');
        expect(rows[1]?.firstElementChild).toHaveTextContent('–');
    });

    it('marks the times as ET', () => {
        render(<ChargebackTable chargebacks={page()} measure="net" />);

        expect(screen.getByRole('columnheader', { name: 'Charged back (ET)' })).toBeInTheDocument();
        expect(screen.getByRole('columnheader', { name: 'Sale made (ET)' })).toBeInTheDocument();
    });

    it('shows a line that was not deducted muted and without a minus', () => {
        const outside: ChargebackLine = { ...line, id: 2, outcome: 'No, sale outside period', deducted: false, netCents: 500 };

        render(<ChargebackTable chargebacks={page({ lines: [line, outside], total: 2 })} measure="net" />);

        const [deducted, notDeducted] = screen.getAllByRole('row').slice(1).map((row) => row.lastElementChild);

        expect(deducted).toHaveTextContent('-$8.00');
        expect(deducted).not.toHaveClass('text-muted');
        expect(notDeducted).toHaveTextContent(/^\$5\.00$/);
        expect(notDeducted).toHaveClass('text-muted');
    });

    it('sums up the period from the server totals for the chosen measure', () => {
        const periodSummary: ChargebackSummary = {
            total: 196,
            deducted: { count: 102, grossCents: 431905, netCents: 345523 },
            outsidePeriod: { count: 94, grossCents: 457964, netCents: 366369 },
            saleNotFound: { count: 0, grossCents: 0, netCents: 0 },
        };
        const { rerender } = render(<ChargebackTable chargebacks={page({ summary: periodSummary, total: 196 })} measure="gross" />);

        expect(
            screen.getByText(
                '196 chargebacks in this period. 102 deducted ($4,319.05). 94 belong to sales made before the period and are not deducted ($4,579.64).',
            ),
        ).toBeInTheDocument();

        rerender(<ChargebackTable chargebacks={page({ summary: periodSummary, total: 196 })} measure="net" />);

        expect(screen.getByText(/102 deducted \(\$3,455\.23\)/)).toBeInTheDocument();
    });

    it('says when a search finds nothing', () => {
        render(<ChargebackTable chargebacks={page({ lines: [], total: 0, search: 'Zoe' })} measure="net" />);

        expect(screen.getByText('No chargebacks for models matching "Zoe".')).toBeInTheDocument();
    });
});
