<?php
declare(strict_types=1);

namespace Flow\Http\Controllers;

use Flow\Core\App;
use Flow\Core\Request;
use Flow\Core\Response;
use Flow\Core\Settings;
use Flow\Members\AccountBlock;
use Flow\Members\AccountException;
use Flow\Members\AccountService;
use Flow\Members\MemberSettings;
use Flow\Security\RateLimiter;
use Flow\Security\Session;
use Flow\Users\UserRepository;

/**
 * Látogatói fiókok a nyilvános oldalon: /_account/* (JSON, a theme.js FlowAccount hívja) és a levelekből
 * nyíló /fiok/* oldalak. A JSON-végpontok védelme ugyanaz, mint az űrlapoké: csak JSON, saját Origin, korlátozás.
 */
final class AccountController
{
    public function __construct(private readonly App $app, private readonly string $admin) {}

    public function startSession(Request $r, bool $onlyIfCookie = false): bool
    {
        $sec = $this->app->config()['security'];
        if ($onlyIfCookie && !Session::hasCookie((string)$sec['session_name'], $r->isSecure())) return false;
        Session::start((string)$sec['session_name'], (int)$sec['session_lifetime'], $r->isSecure());
        return true;
    }

    public function me(Request $r): Response
    {
        $user = null;
        if ($this->startSession($r, true)) {
            $u = $this->app->user();
            if ($u) $user = ['name' => $u->name, 'admin' => $u->can('admin.access') ? $this->admin : null];
        }
        return Response::json(['user' => $user])->withHeader('Cache-Control', 'no-store');
    }

    public function login(Request $r): Response
    {
        if ($bad = $this->guard($r)) return $bad;
        $in = $this->json();
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $sec = $this->app->config()['security'];
        $limiter = new RateLimiter($this->app->db());
        $key = 'login|' . $r->ip() . '|' . $email;
        if ($limiter->tooManyAttempts($key, (int)$sec['login_max_attempts'], (int)$sec['login_window_seconds'])) {
            return $this->fail('Túl sok sikertelen próbálkozás. Próbáld újra később.', 429);
        }
        $err = [];
        if ($email === '') $err['email'] = 'Add meg az e-mail címed.';
        if ((string)($in['password'] ?? '') === '') $err['password'] = 'Add meg a jelszavad.';
        if ($err) return Response::json(['ok' => false, 'error' => 'Kérjük, töltsd ki a mezőket.', 'errors' => $err], 422);
        try {
            $id = $this->service()->authenticate($email, (string)$in['password']);
        } catch (AccountException $e) {
            $limiter->hit($key);
            return $this->fail($e->getMessage(), 422);
        }
        $limiter->clear($key);
        $this->startSession($r);
        Session::regenerate();
        Session::set('user_id', $id);
        $u = (new UserRepository($this->app->db()))->current($id);
        $cfg = $this->members()->get();
        $want = (string)($in['redirect'] ?? '');
        $redirect = preg_match('#^/[A-Za-z0-9/_.~%-]*$#', $want) ? $want : $cfg['redirect'];
        return Response::json(['ok' => true, 'message' => 'Sikeres belépés.', 'redirect' => $redirect,
            'user' => ['name' => $u?->name ?? '', 'admin' => $u?->can('admin.access') ? $this->admin : null]]);
    }

    public function logout(Request $r): Response
    {
        if ($bad = $this->guard($r)) return $bad;
        if ($this->startSession($r, true)) Session::destroy();
        return Response::json(['ok' => true, 'message' => 'Kiléptél.']);
    }

    public function register(Request $r): Response
    {
        if ($bad = $this->guard($r)) return $bad;
        $in = $this->json();
        if (trim((string)($in['_hp'] ?? '')) !== '') return Response::json(['ok' => true, 'message' => 'Köszönjük a regisztrációt!']);
        if ((int)($in['t'] ?? 0) < 2500) return $this->fail('Túl gyors beküldés. Várj egy pillanatot, és próbáld újra.', 429);
        $limiter = new RateLimiter($this->app->db());
        $key = 'register:' . $r->ip();
        if ($limiter->tooManyAttempts($key, 5, 3600)) return $this->fail('Túl sok regisztráció rövid idő alatt. Próbáld újra később.', 429);
        try {
            $res = $this->service()->register($in);
            $limiter->hit($key);
            return Response::json(['ok' => true, 'message' => $res['message'], 'status' => $res['status']]);
        } catch (AccountException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage(), 'errors' => $e->errors], 422);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422);
        }
    }

    public function forgot(Request $r): Response
    {
        if ($bad = $this->guard($r)) return $bad;
        $in = $this->json();
        $email = trim((string)($in['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return Response::json(['ok' => false, 'error' => 'Kérjük, javítsd a jelölt mezőket.', 'errors' => ['email' => 'Adj meg egy érvényes e-mail címet.']], 422);
        $limiter = new RateLimiter($this->app->db());
        $key = 'forgot:' . $r->ip();
        if ($limiter->tooManyAttempts($key, 5, 3600)) return $this->fail('Túl sok kérés rövid idő alatt. Próbáld újra később.', 429);
        $limiter->hit($key);
        return Response::json(['ok' => true, 'message' => $this->service()->forgot($email)]);
    }

    public function reset(Request $r): Response
    {
        if ($bad = $this->guard($r)) return $bad;
        $in = $this->json();
        $limiter = new RateLimiter($this->app->db());
        $key = 'reset:' . $r->ip();
        if ($limiter->tooManyAttempts($key, 10, 3600)) return $this->fail('Túl sok próbálkozás. Próbáld újra később.', 429);
        $limiter->hit($key);
        try {
            $msg = $this->service()->reset((string)($in['token'] ?? ''), (string)($in['password'] ?? ''), (string)($in['password2'] ?? ''));
            return Response::json(['ok' => true, 'message' => $msg, 'redirect' => '']);
        } catch (AccountException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage(), 'errors' => $e->errors], 422);
        }
    }

    /** /fiok/megerosites?t=… (a regisztrációs levél linkje) */
    public function verifyPage(Request $r): Response
    {
        try {
            $msg = $this->service()->verify((string)$r->query('t', ''));
            $body = '<div class="b-acc-page"><h1>E-mail cím megerősítve</h1><p>' . htmlspecialchars($msg) . '</p><p><a class="b-button b-button--primary" href="/">Tovább a kezdőlapra</a></p></div>';
            $code = 200;
        } catch (AccountException $e) {
            $body = '<div class="b-acc-page"><h1>A link nem érvényes</h1><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="/">Vissza a kezdőlapra</a></p></div>';
            $code = 410;
        }
        return $this->htmlPage('Fiók megerősítése', $body, $code);
    }

    /** /fiok/uj-jelszo?t=… (az elfelejtett jelszó levél linkje) */
    public function resetPage(Request $r): Response
    {
        $t = (string)$r->query('t', '');
        if (!$this->service()->resetValid($t)) {
            return $this->htmlPage('Új jelszó', '<div class="b-acc-page"><h1>A link nem érvényes</h1><p>Ez a link érvénytelen vagy lejárt (1 óráig használható). Kérj újat a belépésnél az „Elfelejtetted a jelszavad?” linkkel.</p><p><a href="/">Vissza a kezdőlapra</a></p></div>', 410);
        }
        return $this->htmlPage('Új jelszó', AccountBlock::resetForm($t));
    }

    private function htmlPage(string $title, string $body, int $code = 200): Response
    {
        return Response::html($this->app->renderPage($title, null, '/fiok', 'none', null, '<meta name="robots" content="noindex">', $body), $code)
            ->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function service(): AccountService
    {
        $url = rtrim((string)($this->app->config()['app']['url'] ?? ''), '/');
        $settings = new Settings($this->app->db());
        return new AccountService($this->app->db(), $this->members(), $this->app->mailer(), $url, $settings->get('site_name', 'FlowCMS'), $this->admin);
    }

    private function members(): MemberSettings
    {
        return new MemberSettings(new Settings($this->app->db()), $this->app->db());
    }

    private function guard(Request $r): ?Response
    {
        $host = (string)($r->header('Host') ?? '');
        $origin = (string)($r->header('Origin') ?? '');
        if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== strtolower(explode(':', $host)[0])) return $this->fail('Érvénytelen kérés.', 403);
        if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) return $this->fail('Érvénytelen kérés.', 415);
        return null;
    }

    /** @return array<string,mixed> */
    private function json(): array
    {
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        return is_array($in) ? $in : [];
    }

    private function fail(string $msg, int $status): Response
    {
        return Response::json(['ok' => false, 'error' => $msg], $status)->withHeader('Cache-Control', 'no-store');
    }
}
