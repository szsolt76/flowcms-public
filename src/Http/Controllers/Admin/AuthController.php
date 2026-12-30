<?php
declare(strict_types=1);

namespace Flow\Http\Controllers\Admin;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Security\Password;
use Flow\Security\RateLimiter;
use Flow\Security\Session;

final class AuthController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    /** Bejelentkezett, aktív, admin hozzáférésű felhasználó kell; a menüjét a sablonok megkapják. */
    public function requireUser(): ?Response
    {
        $user = $this->app->user();
        if ($user === null) {
            // letiltott vagy törölt felhasználó: a munkamenete azonnal megszűnik
            if (Session::get('user_id') !== null) Session::destroy();
            return Response::redirect($this->admin . '/login');
        }
        if (!$user->can('admin.access')) {
            return Response::redirect('/');
        }
        $special = (new \Flow\Content\SpecialPages(new \Flow\Core\Settings($this->app->db()), $this->app->db()))->get();
        \Flow\Core\View::share(['adminNav' => $user->nav($this->admin), 'me' => $user, 'maintenanceOn' => $special['maintenanceOn']]);
        return null;
    }

    /** Belépés + legalább az egyik megadott jogosultság (üres lista: elég a belépés). */
    public function authorize(string ...$any): ?Response
    {
        $resp = $this->requireUser();
        if ($resp !== null) return $resp;
        return $this->app->user()?->can(...$any) ? null : self::denied($this->app, $this->admin);
    }

    public static function denied(App $app, string $admin, string $msg = 'Ehhez a részhez nincs jogosultságod.'): Response
    {
        return Response::html($app->view()->render('admin-message', [
            'admin' => $admin, 'title' => 'Nincs jogosultság', 'message' => $msg,
            'user' => ['name' => $app->user()?->name], 'version' => App::version(),
            'home' => $app->user()?->home($admin) ?? $admin,
        ]), 403);
    }

    private static function takeNotice(): ?string
    {
        $n = Session::get('login_notice');
        Session::forget('login_notice');
        return is_string($n) ? $n : null;
    }

    public function showLogin(Request $r, array $args = [], ?string $error = null): Response
    {
        return Response::html($this->app->view()->render('admin-login', [
            'action' => $this->admin . '/login',
            'error'  => $error,
            'notice' => $error ? null : self::takeNotice(),
        ]), $error ? 422 : 200);
    }

    public function login(Request $r): Response
    {
        $email = mb_strtolower(trim((string)$r->input('email')));
        $pass  = (string)$r->input('password');
        $sec   = $this->app->config()['security'];
        $limiter = new RateLimiter($this->app->db());
        $key = 'login|' . $r->ip() . '|' . $email;

        if ($limiter->tooManyAttempts($key, (int)$sec['login_max_attempts'], (int)$sec['login_window_seconds'])) {
            return $this->showLogin($r, [], 'Túl sok sikertelen próbálkozás. Próbáld újra később.')->withHeader('Retry-After', (string)$sec['login_window_seconds']);
        }

        $user = $this->app->db()->one('SELECT id, password_hash, status FROM users WHERE email = ?', [$email]);
        // Időzítéses felhasználó-felderítés ellen: nem létező felhasználónál is futtatunk hash-ellenőrzést.
        static $dummy = null;
        $dummy ??= Password::hash(bin2hex(random_bytes(16)));
        $ok = Password::verify($pass, (string)($user['password_hash'] ?? $dummy)) && $user !== null;
        if (!$ok) {
            $limiter->hit($key);
            return $this->showLogin($r, [], 'Hibás e-mail cím vagy jelszó.');
        }
        if (Password::needsRehash((string)$user['password_hash'])) {
            $this->app->db()->run('UPDATE users SET password_hash = ? WHERE id = ?', [Password::hash($pass), $user['id']]);
        }
        if ($user['status'] !== 'active') {
            $limiter->hit($key);
            return $this->showLogin($r, [], $user['status'] === 'pending'
                ? 'A fiókod még nincs megerősítve.'
                : 'A fiókod le van tiltva. Fordulj az oldal adminisztrátorához.');
        }
        $limiter->clear($key);
        Session::regenerate();
        Session::set('user_id', (int)$user['id']);
        (new \Flow\Users\UserRepository($this->app->db()))->touchLogin((int)$user['id']);
        // TODO (következő lépés): ha a felhasználónak van TOTP-titka, itt 2FA-lépés következik.
        $me = (new \Flow\Users\UserRepository($this->app->db()))->current((int)$user['id']);
        return Response::redirect($me?->home($this->admin) ?? $this->admin);
    }

    public function logout(Request $r): Response
    {
        Session::destroy();
        return Response::redirect($this->admin . '/login');
    }
}
