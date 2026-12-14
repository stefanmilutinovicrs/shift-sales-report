import Dashboard from '@/pages/dashboard';
import { report, shift, sync, totals } from '@/test/report';
import type { ChargebackPage } from '@/types/report';
import { useReportVersion } from '@/hooks/use-report-version';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get: vi.fn(), reload: vi.fn() } }));
vi.mock('@/hooks/use-report-version', () => ({ useReportVersion: vi.fn() }));

const chargebacks: ChargebackPage = {
    lines: [],
    summary: {
        total: 0,
        deducted: { count: 0, grossCents: 0, netCents: 0 },
        outsidePeriod: { count: 0, grossCents: 0, netCents: 0 },
        saleNotFound: { count: 0, grossCents: 0, netCents: 0 },
    },
    search: '',
    page: 1,
    pageCount: 1,
    total: 0,
};

const shiftReport = report([], {
    shifts: [shift(1, totals(5000, 9000)), shift(2, totals(7000, 8000)), shift(3, totals(1000))],
    totals: totals(13000, 18000, 3),
    bestShift: { net: 2, gross: 1 },
});

const besideHeading = (name: string) => screen.getByRole('heading', { name }).nextElementSibling;
const total = () => besideHeading('Total sales after chargebacks');
const bestShift = () => besideHeading('Most profitable shift');

describe('Dashboard', () => {
    it('shows the totals and the most profitable shift after chargebacks, net by default', () => {
        render(<Dashboard report={shiftReport} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(total()).toHaveTextContent('$130.00');
        expect(bestShift()).toHaveTextContent('Shift 2');
        expect(screen.getByText('Most profitable').closest('article')).toHaveTextContent('Shift 2');
    });

    it('switches every amount to gross', async () => {
        render(<Dashboard report={shiftReport} chargebacks={chargebacks} sync={sync()} version="v1" />);

        await userEvent.click(screen.getByRole('button', { name: 'Gross' }));

        expect(screen.getByRole('button', { name: 'Gross' })).toHaveAttribute('aria-pressed', 'true');
        expect(total()).toHaveTextContent('$180.00');
        expect(bestShift()).toHaveTextContent('Shift 1');
    });

    it('says how many sales in other currencies were left out of the totals', () => {
        const { rerender } = render(<Dashboard report={shiftReport} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(screen.queryByText(/other currenc|another currency/)).not.toBeInTheDocument();

        rerender(<Dashboard report={{ ...shiftReport, otherCurrencySales: 4 }} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(total()?.parentElement).toHaveTextContent('4 sales in other currencies excluded');
    });

    it('has no best shift before the first sale', () => {
        render(<Dashboard report={report()} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(bestShift()).toHaveTextContent('–');
        expect(screen.getByText('No sales yet')).toBeInTheDocument();
    });

    it('names the time zone of the period once', () => {
        render(<Dashboard report={report()} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(screen.getByText('Nov 12, 2026 to Dec 11, 2026, New York time (ET)')).toBeInTheDocument();
    });

    it('watches the report version it was rendered with', () => {
        render(<Dashboard report={report()} chargebacks={chargebacks} sync={sync()} version="v1" />);

        expect(useReportVersion).toHaveBeenCalledWith('v1');
    });

    it('shows what the last sync cost', () => {
        render(
            <Dashboard
                report={report()}
                chargebacks={chargebacks}
                sync={sync({ lastSync: { at: '2026-12-11T17:23:50Z', usage: { requests: 41, credits: 41 } } })}
                version="v1"
            />,
        );

        expect(screen.getByText(/Last sync run Dec 11, 12:23\sPM ET: 41 API requests, 41 credits/)).toBeInTheDocument();
    });
});
