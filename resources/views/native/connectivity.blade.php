<column class="w-full h-full gap-4 p-6 bg-zinc-50">

    <text class="text-2xl font-extrabold text-zinc-900">Connectivity</text>
    <text class="text-xs text-zinc-500">
        Status comes from Network::status(); the changes below arrive as NetworkStatusChanged events.
    </text>

    <divider />

    <column class="w-full gap-1 rounded-xl bg-white p-4">
        <text class="text-base font-bold {{ $online ? 'text-emerald-700' : 'text-red-700' }}">
            {{ $online ? 'Online' : 'Offline' }}
        </text>
        <text class="text-sm text-zinc-600">Network type: {{ $type }}</text>
        <text class="text-sm text-zinc-600">
            {{ $metered ? 'Metered: this data costs the user money' : 'Not metered' }}
        </text>
    </column>

    <row class="w-full gap-2">
        <button size="sm" @press="refresh">Re-read status</button>
        <button variant="secondary" size="sm" @press="armWhenOnline">Arm whenOnline()</button>
    </row>

    <button variant="ghost" size="sm" @press="goToUpdater">← Back to updates</button>

    <text class="text-xs text-zinc-500">
        {{ $whenOnlineArmed ? 'whenOnline() is armed: it should fire once when the connection returns.' : 'whenOnline() is idle.' }}
    </text>

    <divider />

    <text class="text-base font-bold text-zinc-900">Event log</text>

    @if ($log === [])
        <text class="text-sm text-zinc-500">
            Nothing yet. Turn airplane mode on and off to see the event arrive.
        </text>
    @else
        <column class="w-full gap-1">
            @foreach ($log as $line)
                <text class="text-xs text-zinc-700">{{ $line }}</text>
            @endforeach
        </column>
    @endif

</column>
