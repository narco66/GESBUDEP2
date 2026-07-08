<?php

namespace App\Support;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

class Qr
{
    /**
     * Génère un QR code en data-URI PNG (base64), embarquable dans un PDF DomPDF.
     * Retourne null si la génération échoue (GD absent, etc.) — l'appelant gère l'absence.
     */
    public static function dataUri(string $data, int $size = 140): ?string
    {
        try {
            $result = (new PngWriter())->write(
                new QrCode(data: $data, size: $size, margin: 8)
            );

            return $result->getDataUri();
        } catch (\Throwable) {
            return null;
        }
    }
}
