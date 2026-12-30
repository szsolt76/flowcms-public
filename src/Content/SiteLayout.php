<?php
declare(strict_types=1);

namespace Flow\Content;

use Flow\Database\Connection;
use Flow\Menu\MenuManager;
use Flow\Security\Escaper;

/**
 * Az oldal kerete: fejléc, lábléc és (ha az oldal elrendezése kéri) oldalsáv – mind blokkokból.
 * Ugyanazt a BlockRenderert használja, mint a tartalom, így a generált CSS egy helyen gyűlik.
 * Szerkesztéskor a szerkesztett terület üresen, id="content" jelöléssel kerül ki: ebbe rajzol a szerkesztő.
 */
final class SiteLayout
{
    private PartRepository $parts;

    public function __construct(
        private readonly Connection $db,
        private readonly BlockRenderer $blocks,
        private readonly MenuManager $menus,
        private readonly string $siteName,
    ) {
        $this->parts = new PartRepository($db);
        $blocks->siteName = $siteName;
        // mega menü panel: blokkokból épített rész a menüpont legördülőjében (önmagába nem ágyazható)
        $menus->megaPanel = function (int $id): string {
            if (isset($this->megaStack[$id]) || count($this->megaStack) >= 2) return '';
            $part = $this->parts->find($id);
            if (!$part || $part['kind'] !== 'mega') return '';
            $this->megaStack[$id] = true;
            try {
                $inner = $this->blocks->renderAll($part['blocks']);
            } finally {
                unset($this->megaStack[$id]);
            }
            if (trim($inner) === '') return '';
            $this->blocks->addStyle(PartRepository::css($part['style'], $part['id'], 'mega'));
            return $this->placeholders('<div class="site-mega ' . PartRepository::classes($part['style'], $part['id'], 'mega') . '" data-part="' . $part['id'] . '"><div class="part-inner">' . $inner . '</div></div>');
        };
        // Menü blokk: -1 / -2 = a fejléc / lábléc helyre állított menü
        $blocks->register('menu', function (array $d): string {
            $id = (int)($d['menu'] ?? 0);
            [$html, $css] = match (true) {
                $id === -1 => $this->menus->renderLocation('header', $this->path),
                $id === -2 => $this->menus->renderLocation('footer', $this->path),
                $id > 0    => $this->menus->renderById($id, $this->path),
                default    => ['', ''],
            };
            $this->blocks->addStyle($css);
            return $html !== '' ? '<div class="b-menu">' . $html . '</div>' : '';
        });
    }

    private string $path = '';
    /** @var array<int,bool> éppen renderelt mega panelek (önhivatkozás ellen) */
    private array $megaStack = [];

    /**
     * Az oldal elrendezése: '' (az általános oldalsáv-beállítás szerint), 'none' (oldalsáv nélkül),
     * 'left:ID' vagy 'right:ID'. @return array{0:string,1:int}
     */
    public static function parseLayout(string $layout): array
    {
        return preg_match('/^(left|right):(\d{1,10})$/', $layout, $m) ? [$m[1], (int)$m[2]] : ['', 0];
    }

    public static function validLayout(string $layout): string
    {
        if ($layout === 'none') return 'none';
        [$side, $id] = self::parseLayout($layout);
        return $side !== '' ? "{$side}:{$id}" : '';
    }

    /** A megjelenített tartalom azonosítója (az általános oldalsáv „csak ezeken / kivéve” szabályához). */
    public ?int $contentId = null;
    /** A webhely időzónája (a felugró ablakok időzítéséhez). */
    public string $timezone = 'Europe/Budapest';

    /**
     * @param array{kind:string,id?:int}|null $edit szerkesztett terület: content, vagy egy sablonrész
     * @return array<string,mixed> a page.php sablon változói
     */
    public function build(string $path, string $layout, ?array $edit = null): array
    {
        $this->path = $path;
        [$side, $sidebarId] = self::parseLayout($layout);
        $editKind = $edit['kind'] ?? '';
        if ($layout === '' && !in_array($editKind, ['header', 'footer', 'sidebar', 'mega', 'popup'], true)) {
            [$side, $sidebarId] = $this->parts->globalSidebar($this->contentId) ?? ['', 0];
        }
        $editId = (int)($edit['id'] ?? 0);
        if ($editKind === 'sidebar') { $sidebarId = $editId; $side = (string)($this->parts->find($editId)['style']['side'] ?? 'right'); }

        $region = function (?array $part, string $tag, string $kind) use ($editKind, $editId): string {
            if ($part === null) return '';
            $editing = $editKind === $kind && ($kind !== 'sidebar' || $part['id'] === $editId);
            $inner = $editing ? '' : $this->blocks->renderAll($part['blocks']);
            if (!$editing && trim($inner) === '') return '';
            $this->blocks->addStyle(PartRepository::css($part['style'], $part['id'], $kind));
            $cls = 'site-' . $kind . ' ' . PartRepository::classes($part['style'], $part['id'], $kind) . ($editing ? ' flow-part-edit' : '');
            // animáció a belső tartalmon (a háttér és a ragadós viselkedés így nem mozdul); szerkesztéskor minden látszik
            $fx = !$editing && $kind !== 'sidebar' ? PartRepository::animClasses($part['style']) : '';
            $html = "<{$tag} class=\"{$cls}\" data-part=\"{$part['id']}\"><div class=\"part-inner" . ($fx !== '' ? " {$fx}" : '') . '"'
                . ($editing ? ' id="content"' : '') . ">{$inner}</div></{$tag}>";
            return $this->placeholders($html);
        };

        // mega panel szerkesztése: a fejléc alatt, legördülő panelként a tartalom helyén
        $megaCanvas = null;
        if ($editKind === 'mega' && ($mp = $this->parts->find($editId)) && $mp['kind'] === 'mega') {
            $this->blocks->addStyle(PartRepository::css($mp['style'], $mp['id'], 'mega'));
            $megaCanvas = '<div class="mega-canvas"><p class="mega-canvas-note">Így jelenik meg a menüpont alatt lenyíló panel. A menüpontot a Menük oldalon kapcsolhatod hozzá (menüpont → Mega menü).</p>'
                . '<div class="fm-mega-preview"><div class="site-mega ' . PartRepository::classes($mp['style'], $mp['id'], 'mega') . ' flow-part-edit" data-part="' . $mp['id'] . '"><div class="part-inner" id="content"></div></div></div></div>';
        }

        // felugró ablak szerkesztése: nyitott ablakként a minta-oldal fölött
        $popupCanvas = '';
        if ($editKind === 'popup' && ($pp = $this->parts->find($editId)) && $pp['kind'] === 'popup') {
            $popupCanvas = Popups::canvas($pp, $this->blocks, $this->timezone);
        }

        $sidebar = '';
        if ($side !== '') {
            $part = $this->parts->find($sidebarId);
            $sidebar = $part && $part['kind'] === 'sidebar' ? $region($part, 'aside', 'sidebar') : '';
        }
        return [
            'siteName'    => $this->siteName,
            'header'      => $region($this->parts->get('header'), 'header', 'header'),
            'footer'      => $region($this->parts->get('footer'), 'footer', 'footer'),
            'sidebar'     => $sidebar,
            'sidebarSide' => $sidebar !== '' ? $side : '',
            'editContent' => $editKind === 'content' || $editKind === '',
            'megaCanvas'  => $megaCanvas,
            'popups'      => $popupCanvas,
        ];
    }

    /** {ev} és {oldal} helyettesítése a sablonrészekben (pl. „© {ev} {oldal}” a láblécben). */
    private function placeholders(string $html): string
    {
        return strtr($html, ['{ev}' => date('Y'), '{oldal}' => Escaper::html($this->siteName)]);
    }
}
