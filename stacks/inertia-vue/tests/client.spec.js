/**
 * What the JavaScript client posts to the bridge.
 *
 * The clients are plain ESM, so this runs with no build step: `fetch` is stubbed
 * and the exact request the Inertia page would send is asserted.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { Download, Install, Status } from '../../../vendor/homeside/nativephp-apk-updater/resources/js/index.js';
import { Listen, Status as NetworkStatus } from '../../../vendor/homeside/nativephp-network/resources/js/index.js';

const ENDPOINT = '/_native/api/call';
const HEADERS = { 'Content-Type': 'application/json' };

function stubFetch() {
    const fetch = vi.fn(async () => ({ json: async () => ({}) }));

    vi.stubGlobal('fetch', fetch);

    return fetch;
}

/**
 * The one request the client just made, in the shape it was made.
 */
function request(fetch) {
    const [endpoint, init] = fetch.mock.calls.at(-1);

    return {
        endpoint,
        method: init.method,
        headers: init.headers,
        body: JSON.parse(init.body),
    };
}

describe('the apk-updater JavaScript client', () => {
    let fetch;

    beforeEach(() => {
        fetch = stubFetch();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('Download posts the documented body', async () => {
        const sha256 = 'a'.repeat(64);

        await Download('https://example.test/app.apk', {
            fileName: 'demo.apk',
            sha256,
            title: 'Plugins demo',
        });

        expect(request(fetch)).toEqual({
            endpoint: ENDPOINT,
            method: 'POST',
            headers: HEADERS,
            body: {
                method: 'ApkUpdater.Download',
                params: {
                    url: 'https://example.test/app.apk',
                    file_name: 'demo.apk',
                    sha256,
                    title: 'Plugins demo',
                },
            },
        });
    });

    it('Status posts the download id', async () => {
        await Status(42);

        expect(request(fetch)).toEqual({
            endpoint: ENDPOINT,
            method: 'POST',
            headers: HEADERS,
            body: {
                method: 'ApkUpdater.Status',
                params: { id: '42' },
            },
        });
    });

    it('Install posts the download id', async () => {
        await Install('42');

        expect(request(fetch)).toEqual({
            endpoint: ENDPOINT,
            method: 'POST',
            headers: HEADERS,
            body: {
                method: 'ApkUpdater.Install',
                params: { id: '42' },
            },
        });
    });
});

describe('the network JavaScript client', () => {
    let fetch;

    beforeEach(() => {
        fetch = stubFetch();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('Status posts an empty parameter set', async () => {
        await NetworkStatus();

        expect(request(fetch)).toEqual({
            endpoint: ENDPOINT,
            method: 'POST',
            headers: HEADERS,
            body: {
                method: 'Network.Status',
                params: {},
            },
        });
    });

    it('Listen posts an empty parameter set', async () => {
        await Listen();

        expect(request(fetch)).toEqual({
            endpoint: ENDPOINT,
            method: 'POST',
            headers: HEADERS,
            body: {
                method: 'Network.Listen',
                params: {},
            },
        });
    });
});
