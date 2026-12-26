<column class="w-full h-full bg-zinc-50">
    <native:scroll-view class="w-full flex-1">
        <column class="w-full gap-4 p-6">

            <text class="text-2xl font-extrabold text-zinc-900">Vision</text>
            <text class="text-xs text-zinc-500">
                Escáner de códigos, lectura de imágenes y OCR sin conexión (ML Kit en Android, AVFoundation/Vision en iOS).
            </text>

            <divider />

            <text class="text-base font-bold text-zinc-900">Escanear en vivo</text>
            <text class="text-xs text-zinc-500">
                Vision::scan() abre la cámara y entrega cada lectura como CodeScanned.
            </text>

            <row class="w-full gap-2">
                <button
                    variant="{{ $format === 'qr' ? 'primary' : 'secondary' }}"
                    size="sm"
                    @press="useQrFormat"
                >QR</button>
                <button
                    variant="{{ $format === 'ean13' ? 'primary' : 'secondary' }}"
                    size="sm"
                    @press="useEan13Format"
                >EAN-13</button>
                <button
                    variant="{{ $format === 'all' ? 'primary' : 'secondary' }}"
                    size="sm"
                    @press="useAllFormats"
                >All</button>
            </row>

            <row class="w-full gap-2">
                <button size="sm" @press="scan">Escanear</button>
                <button variant="secondary" size="sm" @press="cancel">Cancelar</button>
            </row>

            <divider />

            <text class="text-base font-bold text-zinc-900">Escanear imagen</text>
            <text class="text-xs text-zinc-500">
                Vision::scanImage() analiza una foto de la galería y responde con CodesDetected.
            </text>

            <button variant="secondary" size="sm" @press="pickImageForScan">Elegir imagen para escanear</button>

            @if ($imageNotice !== '')
                <text class="text-sm text-zinc-700">{{ $imageNotice }}</text>
            @endif

            @if ($imageCodes !== [])
                <column class="w-full gap-1 rounded-xl bg-white p-4">
                    @foreach ($imageCodes as $code)
                        <text class="text-sm text-zinc-800">{{ $code['data'] }} ({{ $code['format'] }})</text>
                    @endforeach
                </column>
            @endif

            <divider />

            <text class="text-base font-bold text-zinc-900">OCR</text>
            <text class="text-xs text-zinc-500">
                Vision::recognizeText() extrae texto de una foto y responde con TextRecognized.
            </text>

            <button variant="secondary" size="sm" @press="pickImageForOcr">Elegir imagen para OCR</button>

            @if ($ocrNotice !== '')
                <text class="text-sm text-zinc-700">{{ $ocrNotice }}</text>
            @endif

            @if ($ocrText !== null)
                <column class="w-full gap-1 rounded-xl bg-white p-4">
                    <text class="text-xs text-zinc-500">{{ $ocrLineCount }} línea(s) reconocida(s)</text>
                    <text class="text-sm text-zinc-800">{{ $ocrText }}</text>
                </column>
            @endif

            <divider />

            <row class="w-full gap-2">
                <text class="text-base font-bold text-zinc-900">Registro de eventos</text>
                <button variant="ghost" size="sm" @press="clearLog">Limpiar</button>
            </row>

            @if ($log === [])
                <text class="text-sm text-zinc-500">
                    Todavía no hay eventos. Lanza un escaneo o elige una imagen.
                </text>
            @else
                <column class="w-full gap-1">
                    @foreach ($log as $line)
                        <text class="text-xs text-zinc-700">{{ $line }}</text>
                    @endforeach
                </column>
            @endif

            <row class="w-full gap-2">
                <button variant="ghost" size="sm" @press="goToUpdater">← Back to updates</button>
                <button variant="ghost" size="sm" @press="goToConnectivity">Connectivity →</button>
            </row>

        </column>
    </native:scroll-view>
</column>
