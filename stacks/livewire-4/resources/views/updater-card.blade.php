<div class="updater-card">
    <h1>APK updater</h1>

    <p>
        Network:
        <strong>{{ $online ? 'online' : 'offline' }}</strong>
    </p>

    <p>
        State:
        <strong>{{ $state }}</strong>
        @if ($progress > 0)
            ({{ $progress }}%)
        @endif
    </p>

    <p>{{ $message }}</p>

    <button type="button" wire:click="check">Check for updates</button>

    @if ($downloadId !== null)
        <button type="button" wire:click="poll">Refresh progress</button>
        <button type="button" wire:click="install">Install</button>
    @endif
</div>
