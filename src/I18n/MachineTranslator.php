<?php
declare(strict_types=1);

namespace Flow\I18n;

use Flow\Content\BlockSchema;
use Flow\Core\Settings;
use Flow\I18n\Mt\DeepL;
use Flow\I18n\Mt\MyMemory;
use Flow\I18n\Mt\Provider;
use Flow\I18n\Mt\TranslateError;
use Flow\Security\Secrets;

/**
 * Gépi fordítás: egy oldal (vagy sablonrész) blokkjainak szövegeit lefordítja, az elrendezés és a beállítások
 * érintetlenek maradnak. Szolgáltató: MyMemory (alapértelmezett, kulcs nélkül) vagy DeepL (saját kulccsal).
 */
final class MachineTranslator
{
    public const KEY = 'translator';
    /** Ezek a szöveges mezők nem fordítandók (webcímek, képek, számértékek, előtag/utótag jelek). */
    private const SKIP = ['src', 'href', 'href1', 'href2', 'image', 'fImage', 'bImage', 'target',
        'v1', 'v2', 'v3', 'v4', 'p1', 'p2', 'p3', 'p4', 's1', 's2', 's3', 's4'];
    /** Típusonként kihagyott mezők (a logó szövege a cégnév). */
    private const SKIP_TYPE = ['logo' => ['text']];

    /** Egy fordítás legfeljebb ennyi karakter (a véletlen kerettúllépés ellen). */
    public const MAX_CHARS = 60_000;

    public function __construct(private readonly Provider $provider) {}

    /** @return array{provider:string,email:string,hasKey:bool} */
    public static function config(Settings $s): array
    {
        $c = json_decode($s->get(self::KEY), true);
        $c = is_array($c) ? $c : [];
        return [
            'provider' => in_array($c['provider'] ?? '', ['mymemory', 'deepl'], true) ? $c['provider'] : 'mymemory',
            'email' => is_string($c['email'] ?? null) && filter_var($c['email'], FILTER_VALIDATE_EMAIL) ? $c['email'] : '',
            'hasKey' => is_string($c['deeplKey'] ?? null) && $c['deeplKey'] !== '',
        ];
    }

    /** Beállítások mentése; üres kulcsmező = a régi kulcs marad, 'clear' = törlés. */
    public static function save(Settings $s, Secrets $secrets, string $provider, string $email, string $key, bool $clearKey): void
    {
        $old = json_decode($s->get(self::KEY), true);
        $old = is_array($old) ? $old : [];
        $email = trim($email);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('Az e-mail cím formátuma nem jó.');
        $key = trim($key);
        if ($key !== '' && !preg_match('/^[A-Za-z0-9-]{20,80}(:fx)?$/', $key)) throw new \InvalidArgumentException('A DeepL kulcs formátuma nem jó.');
        $stored = $clearKey ? '' : ($key !== '' ? $secrets->encrypt($key) : (string)($old['deeplKey'] ?? ''));
        if ($provider === 'deepl' && $stored === '') throw new \InvalidArgumentException('A DeepL használatához add meg a kulcsot.');
        $s->set(self::KEY, (string)json_encode([
            'provider' => $provider === 'deepl' ? 'deepl' : 'mymemory', 'email' => $email, 'deeplKey' => $stored,
        ]));
    }

    /** A beállított szolgáltató. */
    public static function fromSettings(Settings $s, Secrets $secrets): self
    {
        $c = json_decode($s->get(self::KEY), true);
        $c = is_array($c) ? $c : [];
        $cfg = self::config($s);
        if ($cfg['provider'] === 'deepl' && $cfg['hasKey']) {
            try {
                return new self(new DeepL($secrets->decrypt((string)$c['deeplKey'])));
            } catch (\Throwable) {
                throw new TranslateError('A DeepL kulcs nem olvasható vissza (megváltozott a titkosító kulcs?). Add meg újra a fordító beállításainál.');
            }
        }
        return new self(new MyMemory($cfg['email']));
    }

    public function providerName(): string
    {
        return $this->provider->name();
    }

    /**
     * @param list<array<string,mixed>> $blocks tisztított blokkok
     * @return array{title:string,blocks:list<array<string,mixed>>,chars:int}
     */
    public function translate(string $title, array $blocks, string $from, string $to): array
    {
        if ($from === $to) throw new TranslateError('A forrás és a cél nyelve azonos.');
        // 1) a fordítandó szövegek összegyűjtése (hivatkozással a helyükre)
        $slots = [];
        $collect = function (array &$list) use (&$collect, &$slots): void {
            foreach ($list as &$b) {
                $spec = BlockSchema::TYPES[$b['type']] ?? [];
                foreach ($spec as $k => $s) {
                    if (!isset($b['data'][$k]) || in_array($k, self::SKIP, true) || in_array($k, self::SKIP_TYPE[$b['type']] ?? [], true)) continue;
                    $ty = $s[0];
                    if ($ty === 'string' && is_string($b['data'][$k])) {
                        if ($k === 'words') { // soronként egy szó / kifejezés
                            $lines = explode("\n", $b['data'][$k]);
                            $b['data'][$k] = $lines;
                            foreach ($b['data'][$k] as &$line) $slots[] = ['ref' => &$line, 'html' => false];
                            unset($line);
                            $slots[] = ['join' => &$b['data'][$k]];
                        } else {
                            $slots[] = ['ref' => &$b['data'][$k], 'html' => false];
                        }
                    } elseif ($ty === 'rich' && is_string($b['data'][$k])) {
                        $slots[] = ['ref' => &$b['data'][$k], 'html' => true];
                    } elseif ($ty === 'list' && is_array($b['data'][$k])) {
                        foreach ($b['data'][$k] as &$it) if (is_string($it)) $slots[] = ['ref' => &$it, 'html' => true];
                        unset($it);
                    } elseif ($ty === 'grid' && is_array($b['data'][$k])) {
                        foreach ($b['data'][$k] as &$row) { if (is_array($row)) foreach ($row as &$cell) if (is_string($cell)) $slots[] = ['ref' => &$cell, 'html' => true]; unset($cell); }
                        unset($row);
                    }
                }
                if (isset($b['children']) && is_array($b['children'])) {
                    foreach ($b['children'] as &$col) if (is_array($col['children'] ?? null)) $collect($col['children']);
                    unset($col);
                }
            }
            unset($b);
        };
        $collect($blocks);
        $slots[] = ['ref' => &$title, 'html' => false];

        // 2) egyedi szövegdarabok (HTML esetén a címkék közötti szövegek, ha a szolgáltató nem kezel HTML-t)
        $htmlNative = $this->provider instanceof DeepL;
        $plain = []; $html = [];
        foreach ($slots as $s) {
            if (!isset($s['html'])) continue;
            $v = $s['ref'];
            if (!is_string($v) || trim(strip_tags($v)) === '') continue;
            if ($s['html'] && $htmlNative) $html[$v] = true;
            elseif ($s['html']) foreach (self::textRuns($v) as $run) $plain[$run] = true;
            else $plain[$v] = true;
        }
        $chars = array_sum(array_map('mb_strlen', array_keys($plain))) + array_sum(array_map('mb_strlen', array_keys($html)));
        if ($chars > self::MAX_CHARS) throw new TranslateError('Túl sok szöveg egyszerre (' . $chars . ' karakter, legfeljebb ' . self::MAX_CHARS . ').');

        $map = []; $hmap = [];
        if ($plain) {
            $keys = array_map('strval', array_keys($plain));
            $map = array_combine($keys, $this->provider->translate($keys, Languages::code($from), Languages::code($to), false));
        }
        if ($html) {
            $keys = array_map('strval', array_keys($html));
            $hmap = array_combine($keys, $this->provider->translate($keys, Languages::code($from), Languages::code($to), true));
        }

        // 3) visszaírás
        foreach ($slots as &$s) {
            if (isset($s['join'])) { $s['join'] = implode("\n", $s['join']); continue; }
            $v = $s['ref'];
            if (!is_string($v) || trim(strip_tags($v)) === '') continue;
            if (!$s['html']) $s['ref'] = $map[$v] ?? $v;
            elseif ($htmlNative) $s['ref'] = $hmap[$v] ?? $v;
            else $s['ref'] = self::replaceRuns($v, $map);
        }
        unset($s);
        return ['title' => mb_substr(trim($title), 0, 255), 'blocks' => BlockSchema::sanitize($blocks), 'chars' => $chars];
    }

    /** HTML szövegrészei (a címkék közötti, nem üres, entitás-mentesített szövegek). @return list<string> */
    public static function textRuns(string $html): array
    {
        $out = [];
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if ($p[0] === '<') continue;
            $t = trim(html_entity_decode($p, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($t !== '' && preg_match('/\pL/u', $t)) $out[] = $t;
        }
        return $out;
    }

    /** A szövegrészek cseréje a fordításra; a címkék és a szélső szóközök maradnak. @param array<string,string> $map */
    public static function replaceRuns(string $html, array $map): string
    {
        $out = '';
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
            if ($p[0] === '<') { $out .= $p; continue; }
            $dec = html_entity_decode($p, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $t = trim($dec);
            if ($t === '' || !isset($map[$t])) { $out .= $p; continue; }
            preg_match('/^\s*/u', $dec, $lead); preg_match('/\s*$/u', $dec, $trail);
            $out .= htmlspecialchars($lead[0] . $map[$t] . $trail[0], ENT_NOQUOTES, 'UTF-8');
        }
        return $out;
    }
}
