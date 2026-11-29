<?php

namespace App\Membership;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * A QR code as inline SVG, drawn on the server: it prints with the page and
 * needs no script from elsewhere. Navy on white by default, the brand's ink.
 */
final class Qr
{
    public static function svg(string $text, int $size = 240): string
    {
        $style = new RendererStyle($size, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(8, 2, 80)));
        $svg = (new Writer(new ImageRenderer($style, new SvgImageBackEnd)))->writeString($text);

        // Inline in the page: no XML declaration, and it scales with its box.
        return (string) preg_replace(['/^<\?xml[^>]*>\s*/', '/ width="\d+" height="\d+"/'], ['', ' width="100%" height="100%"'], $svg, 1);
    }
}
