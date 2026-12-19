<?php

namespace EolNetwork\LibreNMS\Support;

/**
 * Turns what LibreNMS knows about a device into /match query strings, best first.
 *
 *  1. the ENTITY-MIB chassis part number (entPhysicalModelName), when it looks like
 *     a part number: usually the orderable SKU (JL635A, WS-C3560X-24P-S, SG350X-24P-K9)
 *  2. devices.hardware with revision / firmware noise removed
 *     ("CBS350-24P-4X V01" -> "CBS350-24P-4X", "DGS-3000-28X Rev. B1" -> "DGS-3000-28X")
 */
final class QueryBuilder
{
    /** @return string[] distinct candidates, best first (may be empty) */
    public static function candidates(?string $chassisModel, ?string $hardware): array
    {
        $out = [];
        $c = self::plausiblePart($chassisModel);
        if ($c !== null) {
            $out[] = $c;
        }
        $h = self::cleanHardware($hardware);
        if ($h !== null && ! in_array(strtoupper($h), array_map('strtoupper', $out), true)) {
            $out[] = $h;
        }

        return $out;
    }

    public static function cleanHardware(?string $hw): ?string
    {
        $s = trim(preg_replace('/\s+/', ' ', (string) $hw));
        // trailing hardware revision: "V01", "Rev. B1", "Rev A2", "rev.3"
        $s = preg_replace('/\s+(?:V\d{1,3}|Rev\.?\s*[A-Z]?\d*[A-Z]?)$/i', '', $s);
        // trailing firmware-looking token: "476.19.W", "651.12.I", "4.1"
        $s = preg_replace('/\s+\d+(?:\.\d+)+(?:\.[A-Z])?$/i', '', $s);
        // trailing parenthetical: "Summit X650-24x(SSns)"
        $s = preg_replace('/\s*\([^)]*\)$/', '', $s);
        $s = trim($s);

        return mb_strlen($s) >= 2 ? $s : null;
    }

    /** A chassis model name worth sending: has a digit, no spaces in a long string, not a bare number. */
    public static function plausiblePart(?string $model): ?string
    {
        $m = trim((string) $model);
        if ($m === '' || mb_strlen($m) > 64 || ! preg_match('/\d/', $m) || ! preg_match('/[A-Za-z]/', $m)) {
            return null;
        }
        if (substr_count($m, ' ') > 2) {
            return null; // a description, not a part number
        }

        return $m;
    }

    /**
     * Parse what an admin typed as an override: a bare part number, or an
     * eol.network product URL (https://eol.network/cisco/catalyst-3560/WS-C3560X-24P-S).
     *
     * @return array{vendor: ?string, product_id: string}|null
     */
    public static function parseOverride(string $input, ?string $vendor): ?array
    {
        $in = trim($input);
        if ($in === '') {
            return null;
        }
        if (preg_match('#^https?://(?:www\.)?eol\.network/([a-z0-9._-]+)/(.+?)/?$#i', $in, $m)) {
            $segments = explode('/', $m[2]);

            return ['vendor' => strtolower($m[1]), 'product_id' => rawurldecode(end($segments))];
        }
        $v = strtolower(trim((string) $vendor));

        return ['vendor' => $v !== '' ? $v : null, 'product_id' => $in];
    }
}
