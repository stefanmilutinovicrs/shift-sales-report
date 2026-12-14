import type { SyncStatus } from '@/types/report';

export function SyncNotice({ sync }: { sync: SyncStatus }) {
    const pending = sync.pendingCreatorIds.length;

    return (
        <div role="status">
            <h2 className="text-sm text-muted">Models synced</h2>
            <p className={`text-4xl font-semibold ${pending > 0 ? 'text-warning' : ''}`}>
                {sync.connectedCreators - pending} of {sync.connectedCreators}
            </p>
            {pending > 0 && <p className="text-sm text-warning">Totals are incomplete</p>}
            {sync.modelListFailed && (
                <p className="text-sm text-warning">The list of models could not be refreshed</p>
            )}
        </div>
    );
}
