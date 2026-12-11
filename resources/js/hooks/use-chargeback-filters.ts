import type { ChargebackPage } from '@/types/report';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const SEARCH_DELAY_MS = 300;

function load(search: string, page: number) {
    const params = {
        ...(search && { chargeback_search: search }),
        ...(page > 1 && { chargeback_page: page }),
    };

    router.get(window.location.pathname, params, {
        only: ['chargebacks'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

export function useChargebackFilters({ search: appliedSearch, page, pageCount, total }: ChargebackPage) {
    const [search, setSearch] = useState(appliedSearch);
    const timer = useRef<number>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const searchFor = (value: string) => {
        setSearch(value);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => load(value.trim(), 1), SEARCH_DELAY_MS);
    };

    const setPage = (nextPage: number) => load(appliedSearch, nextPage);

    return { search, searchFor, pagination: { page, pageCount, total, setPage } };
}
