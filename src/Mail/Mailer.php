<?php
declare(strict_types=1);

namespace Flow\Mail;

use Flow\Core\Settings;
use Flow\Security\Secrets;

/**
 * E-mail küldés: a PHP mail() függvényével (a tárhely levelezője) vagy SMTP-n (STARTTLS / SSL, tanúsítvány-ellenőrzéssel).
 * Csak sima szöveges levelet küld; a fejlécekbe kerülő értékekből a sortörés ki van szűrve.
 */
final class Mailer
{
    public const KEY = 'mail';
    /** Tesztekhez: a valódi küldés helyett hívódik. @var (callable(array):void)|null */
    public static $fake = null;

    public function __construct(private readonly Settings $settings, private readonly Secrets $secrets, private readonly string $siteHost = '') {}

    /** @return array{transport:string,from:string,fromName:string,host:string,port:int,secure:string,user:string,hasPass:bool} */
    public static function config(Settings $s): array
    {
        $c = json_decode($s->get(self::KEY), true);
        $c = is_array($c) ? $c : [];
        return [
            'transport' => ($c['transport'] ?? '') === 'smtp' ? 'smtp' : 'mail',
            'from' => is_string($c['from'] ?? null) && filter_var($c['from'], FILTER_VALIDATE_EMAIL) ? $c['from'] : '',
            'fromName' => self::clean((string)($c['fromName'] ?? '')),
            'host' => preg_match('/^[A-Za-z0-9.-]{1,190}$/', (string)($c['host'] ?? '')) ? (string)$c['host'] : '',
            'port' => max(1, min(65535, (int)($c['port'] ?? 587))),
            'secure' => in_array($c['secure'] ?? '', ['tls', 'ssl', 'none'], true) ? (string)$c['secure'] : 'tls',
            'user' => self::clean((string)($c['user'] ?? '')),
            'hasPass' => is_string($c['pass'] ?? null) && $c['pass'] !== '',
        ];
    }

    /** @param array<string,mixed> $in */
    public static function save(Settings $s, Secrets $secrets, array $in): void
    {
        $old = json_decode($s->get(self::KEY), true);
        $old = is_array($old) ? $old : [];
        $from = trim((string)($in['from'] ?? ''));
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('A feladó e-mail címe nem jó.');
        $host = trim((string)($in['host'] ?? ''));
        if ($host !== '' && !preg_match('/^[A-Za-z0-9.-]{1,190}$/', $host)) throw new \InvalidArgumentException('Az SMTP szerver neve nem jó.');
        $transport = ($in['transport'] ?? '') === 'smtp' ? 'smtp' : 'mail';
        if ($transport === 'smtp' && $host === '') throw new \InvalidArgumentException('Az SMTP küldéshez add meg a szerver nevét.');
        $pass = (string)($in['pass'] ?? '');
        $stored = !empty($in['clear_pass']) ? '' : ($pass !== '' ? $secrets->encrypt($pass) : (string)($old['pass'] ?? ''));
        $s->set(self::KEY, (string)json_encode([
            'transport' => $transport, 'from' => $from, 'fromName' => self::clean((string)($in['fromName'] ?? '')),
            'host' => $host, 'port' => max(1, min(65535, (int)($in['port'] ?? 587))),
            'secure' => in_array($in['secure'] ?? '', ['tls', 'ssl', 'none'], true) ? $in['secure'] : 'tls',
            'user' => self::clean((string)($in['user'] ?? '')), 'pass' => $stored,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param list<string> $to
     * @throws MailException
     */
    public function send(array $to, string $subject, string $body, ?string $replyTo = null): void
    {
        $cfg = self::config($this->settings);
        $to = array_values(array_filter($to, static fn($m) => (bool)filter_var($m, FILTER_VALIDATE_EMAIL)));
        if (!$to) throw new MailException('Nincs érvényes címzett.');
        $host = $this->siteHost;
        $from = $cfg['from'] !== '' ? $cfg['from'] : 'noreply@' . ($host !== '' ? $host : 'localhost');
        if ($replyTo !== null && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $replyTo = null;
        $siteName = $this->settings->get('site_name', 'FlowCMS');
        $fromName = $cfg['fromName'] !== '' ? $cfg['fromName'] : $siteName;
        $msg = ['to' => $to, 'subject' => self::clean($subject), 'body' => str_replace(["\r\n", "\r"], "\n", $body), 'from' => $from, 'fromName' => $fromName, 'replyTo' => $replyTo];
        if (self::$fake !== null) { (self::$fake)($msg); return; }
        $headers = [
            'From: ' . self::addr($from, $fromName),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>',
            'X-Mailer: FlowCMS',
        ];
        if ($replyTo) $headers[] = 'Reply-To: ' . $replyTo;
        $subj = '=?UTF-8?B?' . base64_encode($msg['subject']) . '?=';
        if ($cfg['transport'] === 'smtp') {
            $pass = '';
            if ($cfg['hasPass']) {
                $raw = json_decode($this->settings->get(self::KEY), true);
                try { $pass = $this->secrets->decrypt((string)$raw['pass']); } catch (\Throwable) { throw new MailException('Az SMTP jelszó nem olvasható vissza; add meg újra.'); }
            }
            (new Smtp($cfg['host'], $cfg['port'], $cfg['secure'], $cfg['user'], $pass))
                ->send($from, $to, array_merge(['To: ' . implode(', ', $to), 'Subject: ' . $subj], $headers), $msg['body']);
            return;
        }
        if (!function_exists('mail')) throw new MailException('A szerveren a PHP mail() nem érhető el; állíts be SMTP-t.');
        $ok = @mail(implode(', ', $to), $subj, str_replace("\n", "\r\n", $msg['body']), implode("\r\n", $headers), '-f' . $from);
        if (!$ok) throw new MailException('A szerver nem fogadta el a levelet (mail()). Állíts be SMTP-t az E-mail küldés oldalon.');
    }

    private static function addr(string $mail, string $name): string
    {
        return $name === '' ? $mail : '=?UTF-8?B?' . base64_encode($name) . '?= <' . $mail . '>';
    }

    public static function clean(string $s): string
    {
        return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s)), 0, 190);
    }
}
