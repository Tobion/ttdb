<?php

declare(strict_types=1);

namespace App\Domain\Print;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;

/**
 * A QR code as an SVG data URI for the src of an image.
 */
final class QrCodeImage
{
    public static function dataUri(string $content): string
    {
        return (string) new QRCode([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => false,
            'drawLightModules' => false,
            'connectPaths' => true,
            'svgUseFillAttributes' => true,
        ])->render($content);
    }
}
