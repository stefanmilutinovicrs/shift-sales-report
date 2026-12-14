import { SyncNotice } from '@/components/sync-notice';
import { sync } from '@/test/report';
import { act, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

describe('SyncNotice', () => {
    it('shows how many models are up to date', () => {
        render(<SyncNotice sync={sync({ connectedCreators: 96 })} />);

        expect(screen.getByRole('status')).toHaveTextContent('96 of 96');
        expect(screen.queryByText(/incomplete/)).not.toBeInTheDocument();
    });

    it('warns that the totals are incomplete while models are waiting', () => {
        render(<SyncNotice sync={sync({ connectedCreators: 96, pendingCreatorIds: [1, 2] })} />);

        expect(screen.getByRole('status')).toHaveTextContent('94 of 96');
        expect(screen.getByText('Totals are incomplete')).toBeInTheDocument();
    });

    it('warns when the list of models could not be refreshed', () => {
        const { rerender } = render(<SyncNotice sync={sync({ connectedCreators: 96 })} />);

        expect(screen.queryByText(/list of models/)).not.toBeInTheDocument();

        rerender(<SyncNotice sync={sync({ connectedCreators: 96, modelListFailed: true })} />);

        expect(screen.getByText('The list of models could not be refreshed')).toBeInTheDocument();
    });

    it('says the models were not synced yet instead of 0 of 0', () => {
        render(<SyncNotice sync={sync()} />);

        expect(screen.getByRole('status')).toHaveTextContent('Not synced yet');
        expect(screen.queryByText(/of 0/)).not.toBeInTheDocument();
    });

    it('says the models were not synced yet while every one is still waiting', () => {
        render(<SyncNotice sync={sync({ connectedCreators: 2, pendingCreatorIds: [1, 2] })} />);

        expect(screen.getByRole('status')).toHaveTextContent('Not synced yet');
        expect(screen.queryByText('Totals are incomplete')).not.toBeInTheDocument();
    });

    it('says how long ago every model was synced and keeps counting', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-11T17:12:00Z'));

        render(<SyncNotice sync={sync({ connectedCreators: 96, lastSyncedAt: '2026-12-11T17:00:00Z' })} />);

        expect(screen.getByText('Oldest model sync 12 min ago')).toBeInTheDocument();

        act(() => vi.advanceTimersByTime(60_000));

        expect(screen.getByText('Oldest model sync 13 min ago')).toBeInTheDocument();
        vi.useRealTimers();
    });
});
