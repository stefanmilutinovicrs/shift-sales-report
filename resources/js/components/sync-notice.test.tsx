import { SyncNotice } from '@/components/sync-notice';
import { sync } from '@/test/report';
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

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
});
