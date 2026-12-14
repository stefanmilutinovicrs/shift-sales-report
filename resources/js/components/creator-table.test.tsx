import { CreatorTable } from '@/components/creator-table';
import { creator, report, totals } from '@/test/report';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

const modelNames = () =>
    within(screen.getAllByRole('rowgroup')[1]!)
        .queryAllByRole('rowheader')
        .map((cell) => cell.firstChild?.textContent);

describe('CreatorTable', () => {
    const anna = creator(1, 'Anna', totals(1000, 5000));
    const bella = creator(2, 'Bella', totals(3000, 4000));

    it('ranks models by the chosen amount', () => {
        const { rerender } = render(<CreatorTable report={report([anna, bella])} measure="net" pendingCreatorIds={[]} />);

        expect(modelNames()).toEqual(['Bella', 'Anna']);

        rerender(<CreatorTable report={report([anna, bella])} measure="gross" pendingCreatorIds={[]} />);

        expect(modelNames()).toEqual(['Anna', 'Bella']);
    });

    it('shows each shift and the total of a model', () => {
        render(<CreatorTable report={report([bella])} measure="net" pendingCreatorIds={[]} />);

        const row = screen.getByRole('rowheader', { name: /Bella/ }).closest('tr')!;

        expect(within(row).getAllByRole('cell').map((cell) => cell.firstChild?.textContent)).toEqual([
            '$30.00',
            '$0.00',
            '$0.00',
            '$30.00',
        ]);
    });

    it('finds models by part of the name, ignoring case', async () => {
        render(<CreatorTable report={report([anna, bella])} measure="net" pendingCreatorIds={[]} />);

        await userEvent.type(screen.getByRole('searchbox', { name: 'Search models' }), 'BEL');

        expect(modelNames()).toEqual(['Bella']);
    });

    it('says when no model matches', async () => {
        render(<CreatorTable report={report([anna])} measure="net" pendingCreatorIds={[]} />);

        await userEvent.type(screen.getByRole('searchbox'), 'Zoe');

        expect(screen.getByText('No models match "Zoe".')).toBeInTheDocument();
    });

    it('marks disconnected models and models still waiting for a sync', () => {
        render(
            <CreatorTable
                report={report([anna, creator(3, 'Cara', totals(10), false)])}
                measure="net"
                pendingCreatorIds={[anna.id]}
            />,
        );

        expect(screen.getByRole('rowheader', { name: /Anna/ })).toHaveTextContent('Sync pending');
        expect(screen.getByRole('rowheader', { name: /Cara/ })).toHaveTextContent('Disconnected');
    });

    it('shows ten models per page', async () => {
        const creators = Array.from({ length: 12 }, (_, index) => creator(index + 1, `Model ${index + 1}`, totals(1200 - index)));
        render(<CreatorTable report={report(creators)} measure="net" pendingCreatorIds={[]} />);

        expect(modelNames()).toHaveLength(10);
        expect(screen.getByText('1–10 of 12')).toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: 'Next' }));

        expect(modelNames()).toEqual(['Model 11', 'Model 12']);
    });

    it('goes back to the first page after a new search', async () => {
        const creators = Array.from({ length: 12 }, (_, index) => creator(index + 1, `Model ${index + 1}`, totals(1200 - index)));
        render(<CreatorTable report={report(creators)} measure="net" pendingCreatorIds={[]} />);

        await userEvent.click(screen.getByRole('button', { name: 'Next' }));
        await userEvent.type(screen.getByRole('searchbox'), 'Model 1');

        expect(modelNames()).toEqual(['Model 1', 'Model 10', 'Model 11', 'Model 12']);
    });
});
