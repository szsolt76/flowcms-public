<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;
use Flow\Security\Escaper;

/**
 * Felugró ablakok: blokkokból épített sablonrészek (parts.kind = 'popup'), ugyanazzal az élő szerkesztővel.
 * A megjelenés szabályai a rész stílusának 'popup' kulcsában vannak (lásd SPEC).
 *
 * Mit dönt el a szerver: be van-e kapcsolva, melyik oldalon és nyelven jelenhet meg, lejárt-e már.
 * Mit dönt el a böngésző (popup.js): a kezdő időpontot, a hét napjait és a napi idősávot (a webhely
 * időzónájában), az eszközt, a kiváltó eseményt és a gyakoriságot. Így a statikus gyorsítótárból
 * kiszolgált oldalakon is pontosan a beállított időben jelenik meg.
 */
final class Popups
{
    /** Beállítások: [típus, ...]. Az enum első értéke az alapérték. */
    public const SPEC = [
        'on'       => ['bool', true],
        // elhelyezés és megjelenés
        'pos'      => ['enum', ['center', 'bottom-right', 'bottom-left', 'top-bar', 'bottom-bar', 'side-right', 'side-left', 'full']],
        'width'    => ['int', 240, 1400, 560],
        'anim'     => ['enum', ['zoom', 'fade', 'slide-up', 'slide-down', 'slide-left', 'slide-right', 'none']],
        'backdrop' => ['enum', ['dim', 'blur', 'none']],
        'overlay'  => ['color'],
        'radius'   => ['int', 0, 40, 14],
        'closeBtn' => ['enum', ['in', 'out', 'none']],
        'closeOverlay' => ['bool', true],
        'autoClose' => ['int', 0, 600, 0],
        // mikor nyíljon meg
        'trigger'  => ['enum', ['delay', 'load', 'scroll', 'exit', 'idle', 'click']],
        'delay'    => ['int', 0, 3600, 5],
        'scroll'   => ['int', 1, 100, 50],
        'idle'     => ['int', 5, 3600, 30],
        // időzítés (a webhely időzónájában)
        'from'     => ['datetime'], 'to' => ['datetime'],
        'days'     => ['days'],
        'tFrom'    => ['time'], 'tTo' => ['time'],
        // gyakoriság
        'freq'     => ['enum', ['session', 'always', 'days', 'once']],
        'freqDays' => ['int', 1, 365, 7],
        // hol
        'where'    => ['enum', ['all', 'except', 'only']],
        'pages'    => ['ids'],
        'device'   => ['enum', ['all', 'desktop', 'mobile']],
        'lang'     => ['lang'],
    ];

    public const POS = ['center' => 'Középen', 'bottom-right' => 'Jobbra lent (sarokban)', 'bottom-left' => 'Balra lent (sarokban)',
        'top-bar' => 'Sáv a lap tetején', 'bottom-bar' => 'Sáv a lap alján', 'side-right' => 'Oldalpanel jobbról', 'side-left' => 'Oldalpanel balról', 'full' => 'Teljes képernyő'];
    public const TRIGGERS = ['delay' => 'Késleltetéssel az oldal betöltése után', 'load' => 'Azonnal, az oldal betöltésekor', 'scroll' => 'Görgetéskor (az oldal adott részénél)',
        'exit' => 'Amikor a látogató távozni készül', 'idle' => 'Ha a látogató egy ideig nem csinál semmit', 'click' => 'Csak linkre vagy gombra kattintva'];
    public const FREQ = ['session' => 'Látogatásonként egyszer', 'always' => 'Minden oldalbetöltéskor', 'days' => 'Legfeljebb néhány naponta egyszer', 'once' => 'Csak egyszer (soha többé)'];
    public const DAYS = [1 => 'H', 2 => 'K', 3 => 'Sze', 4 => 'Cs', 5 => 'P', 6 => 'Szo', 7 => 'V'];

    public function __construct(private readonly Connection $db) {}

    /** @return array<string,mixed> */
    public static function sanitize(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        foreach (self::SPEC as $k => $spec) {
            $v = $in[$k] ?? null;
            $out[$k] = match ($spec[0]) {
                'bool'  => $v === null ? $spec[1] : filter_var($v, FILTER_VALIDATE_BOOLEAN),
                'enum'  => is_scalar($v) && in_array((string)$v, $spec[1], true) ? (string)$v : $spec[1][0],
                'int'   => is_numeric($v) ? max($spec[1], min($spec[2], (int)$v)) : $spec[3],
                'color' => is_string($v) && preg_match('/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/i', $v) ? strtolower($v) : '',
                'datetime' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) && (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v) ?: null)?->format('Y-m-d\TH:i') === $v ? $v : '',
                'time'  => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '',
                'days'  => is_array($v) ? array_values(array_unique(array_filter(array_map('intval', array_filter($v, 'is_scalar')), static fn($d) => $d >= 1 && $d <= 7))) : [],
                'ids'   => is_array($v) ? array_values(array_slice(array_unique(array_filter(array_map('intval', array_filter($v, 'is_scalar')), static fn($i) => $i > 0)), 0, 1000)) : [],
                'lang'  => is_string($v) && preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $v) ? $v : '',
            };
        }
        sort($out['days']);
        return $out;
    }

    /** Időbélyeg a webhely időzónájában megadott „ÉÉÉÉ-HH-NNTóó:pp” értékből (null: nincs). */
    public static function ts(string $local, string $tz): ?int
    {
        if ($local === '') return null;
        try {
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, new \DateTimeZone($tz));
        } catch (\Throwable) {
            return null;
        }
        return $dt === false ? null : $dt->getTimestamp();
    }

    /**
     * Állapot az admin listához: on (aktív), off (kikapcsolva), scheduled (később indul), ended (lejárt), empty (nincs tartalma).
     * @param array{blocks:list<mixed>,style:array<string,mixed>} $part
     */
    public static function status(array $part, string $tz, ?int $now = null): string
    {
        $p = self::sanitize($part['style']['popup'] ?? []);
        $now ??= time();
        if (!$p['on']) return 'off';
        if (!$part['blocks']) return 'empty';
        $to = self::ts($p['to'], $tz);
        if ($to !== null && $to <= $now) return 'ended';
        $from = self::ts($p['from'], $tz);
        if ($from !== null && $from > $now) return 'scheduled';
        return 'on';
    }

    /** Megjelenhet-e ezen az oldalon (szerveroldali szűrés). @param array<string,mixed> $p */
    public static function matches(array $p, ?int $contentId, string $lang, string $tz, ?int $now = null): bool
    {
        if (!$p['on']) return false;
        if ($p['lang'] !== '' && $p['lang'] !== $lang) return false;
        $to = self::ts($p['to'], $tz);
        if ($to !== null && $to <= ($now ?? time())) return false;
        $listed = $contentId !== null && in_array($contentId, $p['pages'], true);
        return match ($p['where']) { 'except' => !$listed, 'only' => $listed, default => true };
    }

    /** @return list<array{id:int,name:string,blocks:list<array<string,mixed>>,style:array<string,mixed>,updated:int}> */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->all("SELECT * FROM parts WHERE kind = 'popup' ORDER BY id") as $row) {
            $style = json_decode((string)$row['style'], true) ?: [];
            $out[] = ['id' => (int)$row['id'], 'name' => (string)$row['name'],
                'blocks' => BlockSchema::sanitize(json_decode((string)$row['blocks'], true) ?: []),
                'style' => PartRepository::sanitizeStyle($style), 'updated' => (int)$row['updated_at']];
        }
        return $out;
    }

    /** Be-/kikapcsolás a listából. */
    public function setOn(int $id, bool $on): bool
    {
        $row = $this->db->one("SELECT style FROM parts WHERE id = ? AND kind = 'popup'", [$id]);
        if (!$row) return false;
        $style = PartRepository::sanitizeStyle(json_decode((string)$row['style'], true));
        $style['popup']['on'] = $on;
        $this->db->run('UPDATE parts SET style = ?, updated_at = ? WHERE id = ?', [json_encode($style, JSON_THROW_ON_ERROR), time(), $id]);
        return true;
    }

    /** Másolat (kikapcsolva, hogy ne jelenjen meg rögtön kétszer). */
    public function duplicate(int $id): ?int
    {
        $row = $this->db->one("SELECT * FROM parts WHERE id = ? AND kind = 'popup'", [$id]);
        if (!$row) return null;
        $style = PartRepository::sanitizeStyle(json_decode((string)$row['style'], true));
        $style['popup']['on'] = false;
        $now = time();
        $this->db->run('INSERT INTO parts (kind, name, blocks, style, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            ['popup', mb_substr((string)$row['name'] . ' (másolat)', 0, 120), $row['blocks'], json_encode($style, JSON_THROW_ON_ERROR), $now, $now]);
        return $this->db->lastInsertId();
    }

    /**
     * A nyilvános oldal felugró ablakai (rejtve; a popup.js nyitja meg őket a szabályaik szerint).
     * @return string HTML (üres, ha nincs megjeleníthető)
     */
    public function render(BlockRenderer $renderer, ?int $contentId, string $lang, string $tz, ?int $now = null): string
    {
        $html = '';
        foreach ($this->all() as $part) {
            $p = $part['style']['popup'];
            if (!$part['blocks'] || !self::matches($p, $contentId, $lang, $tz, $now)) continue;
            $inner = $renderer->renderAll($part['blocks']);
            if (trim($inner) === '') continue;
            $html .= self::wrap($part, $p, $inner, $renderer, $tz, false);
        }
        return $html;
    }

    /** Szerkesztő vászna: az ablak nyitva, a tartalma helyén a szerkesztő rajzol (id="content"). @param array<string,mixed> $part */
    public static function canvas(array $part, BlockRenderer $renderer, string $tz): string
    {
        return self::wrap($part, $part['style']['popup'], '', $renderer, $tz, true);
    }

    /** Osztályok a külső elemre (a szerkesztő élőben cseréli őket). @param array<string,mixed> $p */
    public static function classes(array $p): string
    {
        return "flow-popup fp-pos-{$p['pos']} fp-anim-{$p['anim']} fp-bd-{$p['backdrop']} fp-close-{$p['closeBtn']}";
    }

    /** @param array<string,mixed> $part @param array<string,mixed> $p */
    private static function wrap(array $part, array $p, string $inner, BlockRenderer $renderer, string $tz, bool $editing): string
    {
        $id = (int)$part['id'];
        $renderer->addStyle(PartRepository::css($part['style'], $id, 'popup'));
        $vars = "--fp-w:{$p['width']}px;--fp-r:{$p['radius']}px;" . ($p['overlay'] !== '' ? "--fp-ov:{$p['overlay']};" : '');
        $renderer->addStyle("#popup-{$id}{{$vars}}");
        $cfg = [
            'id' => $id, 'trigger' => $p['trigger'], 'delay' => $p['delay'], 'scroll' => $p['scroll'], 'idle' => $p['idle'],
            'from' => ($f = self::ts($p['from'], $tz)) !== null ? $f * 1000 : null, 'to' => ($t = self::ts($p['to'], $tz)) !== null ? $t * 1000 : null,
            'days' => $p['days'], 'tFrom' => $p['tFrom'], 'tTo' => $p['tTo'], 'tz' => $tz,
            'freq' => $p['freq'], 'freqDays' => $p['freqDays'], 'device' => $p['device'],
            'autoClose' => $p['autoClose'], 'closeOverlay' => $p['closeOverlay'],
        ];
        $json = Escaper::attr(json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $name = Escaper::attr((string)$part['name']);
        $close = $p['closeBtn'] !== 'none' ? '<button type="button" class="fp-close" data-popup-close aria-label="Bezárás"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>' : '';
        $boxCls = PartRepository::classes($part['style'], $id, 'popup');
        return '<div class="' . self::classes($p) . ($editing ? ' is-open is-edit' : '') . '" id="popup-' . $id . '"'
            . ($editing ? '' : ' hidden data-popup="' . $json . '"') . ' role="dialog" aria-modal="true" aria-label="' . $name . '">'
            . '<div class="fp-backdrop"' . ($editing ? '' : ' data-popup-backdrop') . '></div>'
            . '<div class="fp-box ' . $boxCls . ($editing ? ' flow-part-edit' : '') . '" data-part="' . $id . '" tabindex="-1">' . $close
            . '<div class="part-inner"' . ($editing ? ' id="content"' : '') . '>' . $inner . '</div></div></div>';
    }
}
