import { formatCents, formatDay, formatDeduction, formatSales, formatTime, formatUsage } from '@/lib/format';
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
    });
});
