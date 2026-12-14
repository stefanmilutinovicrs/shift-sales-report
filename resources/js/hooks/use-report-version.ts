import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

export const VERSION_CHECK_INTERVAL_MS = 60_000;
export const VERSION_URL = '/report/version';
export const RELOADED_PROPS = ['report', 'chargebacks', 'sync', 'version'];

async function latestVersion(): Promise<string | null> {
    const response = await fetch(VERSION_URL, { headers: { Accept: 'application/json' } }).catch(() => null);

    if (!response?.ok) {
        return null;
    }

    const body: unknown = await response.json().catch(() => null);

    return typeof body === 'object' && body !== null && 'version' in body && typeof body.version === 'string'
        ? body.version
        : null;
}

export function useReportVersion(version: string) {
    const knownVersion = useRef(version);

    useEffect(() => {
        knownVersion.current = version;
    }, [version]);

    useEffect(() => {
        let mounted = true;
        let checking = false;

        const check = async () => {
            if (checking || document.visibilityState !== 'visible') {
                return;
            }

            checking = true;
            const latest = await latestVersion();
            checking = false;

            if (mounted && latest !== null && latest !== knownVersion.current) {
                knownVersion.current = latest;
                router.reload({ only: RELOADED_PROPS });
            }
        };

        const checkWhenVisible = () => {
            if (document.visibilityState === 'visible') {
                void check();
            }
        };

        const interval = window.setInterval(() => void check(), VERSION_CHECK_INTERVAL_MS);
        document.addEventListener('visibilitychange', checkWhenVisible);

        return () => {
            mounted = false;
            window.clearInterval(interval);
            document.removeEventListener('visibilitychange', checkWhenVisible);
        };
    }, []);
}
