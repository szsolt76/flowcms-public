<?php
declare(strict_types=1);

namespace Flow\Users;

/**
 * Felhasználónkénti admin beállítások: színséma és a vezérlőpult elrendezése.
 * Minden bejövő érték innen kerül a tárolóba, tisztítva.
 */
final class AdminPrefs
{
    /** séma => [címke, [oldalsáv, háttér, kiemelő, felület]] (a választó mintáihoz) */
    public const SCHEMES = [
        'light'    => ['Világos', ['#ffffff', '#f5f6fa', '#5b5bd6', '#ffffff']],
        'graphite' => ['Grafit', ['#1c1f26', '#f4f5f7', '#3f6fd8', '#ffffff']],
        'ocean'    => ['Óceán', ['#0c3b4a', '#f1f6f8', '#0e7f90', '#ffffff']],
        'forest'   => ['Erdő', ['#163828', '#f3f6f2', '#2c7f50', '#ffffff']],
        'sunset'   => ['Alkony', ['#3b1d2e', '#faf5f2', '#cf4a46', '#ffffff']],
        'dark'     => ['Sötét', ['#14161c', '#0f1115', '#8b8cf6', '#1a1d24']],
        'midnight' => ['Éjfél', ['#0b1224', '#0a1020', '#4f9cf9', '#121a2e']],
        'auto'     => ['A rendszer szerint (világos / sötét)', ['#ffffff', '#f5f6fa', '#5b5bd6', '#1a1d24']],
    ];

    public const SIZES = [1 => 'Keskeny', 2 => 'Széles', 3 => 'Teljes szélesség'];
    public const MAX_WIDGETS = 30;

    /** @param mixed $in @return array{scheme:string,dashboard?:list<array<string,mixed>>} */
    public static function sanitize(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $out = ['scheme' => isset(self::SCHEMES[$in['scheme'] ?? '']) ? (string)$in['scheme'] : 'light'];
        if (array_key_exists('favorites', $in) && is_array($in['favorites'])) {
            $fav = array_values(array_unique(array_filter($in['favorites'], static fn($t) => is_string($t) && preg_match('/^[a-z]{2,20}$/', $t))));
            $out['favorites'] = array_slice($fav, 0, 40);
        }
        if (array_key_exists('dashboard', $in) && is_array($in['dashboard'])) {
            $out['dashboard'] = self::sanitizeLayout($in['dashboard']);
        }
        return $out;
    }

    /**
     * Vezérlőpult elemek: [{id, type, size, title?, text?, links?}], ismeretlen típus nélkül.
     * @return list<array<string,mixed>>
     */
    public static function sanitizeLayout(array $list): array
    {
        $out = [];
        $seen = [];
        foreach ($list as $w) {
            if (!is_array($w) || count($out) >= self::MAX_WIDGETS) continue;
            $type = (string)($w['type'] ?? '');
            $def = DashboardWidgets::CATALOG[$type] ?? null;
            if ($def === null) continue;
            if (!$def['multi'] && isset($seen['type:' . $type])) continue;
            $id = preg_match('/^[a-z0-9-]{1,24}$/', (string)($w['id'] ?? '')) ? (string)$w['id'] : $type . '-' . count($out);
            if (isset($seen[$id])) $id .= '-' . count($out);
            $seen[$id] = $seen['type:' . $type] = true;
            $size = (int)($w['size'] ?? $def['size']);
            $item = ['id' => $id, 'type' => $type, 'size' => isset(self::SIZES[$size]) ? $size : $def['size']];
            $title = mb_substr(trim(strip_tags((string)($w['title'] ?? ''))), 0, 80);
            if ($title !== '') $item['title'] = $title;
            if ($type === 'note') {
                $item['text'] = mb_substr(str_replace("\r", '', (string)($w['text'] ?? '')), 0, 3000);
            }
            if ($type === 'links') {
                $links = [];
                foreach (is_array($w['links'] ?? null) ? $w['links'] : [] as $l) {
                    if (!is_array($l) || count($links) >= 20) continue;
                    $label = mb_substr(trim(strip_tags((string)($l['label'] ?? ''))), 0, 80);
                    $url = Permissions::safeUrl((string)($l['url'] ?? ''));
                    if ($url === '') continue;
                    $links[] = ['label' => $label !== '' ? $label : $url, 'url' => $url];
                }
                $item['links'] = $links;
            }
            $out[] = $item;
        }
        return $out;
    }
}
