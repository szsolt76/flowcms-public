<?php
declare(strict_types=1);

namespace Flow\Members;

use Flow\Database\Connection;
use Flow\Mail\MailException;
use Flow\Mail\Mailer;
use Flow\Security\Password;
use Flow\Users\UserRepository;

/**
 * A látogatói fiókok üzleti logikája (HTTP nélkül, így tesztelhető): regisztráció, belépés-ellenőrzés,
 * e-mail megerősítés, elfelejtett jelszó, adminisztrátori jóváhagyás. A hibák AccountException-ként jönnek,
 * mezőnkénti üzenettel; a felhasználó létezését sehol nem árulja el (elfelejtett jelszó, regisztráció).
 */
final class AccountService
{
    private UserRepository $users;
    private Tokens $tokens;

    public function __construct(
        private readonly Connection $db,
        private readonly MemberSettings $settings,
        private readonly Mailer $mailer,
        private readonly string $baseUrl,
        private readonly string $siteName,
        private readonly string $adminPath = '/admin',
    ) {
        $this->users = new UserRepository($db);
        $this->tokens = new Tokens($db);
    }

    /**
     * @param array<string,mixed> $in name, email, password, password2, terms
     * @return array{status:string,message:string}
     */
    public function register(array $in): array
    {
        $cfg = $this->settings->get();
        if (!$cfg['register']) throw new AccountException('A regisztráció jelenleg nem engedélyezett.');
        $name = mb_substr(trim(strip_tags((string)($in['name'] ?? ''))), 0, 190);
        $email = mb_strtolower(trim((string)($in['email'] ?? '')));
        $pass = (string)($in['password'] ?? '');
        $err = [];
        if ($name === '') $err['name'] = 'Add meg a neved.';
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Adj meg egy érvényes e-mail címet.';
        if (!Password::isStrongEnough($pass)) $err['password'] = 'A jelszó legalább 12 karakter legyen.';
        elseif (strlen($pass) > 4096) $err['password'] = 'A jelszó túl hosszú.';
        if ($pass !== (string)($in['password2'] ?? '')) $err['password2'] = 'A két jelszó nem egyezik.';
        if ($cfg['terms'] !== '' && empty($in['terms'])) $err['terms'] = 'Ezt el kell fogadnod.';
        if ($err) throw new AccountException('Kérjük, javítsd a jelölt mezőket.', $err);

        $existing = $this->db->one('SELECT id, status, email_verified_at FROM users WHERE email = ?', [$email]);
        if ($existing) {
            // ne áruljuk el, hogy a cím foglalt: a tulajdonosa levelet kap, a látogató ugyanazt az üzenetet látja
            $this->send($email, 'Regisztrációs kísérlet – ' . $this->siteName,
                "Valaki (talán te) ezzel az e-mail címmel próbált regisztrálni a(z) {$this->siteName} oldalon, de ezzel a címmel már van fiók.\n\n"
                . "Ha elfelejtetted a jelszavad, a belépésnél kérhetsz újat.\nHa nem te voltál, ezt a levelet nyugodtan figyelmen kívül hagyhatod.", true);
            return $this->registeredMessage($cfg['approval']);
        }
        $status = $cfg['approval'] === 'auto' ? 'active' : 'pending';
        $id = $this->users->create($name, $email, $pass, $cfg['role'], $status);
        if (in_array($cfg['approval'], ['email', 'email_admin'], true)) {
            $this->sendVerify($id, $email, $name);
        } elseif ($cfg['approval'] === 'admin') {
            $this->notifyAdmins($name, $email, true);
        } else {
            $this->notifyAdmins($name, $email, false);
        }
        return $this->registeredMessage($cfg['approval']);
    }

    /** @return array{status:string,message:string} */
    private function registeredMessage(string $approval): array
    {
        return match ($approval) {
            'auto' => ['status' => 'active', 'message' => 'Sikeres regisztráció! Most már beléphetsz.'],
            'admin' => ['status' => 'pending', 'message' => 'Köszönjük a regisztrációt! A fiókodat egy adminisztrátor hamarosan jóváhagyja, erről e-mailt kapsz.'],
            default => ['status' => 'pending', 'message' => 'Majdnem kész! Küldtünk egy levelet a megadott címre: a benne lévő linkkel erősítsd meg az e-mail címed.'],
        };
    }

    /**
     * Belépési adatok ellenőrzése. @return int a felhasználó azonosítója
     * @throws AccountException hibás adat / nem aktív fiók (a hívó számolja a próbálkozásokat)
     */
    public function authenticate(string $email, string $pass): int
    {
        $email = mb_strtolower(trim($email));
        $u = $this->db->one('SELECT id, password_hash, status, email_verified_at FROM users WHERE email = ?', [$email]);
        static $dummy = null;
        $dummy ??= Password::hash(bin2hex(random_bytes(16)));
        $ok = Password::verify($pass, (string)($u['password_hash'] ?? $dummy)) && $u !== null;
        if (!$ok) throw new AccountException('Hibás e-mail cím vagy jelszó.');
        if (Password::needsRehash((string)$u['password_hash'])) {
            $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [Password::hash($pass), $u['id']]);
        }
        if ($u['status'] === 'pending') {
            $cfg = $this->settings->get();
            $needsMail = in_array($cfg['approval'], ['email', 'email_admin'], true) && $u['email_verified_at'] === null;
            throw new AccountException($needsMail
                ? 'Még nem erősítetted meg az e-mail címed. Nézd meg a postafiókodat (a levélszemét mappát is).'
                : 'A fiókod még jóváhagyásra vár.');
        }
        if ($u['status'] !== 'active') throw new AccountException('A fiókod le van tiltva. Fordulj az oldal üzemeltetőjéhez.');
        $this->users->touchLogin((int)$u['id']);
        return (int)$u['id'];
    }

    /** E-mail megerősítés linkről. @return string üzenet a látogatónak */
    public function verify(string $token): string
    {
        $uid = $this->tokens->consume('verify', $token);
        if ($uid === null) throw new AccountException('Ez a megerősítő link érvénytelen vagy lejárt. Ha még nem tudsz belépni, regisztrálj újra, vagy kérj új jelszót.');
        $u = $this->users->find($uid);
        if (!$u) throw new AccountException('A fiók már nem létezik.');
        $cfg = $this->settings->get();
        $this->db->run('UPDATE users SET email_verified_at = ?, updated_at = ? WHERE id = ?', [time(), time(), $uid]);
        if ($u['status'] === 'pending' && $cfg['approval'] !== 'email_admin') {
            $this->db->run("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
            $this->notifyAdmins((string)$u['name'], (string)$u['email'], false);
            return 'Köszönjük, az e-mail címed megerősítve. Most már beléphetsz.';
        }
        if ($u['status'] === 'pending') {
            $this->notifyAdmins((string)$u['name'], (string)$u['email'], true);
            return 'Köszönjük, az e-mail címed megerősítve. A fiókodat egy adminisztrátor hamarosan jóváhagyja, erről e-mailt kapsz.';
        }
        return 'Az e-mail címed megerősítve.';
    }

    /** Elfelejtett jelszó: ha van ilyen aktív (vagy megerősítésre váró) fiók, levelet küld. A válasz mindig ugyanaz. */
    public function forgot(string $email): string
    {
        $email = mb_strtolower(trim($email));
        $u = filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->db->one('SELECT id, name, status FROM users WHERE email = ?', [$email]) : null;
        if ($u && $u['status'] !== 'disabled') {
            $t = $this->tokens->create((int)$u['id'], 'reset');
            $this->send($email, 'Új jelszó beállítása – ' . $this->siteName,
                'Szia ' . $u['name'] . "!\n\nÚj jelszót kértél a(z) {$this->siteName} oldalon. Ezen a linken állíthatod be (1 óráig érvényes):\n"
                . $this->baseUrl . '/fiok/uj-jelszo?t=' . $t . "\n\nHa nem te kérted, hagyd figyelmen kívül ezt a levelet: a jelszavad nem változik.", true);
        }
        return 'Ha ezzel a címmel van fiók, küldtünk egy levelet a jelszó beállításához. Nézd meg a postafiókodat (a levélszemét mappát is).';
    }

    public function resetValid(string $token): bool
    {
        return $this->tokens->peek('reset', $token) !== null;
    }

    /** Új jelszó a levélben kapott tokennel. A megerősítésre váró e-mail is igazolttá válik (a levelet megkapta). */
    public function reset(string $token, string $pass, string $pass2): string
    {
        $err = [];
        if (!Password::isStrongEnough($pass)) $err['password'] = 'A jelszó legalább 12 karakter legyen.';
        elseif (strlen($pass) > 4096) $err['password'] = 'A jelszó túl hosszú.';
        if ($pass !== $pass2) $err['password2'] = 'A két jelszó nem egyezik.';
        if ($err) throw new AccountException('Kérjük, javítsd a jelölt mezőket.', $err);
        $uid = $this->tokens->consume('reset', $token);
        if ($uid === null) throw new AccountException('Ez a link érvénytelen vagy lejárt. Kérj új levelet a belépésnél.');
        $this->users->setPassword($uid, $pass);
        $u = $this->users->find($uid);
        if ($u && $u['email_verified_at'] === null) {
            $this->db->run('UPDATE users SET email_verified_at = ? WHERE id = ?', [time(), $uid]);
            $cfg = $this->settings->get();
            if ($u['status'] === 'pending' && $cfg['approval'] === 'email') $this->db->run("UPDATE users SET status = 'active' WHERE id = ?", [$uid]);
        }
        $this->db->run("DELETE FROM user_tokens WHERE user_id = ? AND kind = 'reset'", [$uid]);
        return 'Az új jelszavad beállítva. Most már beléphetsz vele.';
    }

    /** Adminisztrátori jóváhagyás: aktiválja a fiókot és értesíti a felhasználót. */
    public function approve(int $id): void
    {
        $u = $this->users->find($id) ?? throw new \InvalidArgumentException('A felhasználó nem található.');
        if ($u['status'] !== 'pending') return;
        $this->db->run("UPDATE users SET status = 'active', updated_at = ? WHERE id = ?", [time(), $id]);
        $this->send((string)$u['email'], 'Fiókod jóváhagyva – ' . $this->siteName,
            'Szia ' . $u['name'] . "!\n\nA fiókodat jóváhagytuk a(z) {$this->siteName} oldalon, mostantól beléphetsz:\n" . $this->baseUrl . "/\n");
    }

    private function sendVerify(int $id, string $email, string $name): void
    {
        $t = $this->tokens->create($id, 'verify');
        $this->send($email, 'Erősítsd meg az e-mail címed – ' . $this->siteName,
            "Szia {$name}!\n\nKöszönjük, hogy regisztráltál a(z) {$this->siteName} oldalon. Az e-mail címed megerősítéséhez kattints erre a linkre (2 napig érvényes):\n"
            . $this->baseUrl . '/fiok/megerosites?t=' . $t . "\n\nHa nem te regisztráltál, hagyd figyelmen kívül ezt a levelet.");
    }

    private function notifyAdmins(string $name, string $email, bool $needsApproval): void
    {
        $to = $this->settings->get()['notify'];
        $list = $to !== '' ? preg_split('/\s*,\s*/', $to) : array_column($this->db->all("SELECT email FROM users WHERE role = 'admin' AND status = 'active'"), 'email');
        if (!$list) return;
        $body = ($needsApproval ? 'Új regisztráció vár jóváhagyásra' : 'Új felhasználó regisztrált') . " a(z) {$this->siteName} oldalon.\n\nNév: {$name}\nE-mail: {$email}\n\n"
            . ($needsApproval ? 'Jóváhagyás: ' : 'Felhasználók: ') . $this->baseUrl . $this->adminPath . '/users?status=pending';
        try {
            $this->mailer->send($list, ($needsApproval ? 'Jóváhagyásra vár: ' : 'Új regisztráció: ') . $name, $body, $email);
        } catch (MailException $e) {
            error_log('[FlowCMS] regisztrációs értesítés: ' . $e->getMessage());
        }
    }

    private function send(string $to, string $subject, string $body, bool $silent = false): void
    {
        try {
            $this->mailer->send([$to], $subject, $body);
        } catch (MailException $e) {
            error_log('[FlowCMS] fiók levél: ' . $e->getMessage());
            if ($silent) return;
            throw new AccountException('A levelet most nem sikerült elküldeni. Kérjük, próbáld újra később, vagy jelezd az oldal üzemeltetőjének.');
        }
    }
}
