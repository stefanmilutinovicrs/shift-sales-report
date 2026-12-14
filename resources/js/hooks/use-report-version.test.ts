import { RELOADED_PROPS, VERSION_CHECK_INTERVAL_MS, VERSION_URL, useReportVersion } from '@/hooks/use-report-version';
import { router } from '@inertiajs/react';
import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));

let visibility: DocumentVisibilityState = 'visible';
const fetchMock = vi.fn();

const serverVersion = (version: string) =>
    fetchMock.mockResolvedValue(new Response(JSON.stringify({ version }), { status: 200 }));

const setVisibility = async (state: DocumentVisibilityState) => {
    visibility = state;
    await act(async () => {
        document.dispatchEvent(new Event('visibilitychange'));
    });
};

const waitOneInterval = () =>
    act(async () => {
        await vi.advanceTimersByTimeAsync(VERSION_CHECK_INTERVAL_MS);
    });

describe('useReportVersion', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        visibility = 'visible';
        vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility);
        vi.stubGlobal('fetch', fetchMock);
        serverVersion('v1');
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        fetchMock.mockReset();
        vi.mocked(router.reload).mockClear();
    });

    it('asks for the version once a minute and does not reload while it is the same', async () => {
        renderHook(() => useReportVersion('v1'));

        expect(fetchMock).not.toHaveBeenCalled();

        await waitOneInterval();
        await waitOneInterval();

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(fetchMock).toHaveBeenCalledWith(VERSION_URL, expect.anything());
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('reloads the report once when the version changes', async () => {
        renderHook(() => useReportVersion('v1'));
        serverVersion('v2');

        await waitOneInterval();
        await waitOneInterval();

        expect(router.reload).toHaveBeenCalledTimes(1);
        expect(router.reload).toHaveBeenCalledWith({ only: RELOADED_PROPS });
    });

    it('takes the version of the reloaded page as the new one', async () => {
        const { rerender } = renderHook(({ version }) => useReportVersion(version), { initialProps: { version: 'v1' } });
        rerender({ version: 'v2' });
        serverVersion('v2');

        await waitOneInterval();

        expect(router.reload).not.toHaveBeenCalled();
    });

    it('does not ask while the tab is hidden', async () => {
        renderHook(() => useReportVersion('v1'));
        await setVisibility('hidden');

        await waitOneInterval();
        await waitOneInterval();

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('asks right away when the user comes back to the tab', async () => {
        renderHook(() => useReportVersion('v1'));
        await setVisibility('hidden');
        serverVersion('v2');

        await setVisibility('visible');

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(router.reload).toHaveBeenCalledTimes(1);
    });

    it('keeps the page as it is when the version cannot be read', async () => {
        renderHook(() => useReportVersion('v1'));
        fetchMock.mockRejectedValueOnce(new TypeError('offline')).mockResolvedValueOnce(new Response('', { status: 500 }));

        await waitOneInterval();
        await waitOneInterval();

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(router.reload).not.toHaveBeenCalled();
    });

    it('stops asking once the page is gone', async () => {
        const { unmount } = renderHook(() => useReportVersion('v1'));
        unmount();

        await waitOneInterval();
        await setVisibility('visible');

        expect(fetchMock).not.toHaveBeenCalled();
    });
});
