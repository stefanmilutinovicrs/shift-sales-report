import { formatAgo } from '@/lib/format';
import type { SyncStatus } from '@/types/report';
import { useEffect, useState } from 'react';

const CLOCK_TICK_MS = 60_000;

function useNow() {
    const [now, setNow] = useState(Date.now);

    useEffect(() => {
        const interval = window.setInterval(() => setNow(Date.now()), CLOCK_TICK_MS);

        return () => window.clearInterval(interval);
    }, []);

    return now;
}

export function SyncNotice({ sync }: { sync: SyncStatus }) {
    const now = useNow();
    const pending = sync.pendingCreatorIds.length;
    const nothingSynced = pending === sync.connectedCreators;

    return (
        <div role="status">
            <h2 className="text-sm text-muted">Models synced</h2>
            {nothingSynced ? (
                <p className="text-4xl font-semibold">Not synced yet</p>
            ) : (
                <>
                    <p className={`text-4xl font-semibold ${pending > 0 ? 'text-warning' : ''}`}>
                        {sync.connectedCreators - pending} of {sync.connectedCreators}
                    </p>
                    {sync.lastSyncedAt && (
                        <p className="text-sm text-muted">Oldest model sync {formatAgo(sync.lastSyncedAt, now)}</p>
                    )}
                    {pending > 0 && <p className="text-sm text-warning">Totals are incomplete</p>}
                </>
            )}
            {sync.modelListFailed && <p className="text-sm text-warning">The list of models could not be refreshed</p>}
        </div>
    );
}
