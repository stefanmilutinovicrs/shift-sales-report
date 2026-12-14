import { formatAgo, formatCents, formatChargebackSummary, formatDay, formatDeduction, formatOtherCurrencySales, formatSales, formatTime, formatUsage } from '@/lib/format';
import { describe, expect, it } from 'vitest';

describe('format', () => {
    it('shows cents as dollars', () => {
        expect(formatCents(123456)).toBe('$1,234.56');
        expect(formatCents(-500)).toBe('-$5.00');
    });

    it('shows a deduction as a negative amount, but never minus zero', () => {
        expect(formatDeduction(500)).toBe('-$5.00');
        expect(formatDeduction(0)).toBe('$0.00');
    });

    it('shows times in New York, whatever the browser time zone', () => {
        expect(formatTime('2026-12-11T02:30:00Z')).toMatch(/^Dec 10, 9:30\sPM$/);
    });

    it('shows a shift day as it was sent', () => {
        expect(formatDay('2026-11-12')).toBe('Nov 12, 2026');
    });

    it('counts sales, requests and credits in plain English', () => {
        expect(formatSales(1)).toBe('1 sale');
        expect(formatSales(18242)).toBe('18,242 sales');
        expect(formatUsage({ requests: 41, credits: 1 })).toBe('41 API requests, 1 credit');
        expect(formatOtherCurrencySales(1)).toBe('1 sale in another currency excluded');
        expect(formatOtherCurrencySales(3)).toBe('3 sales in other currencies excluded');
    });

    it('sums up chargebacks in plain English, singular or plural', () => {
        const summary = {
            total: 3,
            deducted: { count: 1, grossCents: 1000, netCents: 800 },
            outsidePeriod: { count: 1, grossCents: 500, netCents: 400 },
            saleNotFound: { count: 1, grossCents: 300, netCents: 240 },
        };

        expect(formatChargebackSummary(summary, 'net')).toBe(
            '3 chargebacks in this period. 1 deducted ($8.00). 1 belongs to a sale made before the period and is not deducted ($4.00). 1 has no matching sale and is not deducted ($2.40).',
        );
    });

    it('says how long ago something happened', () => {
        const now = new Date('2026-12-11T17:00:00Z').getTime();

        expect(formatAgo('2026-12-11T16:59:30Z', now)).toBe('just now');
        expect(formatAgo('2026-12-11T16:47:00Z', now)).toBe('13 min ago');
        expect(formatAgo('2026-12-11T14:00:00Z', now)).toBe('3 h ago');
        expect(formatAgo('2026-12-10T16:00:00Z', now)).toBe('1 day ago');
        expect(formatAgo('2026-12-08T16:00:00Z', now)).toBe('3 days ago');
    });
});
