<?php
declare(strict_types=1);

namespace Flow\Security;

use Flow\Core\Response;

/** Biztonsági HTTP-fejlécek, szigorú CSP nonce-szal (inline script csak nonce-szal futhat). */
final class Headers
{
    /** Külső szolgáltatások (pl. hozzájárulás után betöltött analitika) a CSP connect-src / img-src listájához. @var list<string> */
    public static array $extraHosts = [];

    public static function nonce(): string
    {
        static $nonce = null;
        return $nonce ??= base64_encode(random_bytes(18));
    }

    public static function apply(Response $r, bool $https): Response
    {
        $nonce = self::nonce();
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'strict-dynamic'",
            "style-src 'self' 'nonce-{$nonce}'",
            // OpenStreetMap térképcsempék (Térkép elem; csak a látogató kattintása / hozzájárulása után töltődnek)
            trim("img-src 'self' data: blob: https://tile.openstreetmap.org " . implode(' ', self::$extraHosts)),
            "font-src 'self'",
            // A kulcs nélküli Facebook feed a Facebook saját oldal-beépülőjét tölti be iframe-ben
            "frame-src 'self' https://www.facebook.com " . implode(' ', \Flow\Content\EmbedBlock::HOSTS),
            trim("connect-src 'self' " . implode(' ', self::$extraHosts)),
            // a PDF-megtekintő (pdf.js) saját feldolgozó szála
            "worker-src 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            $r->frameSameOrigin ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
        ]);
        $r->withHeader('Content-Security-Policy', $csp)
          ->withHeader('X-Content-Type-Options', 'nosniff')
          ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
          ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
          ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');
        if ($https) {
            $r->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        return $r;
    }
}
