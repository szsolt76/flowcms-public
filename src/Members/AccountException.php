<?php
declare(strict_types=1);

namespace Flow\Members;

/** A látogatónak megjeleníthető hiba (magyarul), opcionálisan mezőnkénti üzenetekkel. */
final class AccountException extends \RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
