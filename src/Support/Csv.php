<?php

namespace EolNetwork\LibreNMS\Support;

final class Csv
{
    /** Neutralise spreadsheet formulas in values that came from devices (CSV injection). */
    public static function cell(mixed $v): mixed
    {
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $v;
        }

        return is_float($v) ? (int) $v : $v;
    }
}
