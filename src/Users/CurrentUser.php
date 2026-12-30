<?php
declare(strict_types=1);

namespace Flow\Users;

/** A bejelentkezett felhasználó a szerepkörével, jogosultságaival és admin menüjével. */
final class CurrentUser
{
    /**
     * @param list<string> $permissions
     * @param array{mode:string,home:string,items:list<array<string,string>>} $menu
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly string $role,
        public readonly string $roleName,
        public readonly array $permissions,
        public readonly array $menu,
        public readonly array $prefs = [],
    ) {}

    /** Az admin felület színsémája. */
    public function scheme(): string
    {
        return (string)($this->prefs['scheme'] ?? 'light');
    }

    public function isAdmin(): bool
    {
        return in_array('*', $this->permissions, true);
    }

    public function can(string ...$any): bool
    {
        if ($this->isAdmin()) return true;
        if ($any === []) return true;
        foreach ($any as $p) {
            if (in_array($p, $this->permissions, true)) return true;
        }
        return false;
    }

    /** Elérhető-e egy admin menüpont ennek a felhasználónak. */
    public function canMenu(string $key): bool
    {
        if ($key === 'link') return true;
        $def = Permissions::MENU[$key] ?? null;
        if ($def === null || !$this->can(...$def[2])) return false;
        return !in_array($key, Permissions::PAID, true) || (str_starts_with($key, 'shop-') ? \Flow\Licence\Gate::paidOrGrace() : \Flow\Licence\Gate::paid());
    }

    /**
     * A felhasználó admin menüje kész hivatkozásokkal, almenükkel.
     * Csoport: a href az első elérhető almenüponté; üres csoport nem jelenik meg,
     * egyetlen elemű automatikus csoport helyett maga az elem látszik.
     * @return list<array{key:string,label:string,href:string,external:bool,icon:string,children:list<array<string,mixed>>}>
     */
    public function nav(string $admin): array
    {
        if ($this->menu['mode'] === 'none') return [];
        $out = [];
        if ($this->menu['mode'] !== 'custom') {
            foreach (Permissions::AUTO as $key) {
                if ($key[0] !== '@') {
                    if ($this->canMenu($key)) $out[] = $this->node($admin, $key, '');
                    continue;
                }
                [$label, $icon, $items] = Permissions::GROUPS[substr($key, 1)];
                $kids = [];
                foreach ($items as $k => $short) {
                    if ($this->canMenu($k)) $kids[] = $this->node($admin, $k, $short);
                }
                if (count($kids) === 1) {
                    $out[] = $this->node($admin, (string)$kids[0]['key'], '');
                } elseif ($kids) {
                    $out[] = ['key' => $key, 'label' => $label, 'href' => $kids[0]['href'], 'external' => false, 'icon' => $icon, 'children' => $kids];
                }
            }
            return $out;
        }
        foreach ($this->menu['items'] as $it) {
            $key = (string)$it['key'];
            if ($key === 'group') {
                $node = ['key' => 'group', 'label' => (string)$it['label'], 'href' => '', 'external' => false, 'icon' => Permissions::ICONS['group'], 'children' => []];
            } elseif (!$this->canMenu($key)) {
                continue;
            } elseif ($key === 'link') {
                $href = (string)$it['url'];
                $node = ['key' => 'link', 'label' => (string)$it['label'], 'href' => $href, 'external' => str_starts_with($href, 'https://'),
                    'icon' => Permissions::ICONS['link'], 'children' => []];
            } else {
                $node = $this->node($admin, $key, (string)($it['label'] ?? ''));
            }
            if (!empty($it['sub']) && $out !== [] && $key !== 'group') {
                $out[count($out) - 1]['children'][] = $node;
            } else {
                $out[] = $node;
            }
        }
        // üres egyedi csoport kimarad; a csoport az első gyermekére mutat
        $res = [];
        foreach ($out as $n) {
            if ($n['key'] === 'group') {
                if (!$n['children']) continue;
                $n['href'] = $n['children'][0]['href'];
            }
            $res[] = $n;
        }
        return $res;
    }

    /** @return array{key:string,label:string,href:string,external:bool,icon:string,children:list<array<string,mixed>>} */
    private function node(string $admin, string $key, string $label): array
    {
        [$default, $path] = Permissions::MENU[$key];
        return [
            'key' => $key,
            'label' => $label !== '' ? $label : $default,
            'href' => self::href($admin, $path),
            'external' => $key === 'site',
            'icon' => Permissions::ICONS[$key] ?? 'arrow-right',
            'children' => [],
        ];
    }

    /** Belépés utáni kezdőoldal. */
    public function home(string $admin): string
    {
        $key = $this->menu['home'];
        if (!$this->can('admin.access')) return '/';
        if ($key === 'site') return '/';
        if (!$this->canMenu($key)) {
            $key = $this->can('dashboard') ? 'dashboard' : 'profile';
        }
        return self::href($admin, Permissions::MENU[$key][1]);
    }

    private static function href(string $admin, string $path): string
    {
        return str_starts_with($path, '@') ? substr($path, 1) : $admin . $path;
    }
}
