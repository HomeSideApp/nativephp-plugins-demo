import { useState } from 'react';

import { Download, Install, Status } from '../../../../../vendor/homeside/nativephp-apk-updater/resources/js/index.js';
import { Listen } from '../../../../../vendor/homeside/nativephp-network/resources/js/index.js';

const url = 'https://example.test/app.apk';

export default function Updater() {
    const [downloadId, setDownloadId] = useState<string | null>(null);
    const [message, setMessage] = useState('No download yet.');

    async function check() {
        const result = await Download(url, { fileName: 'demo.apk', title: 'Plugins demo' });

        if (result.error) {
            setMessage(result.message);

            return;
        }

        setDownloadId(result.id);
        setMessage(`Download enqueued as #${result.id}`);
    }

    async function poll() {
        if (downloadId === null) {
            return;
        }

        const result = await Status(downloadId);

        if (result.error) {
            setMessage(result.message);

            return;
        }

        setMessage(`${result.status} (${Number(result.progress ?? 0)}%)`);
    }

    async function install() {
        if (downloadId === null) {
            return;
        }

        const result = await Install(downloadId);

        setMessage(result.error ? result.message : 'The system installer was opened.');
    }

    async function listen() {
        const status = await Listen();

        setMessage(`Network is ${status.online ? 'online' : 'offline'}.`);
    }

    return (
        <main>
            <h1>APK updater</h1>
            <p>{message}</p>

            <button type="button" onClick={check}>Check for updates</button>
            <button type="button" onClick={poll}>Refresh progress</button>
            <button type="button" onClick={install}>Install</button>
            <button type="button" onClick={listen}>Listen for connectivity</button>
        </main>
    );
}
