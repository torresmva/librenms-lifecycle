<?php

namespace EolNetwork\LibreNMS\Support;

/**
 * eol.network product_type values that can never be the device LibreNMS is
 * monitoring. Used to throw out non-exact guesses that landed on a license,
 * subscription, module, optic and so on (e.g. "SRX5800" -> SRX5800-APPSEC-A-1).
 *
 * This is a deny-list on purpose: a large share of the catalog has no type, and
 * device types are spread over many names (chassis, switch, router, appliance,
 * firewall, wireless-ap, ...), so "only chassis" would drop real devices.
 */
final class ProductType
{
    public const NOT_A_DEVICE = [
        'software-license', 'license', 'subscription', 'software', 'os-release', 'service',
        'module', 'line-card', 'mpc-line-card', 'pic-card', 'supervisor', 'routing-engine',
        'optic', 'cable', 'accessory', 'kit', 'ordering-option',
        'power-supply', 'fan', 'fan-tray', 'drive', 'processor', 'network-adapter',
    ];

    public static function isDevice(?string $type): bool
    {
        return ! in_array(strtolower(trim((string) $type)), self::NOT_A_DEVICE, true);
    }
}
