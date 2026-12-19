<?php

namespace EolNetwork\LibreNMS\Support;

final class LifecycleDate
{
    /**
     * Parse an eol.network date to Y-m-d. Partial dates resolve to the earliest day
     * they can mean (2027-03 => 2027-03-01), so a milestone is never shown later than
     * the vendor could have meant it. Anything else is null.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "$m[1]-$m[2]-$m[3]";
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $v, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return "$m[1]-$m[2]-01";
        }
        if (preg_match('/^(\d{4})$/', $v, $m)) {
            return "$m[1]-01-01";
        }

        return null;
    }
}
