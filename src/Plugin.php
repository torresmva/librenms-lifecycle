<?php

namespace EolNetwork\LibreNMS;

final class Plugin
{
    /** Name LibreNMS knows the plugin by (plugins table, view namespace, URLs). */
    public const NAME = 'eol-network';

    public const VERSION = '0.2.0';

    public const DEFAULT_BASE_URL = 'https://eol.network';

    /** Defaults for settings stored in the LibreNMS plugins table. */
    public const DEFAULTS = [
        'api_key' => '',               // encrypted with the LibreNMS app key
        'base_url' => self::DEFAULT_BASE_URL,
        'sync_hours' => 24,            // full sync cadence
        'recheck_days' => 7,           // re-match stored models this often
        'max_items_per_run' => 5000,   // hard cap on quota items one run may spend
        'daily_item_budget' => 15000,  // rolling 24 h cap; integration keys allow 20,000/day
        'accept' => ['exact', 'prefix'], // confidences shown as definite matches
        'sync_requested_at' => null,   // set by the Sync now button
        'plans_enabled' => true,       // operator lifecycle plans (on by default; admins can switch it off)
    ];

    public static function userAgent(): string
    {
        return 'librenms-eol/' . self::VERSION . ' (LibreNMS plugin; +https://eol.network)';
    }
}
