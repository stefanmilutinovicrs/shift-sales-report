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
    source: 'chargeback' | 'status';
    sourceLabel: string;
    creator: string;
    type: string;
    shift: string;
    grossCents: number;
    netCents: number;
    status: string | null;
    refundReason: string | null;
    saleOccurredAt: string;
    chargedBackAt: string | null;
    outcome: string;
    deducted: boolean;
}

export interface ChargebackTotal {
    count: number;
    grossCents: number;
    netCents: number;
}

export interface ChargebackSummary {
    total: number;
    deducted: ChargebackTotal;
    outsidePeriod: ChargebackTotal;
    saleNotFound: ChargebackTotal;
}

export interface ShiftReport {
    period: { from: string; to: string };
    shifts: ShiftSales[];
    creators: CreatorSales[];
    totals: SalesTotals;
    bestShift: Record<Measure, number | null>;
    otherCurrencySales: number;
}

export interface ChargebackPage {
    lines: ChargebackLine[];
    summary: ChargebackSummary;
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
    modelListFailed: boolean;
}
