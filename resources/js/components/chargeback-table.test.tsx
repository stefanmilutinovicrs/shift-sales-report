import { ChargebackTable } from '@/components/chargeback-table';
import type { ChargebackLine, ChargebackPage } from '@/types/report';
import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { get: vi.fn() } }));

const line: ChargebackLine = {
    id: 1,
    creator: 'Anna',
    type: 'Tip',
    shift: 'Shift 2',
    grossCents: 1000,
    netCents: 800,
    status: 'undo',
    saleOccurredAt: '2026-12-10T20:00:00Z',
    chargedBackAt: '2026-12-11T15:00:00Z',
    outcome: 'Deducted',
};

const page = (overrides: Partial<ChargebackPage> = {}): ChargebackPage => ({
    lines: [line],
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

    it('says when a search finds nothing', () => {
        render(<ChargebackTable chargebacks={page({ lines: [], total: 0, search: 'Zoe' })} measure="net" />);

        expect(screen.getByText('No chargebacks for models matching "Zoe".')).toBeInTheDocument();
    });
});
