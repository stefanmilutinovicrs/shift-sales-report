import { useState } from 'react';

export const PAGE_SIZE = 10;

export interface PaginationState {
    page: number;
    pageCount: number;
    total: number;
    setPage: (page: number) => void;
}

export function usePagination<Row>(rows: Row[]) {
    const [requestedPage, setPage] = useState(1);
    const pageCount = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    const page = Math.min(requestedPage, pageCount);
    const pagination: PaginationState = { page, pageCount, total: rows.length, setPage };

    return { pageRows: rows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE), pagination };
}
