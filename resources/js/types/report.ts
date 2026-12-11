export type Measure = 'net' | 'gross';

export interface Amount {
    salesCents: number;
    chargebacksCents: number;
    totalCents: number;
}

export interface SalesTotals {
    salesCount: number;
    gross: Amount;
    net: Amount;
}

export interface TypeSales {
    type: 'subscription' | 'tip' | 'ppv_message' | 'other';
    label: string;
    totals: SalesTotals;
}

export interface ShiftSales {
    shift: number;
    label: string;
    hours: string;
    totals: SalesTotals;
    types: TypeSales[];
}

export interface CreatorShiftSales {
    shift: number;
    totals: SalesTotals;
}

export interface CreatorSales {
    id: number;
    name: string;
    isConnected: boolean;
    shifts: CreatorShiftSales[];
    totals: SalesTotals;
}

export interface ChargebackLine {
    id: number;
    creator: string;
    type: string;
    shift: string;
    grossCents: number;
    netCents: number;
    status: string | null;
    saleOccurredAt: string;
    chargedBackAt: string;
    outcome: string;
}

export interface ShiftReport {
    period: { from: string; to: string };
    shifts: ShiftSales[];
    creators: CreatorSales[];
    totals: SalesTotals;
    bestShift: Record<Measure, number | null>;
}

export interface ChargebackPage {
    lines: ChargebackLine[];
    search: string;
    page: number;
    pageCount: number;
    total: number;
}

export interface ApiUsage {
    requests: number;
    credits: number;
}

export interface LastSync {
    at: string;
    usage: ApiUsage;
}

export interface SyncStatus {
    lastSyncedAt: string | null;
    connectedCreators: number;
    pendingCreatorIds: number[];
    lastSync: LastSync | null;
}
