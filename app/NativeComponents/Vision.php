<?php

declare(strict_types=1);

namespace App\NativeComponents;

use HomeSide\Vision\Events\CodeScanned;
use HomeSide\Vision\Events\CodesDetected;
use HomeSide\Vision\Events\RecognitionFailed;
use HomeSide\Vision\Events\ScanCancelled;
use HomeSide\Vision\Events\ScanFailed;
use HomeSide\Vision\Events\TextRecognized;
use HomeSide\Vision\Exceptions\VisionException;
use HomeSide\Vision\Vision as VisionPlugin;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Events\Gallery\MediaSelected;
use Native\Mobile\Facades\Camera;

/**
 * The Vision screen: live scanning, image scanning, OCR and an event log.
 *
 * Every Vision call is fire-and-forget; the results only arrive as native
 * events, which this screen appends to the log with their payload summary so
 * a reviewer can watch the whole contract on a device without a web view.
 */
final class Vision extends NativeComponent
{
    public const string SCAN_ID = 'demo-scan';

    public const string IMAGE_ID = 'demo-image';

    public const string OCR_ID = 'demo-ocr';

    public const string PICKER_IMAGE = 'demo-image-picker';

    public const string PICKER_OCR = 'demo-ocr-picker';

    public string $format = 'qr';

    /** @var list<string> */
    public array $log = [];

    public string $pendingPicker = '';

    public ?string $imagePath = null;

    /** @var list<array{data: string, format: string}> */
    public array $imageCodes = [];

    public string $imageNotice = '';

    public ?string $ocrPath = null;

    public ?string $ocrText = null;

    public int $ocrLineCount = 0;

    public string $ocrNotice = '';

    public function useQrFormat(): void
    {
        $this->format = 'qr';
    }

    public function useEan13Format(): void
    {
        $this->format = 'ean13';
    }

    public function useAllFormats(): void
    {
        $this->format = 'all';
    }

    public function scan(): void
    {
        $scan = VisionPlugin::scan()
            ->formats($this->selectedFormats())
            ->continuous(false)
            ->prompt('Escanea un código QR o de barras')
            ->id(self::SCAN_ID);

        $scan->start();
    }

    public function cancel(): void
    {
        VisionPlugin::cancel(self::SCAN_ID);
    }

    public function pickImageForScan(): void
    {
        $this->pendingPicker = self::PICKER_IMAGE;
        $this->imageNotice = '';

        Camera::pickImages('image', false, 1)->id(self::PICKER_IMAGE)->start();
    }

    public function pickImageForOcr(): void
    {
        $this->pendingPicker = self::PICKER_OCR;
        $this->ocrNotice = '';

        Camera::pickImages('image', false, 1)->id(self::PICKER_OCR)->start();
    }

    /**
     * One listener for both pickers: the correlation id tells which action to
     * run, and the pending picker covers a native event that carries no id.
     *
     * @param  array<int, mixed>  $files
     */
    #[On(MediaSelected::class)]
    public function onMediaSelected(
        bool $success = false,
        array $files = [],
        int $count = 0,
        ?string $error = null,
        bool $cancelled = false,
        ?string $id = null,
    ): void {
        $pickerId = is_string($id) && $id !== '' ? $id : $this->pendingPicker;
        $forOcr = $pickerId === self::PICKER_OCR;

        if (! $success || $cancelled || $files === []) {
            $reason = $cancelled
                ? 'cancelado'
                : (is_string($error) && $error !== '' ? $error : 'sin archivos');

            $this->append(sprintf('%s — MediaSelected: %s', gmdate('H:i:s'), $reason));

            $notice = 'No se eligió ninguna imagen.';

            if ($forOcr) {
                $this->ocrNotice = $notice;
            } else {
                $this->imageNotice = $notice;
            }

            $this->pendingPicker = '';

            return;
        }

        $first = $files[0] ?? null;
        $path = is_array($first) ? ($first['path'] ?? null) : $first;

        if (! is_string($path) || $path === '') {
            $this->append(sprintf('%s — MediaSelected: ruta de imagen no válida', gmdate('H:i:s')));

            $notice = 'No se pudo leer la ruta de la imagen.';

            if ($forOcr) {
                $this->ocrNotice = $notice;
            } else {
                $this->imageNotice = $notice;
            }

            $this->pendingPicker = '';

            return;
        }

        $this->append(sprintf('%s — MediaSelected: %s', gmdate('H:i:s'), basename($path)));
        $this->pendingPicker = '';

        if ($forOcr) {
            $this->ocrPath = $path;
            $this->ocrText = null;
            $this->ocrLineCount = 0;
            $this->ocrNotice = 'Reconociendo texto…';

            try {
                VisionPlugin::recognizeText($path, ['es', 'en'], false, self::OCR_ID);
            } catch (VisionException $e) {
                $this->ocrNotice = $e->getMessage();
                $this->append(sprintf('%s — VisionException: %s', gmdate('H:i:s'), $e->getMessage()));
            }

            return;
        }

        $this->imagePath = $path;
        $this->imageCodes = [];
        $this->imageNotice = 'Buscando códigos…';

        try {
            VisionPlugin::scanImage($path, $this->selectedFormats(), self::IMAGE_ID);
        } catch (VisionException $e) {
            $this->imageNotice = $e->getMessage();
            $this->append(sprintf('%s — VisionException: %s', gmdate('H:i:s'), $e->getMessage()));
        }
    }

    #[On(CodeScanned::class)]
    public function onCodeScanned(string $data, string $format, ?string $id = null): void
    {
        $this->append(sprintf('%s — CodeScanned: %s (%s)', gmdate('H:i:s'), $data, $format));
    }

    #[On(ScanCancelled::class)]
    public function onScanCancelled(?string $id = null): void
    {
        $this->append(sprintf(
            '%s — ScanCancelled%s',
            gmdate('H:i:s'),
            is_string($id) && $id !== '' ? ' ('.$id.')' : '',
        ));
    }

    #[On(ScanFailed::class)]
    public function onScanFailed(string $reason, ?string $id = null): void
    {
        $this->append(sprintf('%s — ScanFailed: %s', gmdate('H:i:s'), $reason));

        if ($id === self::IMAGE_ID) {
            $this->imageNotice = $reason;
        }
    }

    /**
     * @param  array<int, mixed>  $codes
     */
    #[On(CodesDetected::class)]
    public function onCodesDetected(string $path, array $codes = [], ?string $id = null): void
    {
        $this->imagePath = $path;

        $detected = [];

        foreach ($codes as $code) {
            if (! is_array($code)) {
                continue;
            }

            $detected[] = [
                'data' => (string) ($code['data'] ?? ''),
                'format' => (string) ($code['format'] ?? ''),
            ];
        }

        $this->imageCodes = $detected;

        if ($detected === []) {
            $this->imageNotice = 'sin códigos';
            $summary = 'sin códigos';
        } else {
            $this->imageNotice = sprintf('%d código(s) detectado(s)', count($detected));
            $summary = implode(', ', array_map(
                static fn (array $code): string => $code['data'].' ('.$code['format'].')',
                $detected,
            ));
        }

        $this->append(sprintf('%s — CodesDetected: %s', gmdate('H:i:s'), $summary));
    }

    /**
     * @param  array<int, mixed>  $lines
     */
    #[On(TextRecognized::class)]
    public function onTextRecognized(
        string $path,
        string $text,
        array $lines = [],
        int $width = 0,
        int $height = 0,
        ?string $id = null,
    ): void {
        $this->ocrPath = $path;
        $this->ocrText = $text;
        $this->ocrLineCount = count($lines);
        $this->ocrNotice = $lines === []
            ? 'sin texto reconocido'
            : sprintf('%d línea(s)', count($lines));

        $this->append(sprintf(
            '%s — TextRecognized: %d línea(s) — %dx%d',
            gmdate('H:i:s'),
            count($lines),
            $width,
            $height,
        ));
    }

    #[On(RecognitionFailed::class)]
    public function onRecognitionFailed(string $reason, ?string $id = null): void
    {
        $this->ocrText = null;
        $this->ocrLineCount = 0;
        $this->ocrNotice = $reason;

        $this->append(sprintf('%s — RecognitionFailed: %s', gmdate('H:i:s'), $reason));
    }

    public function clearLog(): void
    {
        $this->log = [];
        $this->pendingPicker = '';
        $this->imagePath = null;
        $this->imageCodes = [];
        $this->imageNotice = '';
        $this->ocrPath = null;
        $this->ocrText = null;
        $this->ocrLineCount = 0;
        $this->ocrNotice = '';
    }

    public function goToUpdater(): void
    {
        $this->navigate('/updater');
    }

    public function goToConnectivity(): void
    {
        $this->navigate('/connectivity');
    }

    public function render(): View
    {
        return view('native.vision');
    }

    /**
     * @return list<string>
     */
    private function selectedFormats(): array
    {
        return match ($this->format) {
            'ean13' => ['ean13'],
            'all' => ['all'],
            default => ['qr'],
        };
    }

    private function append(string $line): void
    {
        array_unshift($this->log, $line);
        $this->log = array_slice($this->log, 0, 20);
    }
}
