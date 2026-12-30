<?php
declare(strict_types=1);

namespace Flow\I18n\Mt;

use Flow\Fonts\FontManager;

/** Kis HTTPS-kliens a fordító szolgáltatásokhoz (tanúsítvány-ellenőrzéssel). */
final class Http
{
    /** Tesztekhez: a valódi hálózat helyett hívódik. @var (callable(string,string,array,?string):array{0:int,1:string})|null */
    public static $fake = null;

    /**
     * @param list<string> $headers
     * @return array{0:int,1:string} [HTTP-állapot, törzs]
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (self::$fake !== null) return (self::$fake)($method, $url, $headers, $body);
        if (!function_exists('curl_init')) throw new TranslateError('A PHP curl bővítménye nincs telepítve a szerveren.');
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
            CURLOPT_USERAGENT => 'FlowCMS-Translator', CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        curl_setopt_array($ch, $opts);
        if (($ca = FontManager::caBundle()) !== null) curl_setopt($ch, CURLOPT_CAINFO, $ca);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($resp === false) throw new TranslateError('A fordító szolgáltatás nem érhető el: ' . $err);
        return [$code, (string)$resp];
    }
}
