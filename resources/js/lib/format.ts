import type { ApiUsage, ChargebackSummary, Measure } from '@/types/report';

const TIMEZONE = 'America/New_York';

const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const count = new Intl.NumberFormat('en-US');
const day = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'UTC' });
const dateTime = new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: TIMEZONE,
});

export const formatCents = (cents: number) => money.format(cents / 100);
export const formatDeduction = (cents: number) => formatCents(cents === 0 ? 0 : -cents);
export const formatDay = (date: string) => day.format(new Date(date));
export const formatTime = (time: string) => dateTime.format(new Date(time));
const pluralize = (value: number, noun: string) => `${count.format(value)} ${noun}${value === 1 ? '' : 's'}`;

export const formatSales = (sales: number) => pluralize(sales, 'sale');
export const formatOtherCurrencySales = (sales: number) =>
    `${formatSales(sales)} in ${sales === 1 ? 'another currency' : 'other currencies'} excluded`;
export function formatAgo(time: string, now: number) {
    const minutes = Math.max(0, Math.floor((now - new Date(time).getTime()) / 60_000));

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes} min ago`;
    }

    const hours = Math.floor(minutes / 60);

    return hours < 24 ? `${hours} h ago` : `${pluralize(Math.floor(hours / 24), 'day')} ago`;
}

export const formatUsage = ({ requests, credits }: ApiUsage) =>
    `${pluralize(requests, 'API request')}, ${pluralize(credits, 'credit')}`;

export function formatChargebackSummary({ total, deducted, outsidePeriod, saleNotFound }: ChargebackSummary, measure: Measure) {
    const amount = (part: ChargebackSummary['deducted']) => formatCents(measure === 'net' ? part.netCents : part.grossCents);
    const sentences = [`${pluralize(total, 'chargeback')} in this period.`];

    if (deducted.count > 0) {
        sentences.push(`${count.format(deducted.count)} deducted (${amount(deducted)}).`);
    }

    if (outsidePeriod.count > 0) {
        const [verb, be] = outsidePeriod.count === 1 ? ['belongs to a sale', 'is'] : ['belong to sales', 'are'];
        sentences.push(`${count.format(outsidePeriod.count)} ${verb} made before the period and ${be} not deducted (${amount(outsidePeriod)}).`);
    }

    if (saleNotFound.count > 0) {
        const verb = saleNotFound.count === 1 ? 'has' : 'have';
        const be = saleNotFound.count === 1 ? 'is' : 'are';
        sentences.push(`${count.format(saleNotFound.count)} ${verb} no matching sale and ${be} not deducted (${amount(saleNotFound)}).`);
    }

    return sentences.join(' ');
}
