<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Security\Session;
use Flow\Users\Permissions;
use Flow\Users\RoleRepository;
use Flow\Users\UserRepository;

/** Admin → Felhasználók, Szerepkörök és a saját profil. */
final class UserController
{
    private UserRepository $users;
    private RoleRepository $roles;

    public function __construct(private readonly App $app, private readonly string $admin)
    {
        $this->users = new UserRepository($app->db());
        $this->roles = new RoleRepository($app->db());
    }

    // ---- felhasználók ----

    public function index(Request $r): Response
    {
        $q = mb_substr(trim((string)$r->query('q', '')), 0, 100);
        $role = (string)$r->query('role', '');
        $status = (string)$r->query('status', '');
        return $this->page('admin-users', [
            'users' => $this->users->all($q, $role, isset(UserRepository::STATUSES[$status]) ? $status : ''),
            'statusFilter' => $status,
            'pending' => (int)$this->app->db()->value("SELECT COUNT(*) FROM users WHERE status = 'pending'"),
            'roles' => $this->roles->options(),
            'assignable' => $this->assignableRoles(),
            'q' => $q, 'roleFilter' => $role,
            'statuses' => UserRepository::STATUSES,
            'canRoles' => (bool)$this->app->user()?->isAdmin(),
        ]);
    }

    public function create(Request $r): Response
    {
        $role = (string)$r->input('role', 'member');
        try {
            if (!isset($this->assignableRoles()[$role])) throw new \InvalidArgumentException('Ezt a szerepkört nem adhatod ki.');
            $id = $this->users->create((string)$r->input('name', ''), (string)$r->input('email', ''), (string)$r->input('password', ''), $role);
            $this->flash('success', 'Felhasználó létrehozva.');
            return Response::redirect($this->admin . '/users/edit/' . $id);
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
            return Response::redirect($this->admin . '/users');
        }
    }

    public function edit(Request $r, array $a): Response
    {
        $user = $this->users->find((int)$a['id']);
        if (!$user) return Response::html('Nem található', 404);
        if (!$this->canManage($user)) return AuthController::denied($this->app, $this->admin, 'Adminisztrátort csak adminisztrátor szerkeszthet.');
        return $this->page('admin-user-edit', [
            'u' => $user,
            'roles' => $this->assignableRoles(),
            'statuses' => UserRepository::STATUSES,
            'isSelf' => (int)$user['id'] === $this->app->user()?->id,
            'posts' => (int)$this->app->db()->value('SELECT COUNT(*) FROM content WHERE author_id = ?', [(int)$user['id']]),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        $user = $this->users->find($id);
        if (!$user) return Response::html('Nem található', 404);
        if (!$this->canManage($user)) return AuthController::denied($this->app, $this->admin, 'Adminisztrátort csak adminisztrátor szerkeszthet.');
        $role = (string)$r->input('role', (string)$user['role']);
        $status = (string)$r->input('status', 'active');
        $isSelf = $id === $this->app->user()?->id;
        try {
            if ($role !== $user['role'] && !isset($this->assignableRoles()[$role])) throw new \InvalidArgumentException('Ezt a szerepkört nem adhatod ki.');
            // saját magát nem zárhatja ki senki
            if ($isSelf && ($status !== 'active' || $role !== $user['role'])) throw new \InvalidArgumentException('A saját szerepköröd és állapotod nem módosíthatod.');
            $this->users->update($id, (string)$r->input('name', ''), (string)$r->input('email', ''), $role, $status, (string)$r->input('password', ''));
            $this->flash('success', 'Mentve.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/users/edit/' . $id);
    }

    public function delete(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        $user = $this->users->find($id);
        try {
            if (!$user) throw new \InvalidArgumentException('A felhasználó nem található.');
            if (!$this->canManage($user)) throw new \InvalidArgumentException('Adminisztrátort csak adminisztrátor törölhet.');
            if ($id === $this->app->user()?->id) throw new \InvalidArgumentException('Saját magadat nem törölheted.');
            $this->users->delete($id);
            $this->flash('success', '„' . $user['name'] . '” törölve. A tartalmai megmaradtak.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/users');
    }

    // ---- saját profil ----

    public function profile(Request $r): Response
    {
        $me = $this->app->user();
        return $this->page('admin-profile', [
            'u' => $this->users->find((int)$me?->id),
            'roleName' => $me?->roleName,
        ]);
    }

    public function saveProfile(Request $r): Response
    {
        $me = $this->app->user();
        if ($me === null) return Response::redirect($this->admin . '/login');
        try {
            $email = (string)$r->input('email', '');
            $new = (string)$r->input('new_password', '');
            $changingSensitive = $new !== '' || mb_strtolower(trim($email)) !== $me->email;
            // e-mail- vagy jelszócseréhez a jelenlegi jelszó is kell
            if ($changingSensitive && !$this->users->verifyPassword($me->id, (string)$r->input('current_password', ''))) {
                throw new \InvalidArgumentException('Az e-mail cím vagy a jelszó módosításához add meg a jelenlegi jelszavad.');
            }
            if ($new !== '' && $new !== (string)$r->input('new_password_confirm', '')) {
                throw new \InvalidArgumentException('A két új jelszó nem egyezik.');
            }
            $this->users->updateProfile($me->id, (string)$r->input('name', ''), $email);
            if ($new !== '') {
                $this->users->setPassword($me->id, $new);
                Session::regenerate();
            }
            $this->flash('success', $new !== '' ? 'Profil és jelszó mentve.' : 'Profil mentve.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/profile');
    }

    // ---- szerepkörök ----

    public function roles(Request $r): Response
    {
        return $this->page('admin-roles', ['roles' => $this->roles->all()]);
    }

    public function createRole(Request $r): Response
    {
        try {
            $id = $this->roles->create((string)$r->input('name', ''), ((string)$r->input('copy', '')) ?: null);
            $this->flash('success', 'Szerepkör létrehozva: állítsd be a jogosultságait.');
            return Response::redirect($this->admin . '/roles/edit/' . $id);
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
            return Response::redirect($this->admin . '/roles');
        }
    }

    public function editRole(Request $r, array $a): Response
    {
        $role = $this->roles->find((int)$a['id']);
        if (!$role) return Response::html('Nem található', 404);
        $catalog = [];
        $pro = \Flow\Core\Pro::module() !== null;
        foreach (Permissions::MENU as $key => [$label, $path, $perms]) {
            $catalog[] = ['key' => $key, 'label' => $label, 'perms' => $perms, 'off' => !$pro && in_array($key, Permissions::PAID, true)];
        }
        return $this->page('admin-role-edit', [
            'role' => $role,
            'permissions' => $pro ? Permissions::ALL : array_diff_key(Permissions::ALL, array_flip(Permissions::PRO)),
            'modes' => Permissions::MODES,
            'menuCatalog' => $catalog,
            'extraJs' => ['/assets/roles.js'],
        ]);
    }

    public function saveRole(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        try {
            $menu = json_decode((string)$r->input('menu', '{}'), true, 8);
            $this->roles->update($id, (string)$r->input('name', ''), $r->inputList('permissions'), $menu);
            $this->flash('success', 'Szerepkör mentve.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/roles/edit/' . $id);
    }

    public function deleteRole(Request $r): Response
    {
        try {
            $this->roles->delete((int)$r->input('id', '0'));
            $this->flash('success', 'Szerepkör törölve.');
        } catch (\InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());
        }
        return Response::redirect($this->admin . '/roles');
    }

    // ---- regisztráció (látogatói fiókok) ----

    public function members(Request $r): Response
    {
        $m = new \Flow\Members\MemberSettings(new \Flow\Core\Settings($this->app->db()), $this->app->db());
        $roles = $m->roles();
        $withAdmin = array_values(array_filter(array_keys($roles), $m->roleHasAdmin(...)));
        return $this->page('admin-members', ['cfg' => $m->get(), 'roles' => $roles, 'adminRoles' => $withAdmin,
            'approvals' => \Flow\Members\MemberSettings::APPROVAL, 'mailCfg' => \Flow\Mail\Mailer::config(new \Flow\Core\Settings($this->app->db()))]);
    }

    public function saveMembers(Request $r): Response
    {
        $m = new \Flow\Members\MemberSettings(new \Flow\Core\Settings($this->app->db()), $this->app->db());
        $want = (string)$r->input('approval', '');
        $cfg = $m->save([
            'register' => $r->input('register') === '1', 'approval' => $want, 'role' => (string)$r->input('role', ''),
            'notify' => (string)$r->input('notify', ''), 'redirect' => (string)$r->input('redirect', ''),
            'terms' => (string)$r->input('terms', ''), 'termsUrl' => (string)$r->input('termsUrl', ''),
        ]);
        (new \Flow\Content\StaticCache($this->app->root . '/public/static'))->flush();
        $this->flash('success', $cfg['approval'] !== $want
            ? 'Mentve. A kiválasztott szerepkör eléri az admin felületet, ezért a regisztrációkat adminisztrátornak kell jóváhagynia.'
            : 'A regisztrációs beállítások mentve.');
        return Response::redirect($this->admin . '/members');
    }

    public function approve(Request $r): Response
    {
        $id = (int)$r->input('id', '0');
        $user = $this->users->find($id);
        if (!$user || !$this->canManage($user)) return Response::redirect($this->admin . '/users');
        try {
            (new \Flow\Http\Controllers\AccountController($this->app, $this->admin))->service()->approve($id);
            $this->flash('success', $user['name'] . ' fiókja jóváhagyva, értesítést kapott e-mailben.');
        } catch (\Flow\Members\AccountException $e) {
            $this->flash('error', 'A fiók aktív, de az értesítő levél nem ment el: ' . $e->getMessage());
        }
        $back = (string)$r->input('back', '');
        return Response::redirect($this->admin . ($back === 'edit' ? '/users/edit/' . $id : '/users?status=pending'));
    }

    // ---- segédek ----

    /** Nem adminisztrátor felhasználókezelő nem adhat ki admin szerepkört. @return array<string,string> */
    private function assignableRoles(): array
    {
        $all = $this->roles->options();
        return $this->app->user()?->isAdmin() ? $all : array_diff_key($all, ['admin' => 1]);
    }

    /** @param array<string,mixed> $user */
    private function canManage(array $user): bool
    {
        return $user['role'] !== 'admin' || (bool)$this->app->user()?->isAdmin();
    }

    /** @param array<string,mixed> $data */
    private function page(string $template, array $data): Response
    {
        $data += [
            'admin'   => $this->admin,
            'user'    => ['name' => $this->app->user()?->name],
            'flash'   => Session::get('flash'),
            'version' => App::version(),
        ];
        Session::forget('flash');
        return Response::html($this->app->view()->render($template, $data));
    }

    private function flash(string $kind, string $msg): void
    {
        Session::set('flash', ['kind' => $kind, 'msg' => $msg]);
    }
}
