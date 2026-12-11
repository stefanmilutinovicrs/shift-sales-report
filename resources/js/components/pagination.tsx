import { PAGE_SIZE, type PaginationState } from '@/hooks/use-pagination';

const BUTTON =
    'cursor-pointer rounded-md border border-line px-3 py-1.5 font-medium disabled:cursor-default disabled:opacity-40';

export function Pagination({ label, pagination }: { label: string; pagination: PaginationState }) {
    const { page, pageCount, total, setPage } = pagination;

    if (pageCount === 1) {
        return null;
    }

    return (
        <nav aria-label={label} className="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm">
            <p className="text-muted" aria-live="polite">
                {(page - 1) * PAGE_SIZE + 1}–{Math.min(page * PAGE_SIZE, total)} of {total}
            </p>
            <div className="flex items-center gap-3">
                <button type="button" className={BUTTON} disabled={page === 1} onClick={() => setPage(page - 1)}>
                    Previous
                </button>
                <span className="text-muted">
                    Page {page} of {pageCount}
                </span>
                <button type="button" className={BUTTON} disabled={page === pageCount} onClick={() => setPage(page + 1)}>
                    Next
                </button>
            </div>
        </nav>
    );
}
