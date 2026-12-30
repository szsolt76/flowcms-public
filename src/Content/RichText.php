<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Security\Escaper;

/**
 * Formázott szöveg (bekezdés, idézet) szigorú tisztítója, külső függőség (DOM) nélkül.
 *
 * Engedett jelölés: <b> <strong> <i> <em> <u> <s> <code> <br> és <a href="…">.
 * Minden más tag eldobásra kerül (a szövege megmarad), attribútum csak a link href-je lehet,
 * és az is csak http(s), mailto, tel vagy relatív cím. A szöveg mindig újra escape-elődik,
 * a lezáratlan tagek lezárásra, a pár nélküli záró tagek eldobásra kerülnek.
 */
final class RichText
{
    private const SIMPLE = ['b' => 'b', 'strong' => 'b', 'i' => 'i', 'em' => 'i', 'u' => 'u', 's' => 's', 'strike' => 's', 'del' => 's', 'code' => 'code'];
    private const MAX_DEPTH = 20;
    /** Beszúrt kép: csak saját feltöltés vagy https cím; méret és igazítás osztályokkal (a CSP nem enged inline stílust). */
    public const IMG_URL = '#^(/uploads/[A-Za-z0-9/._-]+|/assets/themes/minta/[a-z0-9-]+\.svg|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/._~%+=&-]*)?)$#';
    public const IMG_SIZES = ['auto', 'xs', 's', 'm', 'l', 'full'];
    public const IMG_ALIGNS = ['inline', 'left', 'center', 'right'];

    public static function sanitize(string $html): string
    {
        $parts = preg_split('#(<[^<>]*>)#', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $stack = [];
        foreach ($parts as $part) {
            if ($part[0] !== '<' || !preg_match('#^<(/?)([a-z]+)\b([^>]*)>$#i', $part, $m)) {
                // Szöveg: entitások feloldása, majd egységes escape (nincs dupla escape, nincs nyers <)
                $out .= Escaper::html(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                continue;
            }
            [$closing, $name, $attrs] = [$m[1] === '/', strtolower($m[2]), $m[3]];

            if ($name === 'br') {
                $out .= '<br>';
                continue;
            }
            if ($name === 'img') {
                if (!$closing) $out .= self::img($attrs);
                continue;
            }
            $tag = self::SIMPLE[$name] ?? ($name === 'a' ? 'a' : null);
            if ($tag === null) continue; // nem engedett tag: eldobjuk

            if ($closing) {
                $pos = array_search($tag, array_reverse($stack, true), true);
                if ($pos === false) continue; // pár nélküli záró tag
                while (count($stack) > $pos) {
                    $out .= '</' . array_pop($stack) . '>';
                }
                continue;
            }
            if (count($stack) >= self::MAX_DEPTH || ($tag === 'a' && in_array('a', $stack, true))) continue;
            if ($tag === 'a') {
                $href = preg_match('#\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $attrs, $h) ? ($h[1] !== '' ? $h[1] : ($h[2] ?? '')) : '';
                $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rel = preg_match('#^https?://#i', trim($href)) ? ' rel="noopener"' : '';
                $out .= '<a href="' . Escaper::url($href) . '"' . $rel . '>';
            } else {
                $out .= "<{$tag}>";
            }
            $stack[] = $tag;
        }
        while ($stack) {
            $out .= '</' . array_pop($stack) . '>';
        }
        return $out;
    }

    /** Egy kép tag újraépítése az engedett attribútumokból; érvénytelen forrásnál üres. */
    private static function img(string $attrs): string
    {
        $get = static function (string $name) use ($attrs): string {
            if (!preg_match('#\b' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $attrs, $m)) return '';
            return html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $src = trim($get('src'));
        if (strlen($src) > 2000 || !preg_match(self::IMG_URL, $src)) return '';
        $size = 'auto'; $align = 'inline';
        foreach (preg_split('/\s+/', $get('class')) ?: [] as $c) {
            if (str_starts_with($c, 'ri-') && in_array(substr($c, 3), self::IMG_SIZES, true)) $size = substr($c, 3);
            if (str_starts_with($c, 'ri-') && in_array(substr($c, 3), self::IMG_ALIGNS, true)) $align = substr($c, 3);
        }
        $alt = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]/u', '', $get('alt'))), 0, 300);
        return '<img src="' . Escaper::attr($src) . '" alt="' . Escaper::attr($alt) . "\" class=\"ri ri-{$size} ri-{$align}\" loading=\"lazy\" decoding=\"async\">";
    }
}
