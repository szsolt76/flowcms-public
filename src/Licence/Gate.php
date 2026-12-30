<?php
declare(strict_types=1);

namespace Flow\Licence;

/**
 * Fizetős funkciók kapuja: a webáruház, a tudásbázis és az időpontfoglaló a Pro kiegészítőben van, és csak
 * 1 domain vagy Korlátlan licenccel működik (az ingyenes és a támogatói szint nem elég).
 */
final class Gate
{
    /** Teszteknek: true/false felülírja a licenc vizsgálatát. */
    public static ?bool $override = null;

    public static function paid(): bool
    {
        if (self::$override !== null) return self::$override;
        return \Flow\Core\Pro::module() !== null && (bool)Licence::current()?->isPaid();
    }

    /** Teszteknek: a türelmi idő hátralévő napjai (null = nincs türelmi idő). */
    public static ?int $graceOverride = null;

    /** Lejárt fizetős licenc utáni türelmi idő hátralévő napjai, vagy null. */
    public static function graceDaysLeft(): ?int
    {
        if (self::$override !== null) return self::$graceOverride;
        return \Flow\Core\Pro::module() === null ? null : Licence::current()?->graceDaysLeft();
    }

    /**
     * Fizetős licenc, vagy a lejárta utáni 14 napos türelmi idő (a webáruház addig a weboldalon is működik,
     * hogy a futó rendelések ne akadjanak el; utána a nyilvános bolt bezár).
     */
    public static function paidOrGrace(): bool
    {
        return self::paid() || self::graceDaysLeft() !== null;
    }
}
