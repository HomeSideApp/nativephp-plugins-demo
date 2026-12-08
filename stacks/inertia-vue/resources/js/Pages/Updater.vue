<script setup>
import { ref } from 'vue';
import { Download, Install, Status } from '../../../../../vendor/homeside/nativephp-apk-updater/resources/js/index.js';
import { Listen } from '../../../../../vendor/homeside/nativephp-network/resources/js/index.js';

const url = 'https://example.test/app.apk';
const downloadId = ref(null);
const progress = ref(0);
const message = ref('No download yet.');

async function check() {
    const result = await Download(url, { fileName: 'demo.apk', title: 'Plugins demo' });

    if (result.error) {
        message.value = result.message;

        return;
    }

    downloadId.value = result.id;
    message.value = `Download enqueued as #${result.id}`;
}

async function poll() {
    if (downloadId.value === null) {
        return;
    }

    const result = await Status(downloadId.value);

    if (result.error) {
        message.value = result.message;

        return;
    }

    progress.value = Number(result.progress ?? 0);
    message.value = `${result.status} (${progress.value}%)`;
}

async function install() {
    if (downloadId.value === null) {
        return;
    }

    const result = await Install(downloadId.value);

    message.value = result.error
        ? result.message
        : 'The system installer was opened.';
}

async function listen() {
    const status = await Listen();

    message.value = `Network is ${status.online ? 'online' : 'offline'}.`;
}
</script>

<template>
    <main>
        <h1>APK updater</h1>
        <p>{{ message }}</p>

        <button type="button" @click="check">Check for updates</button>
        <button type="button" @click="poll">Refresh progress</button>
        <button type="button" @click="install">Install</button>
        <button type="button" @click="listen">Listen for connectivity</button>
    </main>
</template>
