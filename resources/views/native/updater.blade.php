<column class="w-full h-full gap-4 p-6 bg-zinc-50">

    <text class="text-2xl font-extrabold text-zinc-900">NativePHP plugins demo</text>
    <text class="text-sm text-zinc-500">
        Installed build {{ $currentVersion }} (version code {{ $currentVersionCode }})
    </text>

    <divider />

    <text class="text-base font-bold text-zinc-900">Update channel</text>
    <text class="text-xs text-zinc-500">
        Each channel is a GitHub release carrying an APK and a latest.json manifest.
    </text>

    <row class="w-full gap-2">
        @foreach ($channels as $key => $meta)
            <button
                variant="{{ $key === $currentChannel ? 'primary' : 'secondary' }}"
                size="sm"
                @if ($key === 'dev')
                    @press="useDevChannel"
                @else
                    @press="useStableChannel"
                @endif
            >{{ $meta['label'] }}</button>
        @endforeach
    </row>

    <button variant="ghost" size="sm" @press="check">Check for updates now</button>
    <button variant="secondary" size="sm" @press="goToConnectivity">Connectivity →</button>
    <button variant="secondary" size="sm" @press="goToVision">Vision →</button>

    @if ($state === 'unknown')
        <text class="text-sm text-zinc-500">No check has run yet on this channel.</text>
    @elseif ($state === 'up_to_date')
        <text class="text-sm text-emerald-700">This build is the newest one on the channel.</text>
    @elseif ($state === 'unavailable')
        <text class="text-sm text-amber-700">{{ $message }}</text>
    @elseif ($hasUpdate)
        <column class="w-full gap-1 rounded-xl bg-white p-4">
            <text class="text-base font-bold text-zinc-900">
                Build {{ $latestVersion }} (version code {{ $latestVersionCode }}) is available
            </text>
            @if ($message)
                <text class="text-sm text-zinc-600">{{ $message }}</text>
            @endif
            @if ($notes)
                <text class="text-xs text-zinc-500">{{ $notes }}</text>
            @endif
        </column>

        @if ($downloadId === null)
            <button @press="startDownload">Download the update</button>
        @else
            <text class="text-sm text-zinc-700">
                Download {{ $downloadState ?? 'enqueued' }} — {{ $progress }}%
            </text>
            @if ($downloadState === 'successful')
                <button @press="install">Install the update</button>
            @endif
        @endif
    @endif

    @if ($notice !== '')
        <column class="w-full gap-2 rounded-xl bg-amber-50 p-4">
            <text class="text-sm text-amber-900">{{ $notice }}</text>
            <button variant="secondary" size="sm" @press="openInstallSettings">
                Open "install unknown apps" settings
            </button>
        </column>
    @endif

</column>
