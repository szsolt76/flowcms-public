<?php
declare(strict_types=1);

namespace Flow\Licence;

use Flow\Core\Settings;

/**
 * A FlowCMS licence: a beállításokban tárolt kulcs (settings 'licence_key') ellenőrzése
 * a Licence Manager kulcsaival (termékkód FLCM, lásd LicenceClient).
 *
 * Szintek:
 * - ingyenes (free): nincs érvényes kulcs – a FlowCMS ilyenkor is teljes értékűen működik
 *   (hogy mi tartozik az ingyeneshez és mi a fizetős szintekhez, később dől el: has()/atLeast());
 * - támogatói (supporter): bármely domainen érvényes;
 * - 1 domain (domain): egy nyilvános domain és a .local párja (+ www., localhost, 127.0.0.1);
 * - korlátlan domain (unlimited): `*` a kulcsban (pl. Fejlesztő csomag).
 *
 * Lejárt vagy más domainhez tartozó kulcsnál a FlowCMS ingyenes módra vált, és az adminban jelzi az okát.
 * A kulcs offline ellenőrzött (nincs hazatelefonálás); kérésenként egyszer számolódik.
 */
final class Licence
{
    public const FREE = 'free';
    public const SUPPORTER = 'supporter';
    public const DOMAIN = 'domain';
    public const UNLIMITED = 'unlimited';

    /** Szintek sorrendje (atLeast()) és magyar neve. */
    public const TIERS = [
        self::FREE => 'Ingyenes',
        self::SUPPORTER => 'Támogatói',
        self::DOMAIN => '1 domain',
        self::UNLIMITED => 'Korlátlan domain',
    ];

    public const SETTING = 'licence_key';

    private static ?self $current = null;

    /** @var array{status:string,message:string,licence:?array}|null */
    private ?array $state = null;

    /**
     * @param string|null $host a kérés domainje (Host fejléc); null = nem ellenőrzi (pl. parancssor)
     * @param class-string $client a kulcsellenőrző osztály (tesztben cserélhető)
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly ?string $host,
        private readonly string $client = LicenceClient::class,
    ) {}

    /** A kérés licence (App állítja be induláskor); null, ha még nincs telepítve a FlowCMS. */
    public static function current(): ?self
    {
        return self::$current;
    }

    public static function setCurrent(?self $licence): void
    {
        self::$current = $licence;
    }

    /** A kérés domainje a szerver adataiból (parancssorban null). */
    public static function requestHost(): ?string
    {
        if (PHP_SAPI === 'cli') return null;
        $h = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
        return $h === '' ? null : $h;
    }

    public function key(): string
    {
        return trim($this->settings->get(self::SETTING, ''));
    }

    /** @return array{status:string,message:string,licence:?array} */
    public function state(): array
    {
        return $this->state ??= $this->client::check($this->key(), $this->host);
    }

    public function status(): string
    {
        return $this->state()['status'];
    }

    public function isValid(): bool
    {
        return $this->status() === LicenceClient::VALID;
    }

    /** A kulcs adatai (lejárt / más domainhez tartozó kulcsnál is), ha a kulcs aláírása rendben van. */
    public function data(): ?array
    {
        return $this->state()['licence'];
    }

    /** A jelenleg érvényes szint (érvénytelen kulcsnál: ingyenes). */
    public function tier(): string
    {
        return $this->isValid() ? self::tierOf((array)$this->data()) : self::FREE;
    }

    /** A kulcs szerinti szint, érvényességtől függetlenül. */
    public static function tierOf(array $lic): string
    {
        if (!empty($lic['supporter'])) return self::SUPPORTER;
        $domains = (array)($lic['domains'] ?? []);
        return $domains === [] || in_array('*', $domains, true) ? self::UNLIMITED : self::DOMAIN;
    }

    public function label(): string
    {
        return self::TIERS[$this->tier()];
    }

    public function isSupporter(): bool
    {
        return $this->tier() === self::SUPPORTER;
    }

    /** Fizetős (domain vagy korlátlan) licenc. */
    public function isPaid(): bool
    {
        return in_array($this->tier(), [self::DOMAIN, self::UNLIMITED], true);
    }

    /** Türelmi idő a fizetős licenc lejárta után (napok). */
    public const GRACE_DAYS = 14;

    /**
     * Lejárt fizetős licenc türelmi ideje: a hátralévő napok (0 = ma az utolsó), vagy null, ha nincs türelmi idő
     * (érvényes, más domainhez tartozó, hibás vagy nem fizetős kulcs, vagy már letelt).
     */
    public function graceDaysLeft(?string $today = null): ?int
    {
        if ($this->status() !== LicenceClient::EXPIRED || !is_array($this->data())) return null;
        if (!in_array(self::tierOf($this->data()), [self::DOMAIN, self::UNLIMITED], true)) return null;
        $left = $this->daysLeft($today);
        if ($left === null) return null;
        $g = self::GRACE_DAYS + $left;
        return $g >= 0 ? $g : null;
    }

    /** Legalább ez a szint (sorrend: ingyenes < támogatói < 1 domain < korlátlan). */
    public function atLeast(string $tier): bool
    {
        $order = array_keys(self::TIERS);
        $want = array_search($tier, $order, true);
        return $want !== false && array_search($this->tier(), $order, true) >= $want;
    }

    /** A kulcs funkciólistájában szerepel-e (csak érvényes kulcsnál). */
    public function has(string $feature): bool
    {
        return $this->isValid() && $this->client::hasFeature($this->data(), $feature);
    }

    /** Figyelmeztetés az adminnak (lejárt / más domain / hibás kulcs / hamarosan lejár), vagy null. */
    public function problem(): ?string
    {
        $st = $this->state();
        if ($st['status'] === LicenceClient::MISSING) return null;
        if ($st['status'] !== LicenceClient::VALID) return $st['message'] . ' A FlowCMS ingyenes módban fut.';
        $left = $this->daysLeft();
        if ($left !== null && $left <= 14) {
            return $left === 0 ? 'A licenc ma lejár.' : "A licenc {$left} nap múlva lejár.";
        }
        return null;
    }

    /** Hátralévő napok (null = örökös vagy nincs licenc). */
    public function daysLeft(?string $today = null): ?int
    {
        $x = $this->data()['expires'] ?? null;
        if ($x === null) return null;
        $t = new \DateTimeImmutable($today ?? date('Y-m-d'));
        $d = (int)$t->diff(new \DateTimeImmutable($x))->format('%r%a');
        return $d;
    }

    /**
     * Új kulcs mentése. Csak aláírásában érvényes FlowCMS kulcs menthető; a lejárt kulcsot
     * elutasítja, a más domainhez tartozót elmenti (pl. költözés előtt), de figyelmeztet.
     * @return array{ok:bool,msg:string}
     */
    public function save(string $key): array
    {
        $clean = $this->client::cleanKey($key);
        if ($clean === '') return ['ok' => false, 'msg' => 'Illeszd be a licenckulcsot.'];
        $st = $this->client::check($clean, $this->host);
        if (!in_array($st['status'], [LicenceClient::VALID, LicenceClient::OTHER_DOMAIN], true)) {
            return ['ok' => false, 'msg' => $st['message']];
        }
        $this->settings->set(self::SETTING, $clean);
        $this->state = null;
        $tier = self::TIERS[self::tierOf((array)$st['licence'])];
        return $st['status'] === LicenceClient::VALID
            ? ['ok' => true, 'msg' => "Licenc aktiválva: {$tier}."]
            : ['ok' => true, 'msg' => "A kulcs elmentve ({$tier}), de ezen a domainen nem érvényes: " . $st['message']];
    }

    public function remove(): void
    {
        $this->settings->set(self::SETTING, '');
        $this->state = null;
    }
}
