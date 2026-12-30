<?php
declare(strict_types=1);

namespace Flow\Theme;

use Flow\Content\BlockSchema;
use Flow\Content\PartRepository;
use Flow\Core\Settings;
use Flow\Database\Connection;
use Flow\Menu\MenuManager;

/**
 * Témaválasztáskor a fejléc és a lábléc (Elrendezés) a téma szerint áll össze: a „Téma fejléc” / „Téma lábléc” elem
 * kerül bele, így a szerkesztőben a téma stílusa látszik és szerkeszthető. Ha a részben már ilyen elem van, csak az
 * elrendezése áll vissza „a téma szerint”-re (a beírt adatok megmaradnak); különben az előző tartalom mentésre kerül,
 * és az Elrendezés oldalon visszaállítható.
 */
final class ThemeParts
{
    public const TYPES = ['header' => 'themeheader', 'footer' => 'themefooter'];
    public const BACKUP_KEY = 'theme_parts_backup';
    /** A téma által létrehozott oldalsáv azonosítója. */
    public const SIDEBAR_KEY = 'theme_sidebar';
    /** A téma mintaadatai, amelyeket a weboldalba tett (minta-menük és -név): ha nem módosították, a következő téma cseréli őket. */
    public const SAMPLES_KEY = 'theme_samples';

    public function __construct(private readonly Connection $db, private readonly Settings $settings) {}

    /**
     * A fejléc és a lábléc a téma szerint, rendes elemekből (ThemeLayouts). A témaválasztás előtti saját fejléc és lábléc
     * mentésre kerül (ha a rész már a téma szerint készült, a korábbi mentés marad meg), az Elrendezésben visszaállítható.
     * A fejléc / lábléc helyre állított menü a téma menüstílusát kapja.
     * @param array<string,mixed> $tokens a kiválasztott téma értékei
     */
    public function apply(array $tokens): void
    {
        $old = $this->backup();
        $backup = [];
        // ami a weboldalon még nincs megadva (elérhetőségek, gomb, logó, menü), az a téma mintaadataiból jön – így a fejléc
        // és a lábléc ugyanúgy néz ki, mint a téma előnézete; utólag elemenként átírható
        $profile = ThemeProfiles::get((string)($tokens['profile'] ?? 'altalanos'));
        $sample = ThemeChrome::cleanInfo($profile);
        $info = (new ThemeManager($this->settings))->info();
        foreach ($info as $k => $v) if ($v === '' && $k !== 'btnUrl') $info[$k] = $sample[$k] ?? '';
        $samples = json_decode((string)$this->settings->get(self::SAMPLES_KEY, '{}'), true);
        $samples = is_array($samples) ? $samples : [];
        $samples['menus'] = $this->sampleMenus($profile, is_array($samples['menus'] ?? null) ? $samples['menus'] : []);
        $siteName = trim((string)$this->settings->get('site_name', ''));
        $brand = $siteName === '' || $siteName === 'FlowCMS' ? (string)$profile['brand'] : '';
        $oldBrand = (string)($samples['brand'] ?? '');
        $samples['brand'] = $brand;
        $this->settings->set(self::SAMPLES_KEY, json_encode($samples, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $btnUrl = $this->db->value("SELECT slug FROM content WHERE type = 'page' AND slug = 'kapcsolat' AND status = 'published'") !== null ? '/kapcsolat' : '/';
        $now = time();
        foreach ($this->db->all("SELECT id, kind, blocks, style FROM parts WHERE kind IN ('header', 'footer') ORDER BY id") as $p) {
            $kind = (string)$p['kind'];
            $blocks = json_decode((string)$p['blocks'], true) ?: [];
            $style = PartRepository::sanitizeStyle(json_decode((string)$p['style'], true));
            $legacy = self::legacy($blocks);
            $id = (string)$p['id'];
            if (($legacy !== null || $style['tlayout'] !== '') && isset($old[$id])) $backup[$id] = $old[$id];
            elseif ($legacy === null) $backup[$id] = ['blocks' => (string)$p['blocks'], 'style' => (string)$p['style']];
            // a 0.55-ös „Téma fejléc / lábléc” elem beírt adatai elsőbbséget kapnak
            $partInfo = $info;
            $logo = ThemeChrome::findLogo($blocks);
            if ($legacy !== null) {
                foreach (ThemeChrome::INFO as $k => $_) if (is_string($legacy[$k] ?? null) && trim($legacy[$k]) !== '') $partInfo[$k] = $legacy[$k];
                $partInfo = ThemeChrome::cleanInfo($partInfo);
                if (($legacy['logo'] ?? '') !== '' || ($legacy['logoText'] ?? '') !== '') {
                    $logo = ['image' => (string)$legacy['logo'], 'text' => (string)$legacy['logoText'], 'showText' => ($legacy['logo'] ?? '') === '' || empty($legacy['noName'])];
                }
            }
            // logó: a meglévő; ha nincs képe, a téma kezdőbetűs jelvényével (és ha a weboldalnak nincs saját neve, a minta-névvel)
            // az előző téma minta-neve helyett az újé (ha nem írták át)
            if ($logo !== null && $oldBrand !== '' && trim((string)($logo['text'] ?? '')) === $oldBrand) $logo['text'] = $brand;
            if ($logo === null || ($logo['image'] ?? '') === '') {
                $logo = ['image' => '', 'text' => trim((string)($logo['text'] ?? '')) !== '' ? (string)$logo['text'] : $brand, 'showText' => true, 'mark' => true];
            }
            $new = $kind === 'header' ? ThemeLayouts::header($tokens, $partInfo, $logo, $btnUrl) : ThemeLayouts::footer($tokens, $partInfo, $logo, $btnUrl);
            $layout = $kind === 'header' ? ThemeChrome::headerLayout($tokens) : ThemeChrome::footerLayout($tokens);
            $st = ['padding' => 'none', 'width' => 'full', 'tlayout' => $layout] + $style;
            foreach (array_keys(PartRepository::STYLE_VARS) as $k) $st[$k] = ''; // a színek a témából jönnek
            $st['height'] = 'auto';
            if ($kind === 'header') $st['sticky'] = ThemeChrome::stickyLayout($layout);
            $this->db->run('UPDATE parts SET blocks = ?, style = ?, updated_at = ? WHERE id = ?', [
                json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                json_encode(PartRepository::sanitizeStyle($st), JSON_THROW_ON_ERROR), $now, (int)$p['id'],
            ]);
        }
        $this->settings->set(self::BACKUP_KEY, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->themeMenus();
        $this->sidebar($tokens, $info, $btnUrl);
    }

    /**
     * Oldalsávos téma: a „Téma oldalsáv” rész (ha nincs, létrejön) a téma elemeivel, minden oldalon a kezdőlap kivételével.
     * Oldalsáv nélküli témánál a téma oldalsávja kikapcsol (megmarad, oldalanként bekapcsolható). A saját oldalsávokhoz nem nyúl.
     */
    private function sidebar(array $tokens, array $info, string $btnUrl): void
    {
        $side = (string)($tokens['sidebar'] ?? 'none');
        $id = (int)$this->settings->get(self::SIDEBAR_KEY, '0');
        $part = $id > 0 ? (new PartRepository($this->db))->find($id) : null;
        if ($part !== null && $part['kind'] !== 'sidebar') $part = null;
        if ($side !== 'left' && $side !== 'right') {
            if ($part !== null) {
                $st = $part['style'];
                $st['show'] = 'manual';
                $this->db->run('UPDATE parts SET style = ?, updated_at = ? WHERE id = ?', [json_encode(PartRepository::sanitizeStyle($st), JSON_THROW_ON_ERROR), time(), $part['id']]);
            }
            return;
        }
        if ($part === null) {
            $id = (new PartRepository($this->db))->createSidebar('Téma oldalsáv');
            $this->settings->set(self::SIDEBAR_KEY, (string)$id);
        }
        $home = $this->db->value("SELECT id FROM content WHERE type = 'page' AND slug = 'kezdolap' ORDER BY id LIMIT 1");
        $sb = in_array($tokens['sbStyle'] ?? '', ['card', 'line', 'plain'], true) ? (string)$tokens['sbStyle'] : 'card';
        $style = PartRepository::sanitizeStyle([
            'show' => 'except', 'pages' => $home !== null ? [(int)$home] : [], 'side' => $side, 'tlayout' => $sb,
            'padding' => $sb === 'card' ? 'm' : 'none', 'size' => 'm', 'mTop' => 32, 'mBottom' => 24, 'gap' => 48,
        ]);
        $this->db->run('UPDATE parts SET blocks = ?, style = ?, updated_at = ? WHERE id = ?', [
            json_encode(ThemeLayouts::sidebar($tokens, $info, null, $btnUrl), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            json_encode($style, JSON_THROW_ON_ERROR), time(), $id,
        ]);
    }

    /**
     * Ha a fejléc / lábléc helyre nincs menü állítva, vagy üres, a téma minta-menüje jön létre (mint az előnézetben);
     * a menüpontok a Menük oldalon átnevezhetők, oldalakhoz köthetők.
     */
    private function sampleMenus(array $profile, array $made): array
    {
        $menus = new MenuManager($this->db);
        $sets = [
            'header' => ['Fő menü', ThemeProfiles::menuItems($profile)],
            'footer' => ['Lábléc menü', MenuManager::sanitize([['label' => 'Adatvédelem', 'type' => 'custom', 'url' => '#adatvedelem'], ['label' => 'Impresszum', 'type' => 'custom', 'url' => '#impresszum'], ['label' => 'Kapcsolat', 'type' => 'custom', 'url' => '#kapcsolat']])],
        ];
        $hash = static fn(array $items): string => md5((string)json_encode(MenuManager::sanitize($items), JSON_UNESCAPED_UNICODE));
        $out = [];
        foreach ($sets as $loc => [$name, $items]) {
            $m = $menus->forLocation($loc);
            // a korábbi téma változatlan minta-menüje cserélhető; a weboldal saját menüje marad
            $ours = $m !== null && isset($made[(string)$m['id']]) && $made[(string)$m['id']] === $hash($m['items']);
            if ($m !== null && $m['items'] && !$ours) continue;
            try {
                $id = $m !== null ? (int)$m['id'] : $menus->create($name);
            } catch (\RuntimeException) {
                continue;
            }
            $style = MenuManager::sanitizeStyle(['theme' => true, 'align' => 'end'] + ($m['style'] ?? []));
            $menus->update($id, $m['name'] ?? $name, $loc, $items, $style);
            $out[(string)$id] = $hash($items);
        }
        return $out;
    }

    /** A fejléc és a lábléc helyre állított menük a téma menüstílusát kapják. */
    private function themeMenus(): void
    {
        foreach ($this->db->all("SELECT id, style FROM menus WHERE location IN ('header', 'footer')") as $m) {
            $st = json_decode((string)$m['style'], true);
            $st = is_array($st) ? $st : [];
            if (($st['theme'] ?? '0') === '1') continue;
            $st['theme'] = '1';
            $this->db->run('UPDATE menus SET style = ? WHERE id = ?', [json_encode($st, JSON_THROW_ON_ERROR), (int)$m['id']]);
        }
    }

    /** A 0.55-ös „Téma fejléc / lábléc” elem adatai, ha a rész ilyet tartalmaz. @return array<string,mixed>|null */
    private static function legacy(array $blocks): ?array
    {
        foreach ($blocks as $b) {
            if (is_array($b) && in_array($b['type'] ?? '', self::TYPES, true)) return is_array($b['data'] ?? null) ? $b['data'] : [];
        }
        return null;
    }

    /**
     * Egyszeri átállás: ha eddig a téma fejléce látszott (0.54), vagy a 0.55-ös „Téma fejléc” elem van a fejlécben,
     * a fejléc és a lábléc a téma szerint, elemenként áll össze.
     */
    public static function migrate(Connection $db): void
    {
        $settings = new Settings($db);
        $tm = new ThemeManager($settings);
        $v = $tm->partsVersion();
        if ($v >= 2) return;
        $header = (new PartRepository($db))->get('header', '');
        $legacy = $header !== null && self::legacy($header['blocks']) !== null;
        if ($legacy || ($v === 0 && $tm->chromeEnabled())) (new self($db, $settings))->apply($tm->tokensFor());
        $tm->markPartsMigrated();
    }

    /** Az előző (témaválasztás előtti) fejléc és lábléc visszaállítása. */
    public function restore(): bool
    {
        $backup = $this->backup();
        if (!$backup) return false;
        foreach ($backup as $id => $b) {
            $this->db->run("UPDATE parts SET blocks = ?, style = ?, updated_at = ? WHERE id = ? AND kind IN ('header', 'footer')", [(string)$b['blocks'], (string)$b['style'], time(), (int)$id]);
        }
        $this->settings->set(self::BACKUP_KEY, '{}');
        return true;
    }

    public function hasBackup(): bool
    {
        return $this->backup() !== [];
    }

    /** A fejléc a téma szerint készült-e (téma-elrendezés stílusa vagy a régi téma-elem). */
    public function usesTheme(): bool
    {
        $p = (new PartRepository($this->db))->get('header', '');
        return $p !== null && ($p['style']['tlayout'] !== '' || self::legacy($p['blocks']) !== null);
    }

    /** @param array<mixed> $blocks */
    public static function has(array $blocks, string $type): bool
    {
        foreach ($blocks as $b) if (is_array($b) && ($b['type'] ?? '') === $type) return true;
        return false;
    }

    /** @return array<string,array{blocks:string,style:string}> */
    private function backup(): array
    {
        $raw = json_decode((string)$this->settings->get(self::BACKUP_KEY, '{}'), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $id => $b) {
            if (is_array($b) && is_string($b['blocks'] ?? null) && is_string($b['style'] ?? null) && ctype_digit((string)$id)) $out[(string)$id] = $b;
        }
        return $out;
    }
}
