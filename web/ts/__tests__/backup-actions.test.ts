import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createBackupActions } from '../components/backup-actions';

/**
 * `backup/index/create` answers with JSON rather than redirecting, so the page
 * has to read the answer. The parts worth pinning down are the ones that guard
 * against starting a second backup on top of a running one.
 */
describe('createBackupActions', () => {
    beforeEach(() => {
        vi.unstubAllGlobals();
    });

    const ok = (body: Record<string, unknown>) =>
        vi.fn().mockResolvedValue({ json: () => Promise.resolve(body) });

    it('opens with the chosen type and resets what the last run left behind', () => {
        const a = createBackupActions();
        a.name = 'old';
        a.excludeMedia = true;
        a.error = 'previous failure';

        a.openFor('snapshot', 'System Backup', true);

        expect(a.open).toBe(true);
        expect(a.type).toBe('snapshot');
        expect(a.supportsExcludeMedia).toBe(true);
        expect(a.name).toBe('');
        expect(a.excludeMedia).toBe(false);
        expect(a.error).toBe('');
    });

    it('posts the type, the name and the ticked options', async () => {
        const fetchMock = ok({ redirectUrl: '/admin/backup/' });
        vi.stubGlobal('fetch', fetchMock);
        // jsdom refuses a real navigation; only the assignment matters here.
        const location = { href: '' } as Location;
        vi.stubGlobal('location', location);

        const a = createBackupActions({ createUrl: '/create', formKey: 'k1' });
        a.openFor('snapshot', 'System Backup', true);
        a.name = 'nightly';
        a.maintenanceMode = true;
        a.excludeMedia = true;
        await a.create();

        const body = fetchMock.mock.calls[0]?.[1]?.body as URLSearchParams;
        expect(body.get('form_key')).toBe('k1');
        expect(body.get('type')).toBe('snapshot');
        expect(body.get('backup_name')).toBe('nightly');
        expect(body.get('maintenance_mode')).toBe('1');
        expect(body.get('exclude_media')).toBe('1');
    });

    it('omits the options that were left untouched, rather than sending 0', async () => {
        const fetchMock = ok({ redirectUrl: '/admin/backup/' });
        vi.stubGlobal('fetch', fetchMock);
        vi.stubGlobal('location', { href: '' } as Location);

        const a = createBackupActions({ createUrl: '/create' });
        a.openFor('db', 'Database Backup', false);
        await a.create();

        const body = fetchMock.mock.calls[0]?.[1]?.body as URLSearchParams;
        expect(body.has('maintenance_mode')).toBe(false);
        expect(body.has('exclude_media')).toBe(false);
    });

    /**
     * Exclude-media only exists for a system snapshot. Sending it for a
     * database backup would be a field the controller has no meaning for.
     */
    it('never sends exclude_media for a type that has no such option', async () => {
        const fetchMock = ok({ redirectUrl: '/admin/backup/' });
        vi.stubGlobal('fetch', fetchMock);
        vi.stubGlobal('location', { href: '' } as Location);

        const a = createBackupActions({ createUrl: '/create' });
        a.openFor('db', 'Database Backup', false);
        a.excludeMedia = true;
        await a.create();

        const body = fetchMock.mock.calls[0]?.[1]?.body as URLSearchParams;
        expect(body.has('exclude_media')).toBe(false);
    });

    it('shows the error the controller reports and stays open', async () => {
        vi.stubGlobal('fetch', ok({ error: 'You need more free space to create a backup.' }));

        const a = createBackupActions({ createUrl: '/create' });
        a.openFor('db', 'Database Backup', false);
        await a.create();

        expect(a.error).toBe('You need more free space to create a backup.');
        expect(a.open).toBe(true);
        expect(a.busy).toBe(false);
    });

    it('refuses a second run while one is going, and will not close mid-run', async () => {
        const fetchMock = ok({ redirectUrl: '/admin/backup/' });
        vi.stubGlobal('fetch', fetchMock);
        vi.stubGlobal('location', { href: '' } as Location);

        const a = createBackupActions({ createUrl: '/create' });
        a.openFor('db', 'Database Backup', false);
        a.busy = true;

        a.close();
        expect(a.open).toBe(true);

        await a.create();
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
