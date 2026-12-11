import type { ApiUsage } from '@/types/report';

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
export const formatUsage = ({ requests, credits }: ApiUsage) =>
    `${pluralize(requests, 'API request')}, ${pluralize(credits, 'credit')}`;
