<?php

namespace Fleetbase\Quickbooks\Support;

/**
 * The last four characters of a saved credential, so a person can tell which one is saved.
 * A short value would give away too much of itself, so it gets no hint.
 */
class SecretHint
{
    public static function tail(mixed $value): ?string
    {
        if (is_string($value) === false || strlen($value) < 16) {
            return null;
        }

        return substr($value, -4);
    }
}
