<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * The QR code an authenticator app scans, as an inline data URI.
 *
 * Rendered SERVER SIDE and embedded, rather than fetched from a route or drawn by a JavaScript
 * library. Three reasons, in order of how much they matter.
 *
 * The URI contains the TOTP secret. A route that rendered it would be a URL carrying a credential:
 * logged by the web server, kept in browser history, and sent in a Referer header. Embedding keeps
 * it inside the response body of a page that is already behind authentication.
 *
 * A third-party script would have to come from somewhere, and a Content Security Policy worth
 * having does not allow that. This adds no script at all.
 *
 * SVG rather than PNG, so nothing depends on which image extension the install happens to have
 * compiled in, and so the code stays sharp on a phone at any size.
 */
class QrCodeRenderer
{
    public function asDataUri(string $provisioningUri): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            data: $provisioningUri,
            size: 240,
            margin: 8
        ))->build()->getDataUri();
    }
}
