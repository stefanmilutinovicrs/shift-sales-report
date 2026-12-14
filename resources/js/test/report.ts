import type { CreatorSales, SalesTotals, ShiftReport, ShiftSales, SyncStatus } from '@/types/report';

export function totals(netCents: number, grossCents = netCents, salesCount = 1, chargebacksCents = 0): SalesTotals {
    const amount = (cents: number) => ({
        salesCents: cents + chargebacksCents,
        chargebacksCents,
        totalCents: cents,
    });

    return { salesCount, net: amount(netCents), gross: amount(grossCents) };
}

export function shift(number: number, sales: SalesTotals = totals(0, 0, 0)): ShiftSales {
    return {
        shift: number,
        label: `Shift ${number}`,
        hours: ['5am – 1pm', '1pm – 9pm', '9pm – 5am'][number - 1] ?? '',
        totals: sales,
        types: [],
    };
}

export function creator(id: number, name: string, sales: SalesTotals, isConnected = true): CreatorSales {
    return {
        id,
        name,
        isConnected,
        totals: sales,
        shifts: [1, 2, 3].map((number) => ({ shift: number, totals: number === 1 ? sales : totals(0, 0, 0) })),
    };
}

export function report(creators: CreatorSales[] = [], overrides: Partial<ShiftReport> = {}): ShiftReport {
    return {
        period: { from: '2026-11-12', to: '2026-12-11' },
        shifts: [shift(1), shift(2), shift(3)],
        creators,
        totals: totals(0, 0, 0),
        bestShift: { net: null, gross: null },
        otherCurrencySales: 0,
        ...overrides,
    };
}

export function sync(overrides: Partial<SyncStatus> = {}): SyncStatus {
    return { lastSyncedAt: null, connectedCreators: 0, pendingCreatorIds: [], lastSync: null, modelListFailed: false, ...overrides };
}
