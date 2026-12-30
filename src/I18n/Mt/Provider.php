<?php
declare(strict_types=1);

namespace Flow\I18n\Mt;

/** Gépi fordító szolgáltatás. A szövegeket sorrendtartóan fordítja; hibánál TranslateError-t dob. */
interface Provider
{
    /**
     * @param list<string> $texts
     * @param bool $html a szövegek HTML-t tartalmaznak (a címkéket érintetlenül kell hagyni)
     * @return list<string>
     */
    public function translate(array $texts, string $from, string $to, bool $html): array;

    public function name(): string;
}
