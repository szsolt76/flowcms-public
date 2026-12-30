<?php
declare(strict_types=1);

namespace Flow\Mail;

use Flow\Fonts\FontManager;

/** Egyszerű SMTP kliens: EHLO, STARTTLS vagy SSL, AUTH LOGIN, egy levél. A tanúsítványt mindig ellenőrzi. */
final class Smtp
{
    /** @var resource|null */
    private $sock = null;

    public function __construct(private readonly string $host, private readonly int $port, private readonly string $secure,
        private readonly string $user, private readonly string $pass) {}

    /** @param list<string> $to @param list<string> $headers */
    public function send(string $from, array $to, array $headers, string $body): void
    {
        $ctx = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]];
        if (($ca = FontManager::caBundle()) !== null) $ctx['ssl']['cafile'] = $ca;
        $context = stream_context_create($ctx);
        $scheme = $this->secure === 'ssl' ? 'ssl://' : 'tcp://';
        $sock = @stream_socket_client($scheme . $this->host . ':' . $this->port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$sock) throw new MailException("Az SMTP szerver nem érhető el ({$this->host}:{$this->port}): {$errstr}");
        $this->sock = $sock;
        stream_set_timeout($sock, 20);
        try {
            $this->expect(220);
            $me = gethostname() ?: 'localhost';
            $this->cmd('EHLO ' . $me, 250);
            if ($this->secure === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new MailException('A titkosított kapcsolat (STARTTLS) nem jött létre; ellenőrizd a szerver tanúsítványát.');
                }
                $this->cmd('EHLO ' . $me, 250);
            }
            if ($this->user !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->user), 334);
                $this->cmd(base64_encode($this->pass), 235, 'Az SMTP szerver nem fogadta el a felhasználónevet vagy a jelszót.');
            }
            $this->cmd('MAIL FROM:<' . $from . '>', 250);
            foreach ($to as $rcpt) $this->cmd('RCPT TO:<' . $rcpt . '>', [250, 251]);
            $this->cmd('DATA', 354);
            $data = implode("\r\n", $headers) . "\r\n\r\n" . preg_replace('/^\./m', '..', str_replace("\n", "\r\n", $body));
            $this->cmd($data . "\r\n.", 250);
            $this->write('QUIT');
        } finally {
            fclose($sock);
            $this->sock = null;
        }
    }

    /** @param int|list<int> $ok */
    private function cmd(string $line, int|array $ok, ?string $err = null): void
    {
        $this->write($line);
        $this->expect($ok, $err);
    }

    private function write(string $line): void
    {
        fwrite($this->sock, $line . "\r\n");
    }

    /** @param int|list<int> $ok */
    private function expect(int|array $ok, ?string $err = null): string
    {
        $resp = '';
        while (($l = fgets($this->sock, 1024)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, (array)$ok, true)) throw new MailException($err ?? ('Az SMTP szerver hibát adott: ' . trim(mb_substr($resp, 0, 200))));
        return $resp;
    }
}
