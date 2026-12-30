<?php
declare(strict_types=1);

namespace Flow\Members;

use Flow\Core\Settings;
use Flow\Database\Connection;

/** Admin → Beállítások → Regisztráció: ki regisztrálhat, hogyan aktiválódik a fiók, milyen szerepkört kap. */
final class MemberSettings
{
    public const KEY = 'members';
    public const APPROVAL = [
        'auto' => 'Azonnal aktív',
        'email' => 'E-mail cím megerősítése után',
        'admin' => 'Adminisztrátori jóváhagyás után',
        'email_admin' => 'E-mail megerősítés, majd adminisztrátori jóváhagyás',
    ];

    public function __construct(private readonly Settings $settings, private readonly Connection $db) {}

    /** @return array{register:bool,approval:string,role:string,notify:string,redirect:string,terms:string,termsUrl:string} */
    public function get(): array
    {
        $c = json_decode($this->settings->get(self::KEY), true);
        return $this->sanitize(is_array($c) ? $c : []);
    }

    /** @param array<string,mixed> $in */
    public function save(array $in): array
    {
        $c = $this->sanitize($in);
        $this->settings->set(self::KEY, (string)json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $c;
    }

    /** Regisztrációkor kiadható szerepkörök: az adminisztrátor soha. @return array<string,string> */
    public function roles(): array
    {
        $out = [];
        foreach ($this->db->all("SELECT slug, name, permissions FROM roles WHERE slug <> 'admin' ORDER BY id") as $r) {
            $out[(string)$r['slug']] = (string)$r['name'];
        }
        return $out;
    }

    /** Van-e a szerepkörnek admin felület hozzáférése (ilyenkor kötelező a jóváhagyás). */
    public function roleHasAdmin(string $slug): bool
    {
        $p = json_decode((string)$this->db->value('SELECT permissions FROM roles WHERE slug = ?', [$slug]), true);
        return is_array($p) && (in_array('admin.access', $p, true) || in_array('*', $p, true));
    }

    /** @param array<string,mixed> $in */
    private function sanitize(array $in): array
    {
        $roles = $this->roles();
        $role = isset($roles[(string)($in['role'] ?? '')]) ? (string)$in['role'] : (isset($roles['member']) ? 'member' : (string)(array_key_first($roles) ?? 'member'));
        $approval = isset(self::APPROVAL[(string)($in['approval'] ?? '')]) ? (string)$in['approval'] : 'email';
        // admin felületet érő szerepkört csak jóváhagyással lehet kapni
        if ($this->roleHasAdmin($role) && !in_array($approval, ['admin', 'email_admin'], true)) $approval = 'email_admin';
        $emails = [];
        foreach (preg_split('/[\s,;]+/', (string)($in['notify'] ?? '')) ?: [] as $m) {
            if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && count($emails) < 5) $emails[] = strtolower($m);
        }
        $url = static fn(string $u): string => preg_match('#^(/[A-Za-z0-9/_.~%-]*|https://[A-Za-z0-9.-]+(/[A-Za-z0-9/_.~%?=&-]*)?)$#', trim($u)) ? trim($u) : '';
        return [
            'register' => !empty($in['register']),
            'approval' => $approval,
            'role' => $role,
            'notify' => implode(', ', $emails),
            'redirect' => $url((string)($in['redirect'] ?? '')) ?: '/',
            'terms' => mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)($in['terms'] ?? ''))), 0, 300),
            'termsUrl' => $url((string)($in['termsUrl'] ?? '')),
        ];
    }
}
