<?php
declare(strict_types=1);

namespace Flow\Security;

/**
 * Titkos adatok (pl. a WebDAV jelszó) titkosított tárolása libsodium secretbox-szal.
 * A kulcs a storage/secret.key fájlban van (webről nem elérhető, 0600), így az adatbázis
 * vagy egy mentés önmagában nem fedi fel a jelszót.
 */
final class Secrets
{
    private const PREFIX = 'sb1:';

    public function __construct(private readonly string $root) {}

    public function encrypt(string $plain): string
    {
        if ($plain === '') return '';
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key()));
    }

    public function decrypt(string $stored): string
    {
        if (!str_starts_with($stored, self::PREFIX)) return '';
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key());
        return $plain === false ? '' : $plain;
    }

    private function key(): string
    {
        $file = $this->root . '/storage/secret.key';
        if (is_file($file)) {
            $k = base64_decode(trim((string)file_get_contents($file)), true);
            if ($k !== false && strlen($k) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) return $k;
        }
        $k = sodium_crypto_secretbox_keygen();
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, base64_encode($k), LOCK_EX);
        @chmod($tmp, 0600);
        rename($tmp, $file);
        return $k;
    }
}
