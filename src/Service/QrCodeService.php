<?php

// Genera y recupera imágenes QR de los códigos de activos.

declare(strict_types=1);

namespace HelpDesk\Service;

use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

final class QrCodeService
{
    public function __construct(private readonly string $directory)
    {
    }

    public function generate(string $code): string
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }

        $result = (new PngWriter())->write(new QrCode(
            data: $code,
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 360,
            margin: 12,
        ));
        $result->saveToFile($this->path($code));

        return $result->getDataUri();
    }

    public function dataUri(string $code): ?string
    {
        $path = $this->path($code);
        if (!is_file($path)) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($path));
    }

    public function remove(string $code): void
    {
        $path = $this->path($code);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function path(string $code): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . preg_replace('/[^A-Z0-9-]/', '', strtoupper($code)) . '.png';
    }
}
