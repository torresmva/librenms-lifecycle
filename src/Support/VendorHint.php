<?php

namespace EolNetwork\LibreNMS\Support;

/**
 * Maps a LibreNMS OS name (devices.os) to an eol.network vendor slug, sent as the
 * match "vendor" hint. An unknown OS sends no hint: the API then searches every
 * vendor, which is slower to be sure but never wrong-scoped.
 */
final class VendorHint
{
    /** exact LibreNMS os => eol.network vendor slug */
    private const MAP = [
        // Cisco
        'ios' => 'cisco', 'iosxe' => 'cisco', 'iosxr' => 'cisco', 'nxos' => 'cisco', 'asa' => 'cisco',
        'ftd' => 'cisco', 'ciscowlc' => 'cisco', 'ciscowap' => 'cisco', 'ciscosb' => 'cisco', 'ciscosat' => 'cisco',
        'cimc' => 'cisco', 'ciscospa' => 'cisco', 'cips' => 'cisco', 'acsw' => 'cisco', 'ciscoepc' => 'cisco',
        'ciscosb-nss' => 'cisco', 'cisco-ise' => 'cisco', 'cat1900' => 'cisco', 'pixos' => 'cisco',
        'merakimr' => 'meraki', 'merakims' => 'meraki', 'merakimx' => 'meraki', 'merakimg' => 'meraki',
        // Juniper
        'junos' => 'juniper', 'junose' => 'juniper', 'screenos' => 'juniper', 'jwos' => 'juniper', 'juniperex2500os' => 'juniper',
        // Arista
        'arista_eos' => 'arista', 'arista-mos' => 'arista',
        // HPE / Aruba
        'procurve' => 'procurve', 'arubaos' => 'aruba', 'arubaos-cx' => 'aruba', 'arubainstant' => 'aruba',
        'aruba-instant' => 'aruba', 'comware' => 'hpe', 'hpe-ilo' => 'hpe', 'hpe-msa' => 'hpe',
        // Fortinet / Palo Alto / Check Point / others firewalls
        'fortigate' => 'fortinet', 'fortios' => 'fortinet', 'fortiswitch' => 'fortinet', 'fortiwlc' => 'fortinet',
        'fortiap' => 'fortinet', 'fortiextender' => 'fortinet', 'fortisandbox' => 'fortinet', 'fortiauthenticator' => 'fortinet',
        'panos' => 'paloalto', 'gaia' => 'checkpoint', 'secureplatform' => 'checkpoint', 'splat' => 'checkpoint',
        'sonicwall' => 'sonicwall', 'firebox' => 'watchguard', 'sophos' => 'sophos', 'sophos-xg' => 'sophos',
        'stormshield' => 'stormshield', 'hillstone' => 'hillstone', 'pfsense' => 'netgate', 'opnsense' => 'opnsense',
        'f5' => 'f5', 'netscaler' => 'citrix', 'citrix-netscaler' => 'citrix', 'kemp' => 'kemp',
        // Dell
        'powerconnect' => 'dell', 'dnos' => 'dell', 'dell-os10' => 'dell', 'ftos' => 'dell', 'drac' => 'dell',
        // Extreme family
        'xos' => 'extreme', 'boss' => 'extreme', 'voss' => 'extreme', 'extremeware' => 'extreme', 'enterasys' => 'enterasys',
        'slx' => 'extreme', 'wing' => 'extreme', 'extreme-wlc' => 'extreme',
        // Brocade / Ruckus
        'ironware' => 'brocade', 'nos' => 'brocade', 'fabos' => 'brocadefc',
        'ruckuswireless' => 'ruckus', 'ruckuswireless-sz' => 'ruckus', 'ruckuswireless-unleashed' => 'ruckus', 'ruckus-icx' => 'ruckus',
        // SMB / prosumer
        'edgeos' => 'ubiquiti', 'edgeswitch' => 'ubiquiti', 'unifi' => 'ubiquiti', 'unifios' => 'ubiquiti', 'airos' => 'ubiquiti',
        'airos-af' => 'ubiquiti', 'airos-af-ltu' => 'ubiquiti', 'airos-af60' => 'ubiquiti',
        'routeros' => 'mikrotik', 'swos' => 'mikrotik',
        'netgear' => 'netgear', 'jetstream' => 'tplink', 'tplink' => 'tplink', 'omada' => 'tplink',
        'dlink' => 'dlink', 'dlinkap' => 'dlink', 'zynos' => 'zyxel', 'zyxelnwa' => 'zyxel', 'zywall' => 'zyxel', 'zyxelwlc' => 'zyxel',
        'draytek' => 'draytek', 'lcos' => 'lancom', 'lcos-sx' => 'lancom', 'edgecos' => 'edgecore',
        'engenius' => 'engenius', 'engenius-switch' => 'engenius', 'linksys-ss' => 'linksys', 'trendnet' => 'trendnet',
        'cradlepoint' => 'cradlepoint', 'wipipe' => 'cradlepoint', 'opengear' => 'opengear', 'yamaha' => 'yamaha',
        'awplus' => 'alliedtelesis', 'allied' => 'alliedtelesis', 'alliedwareplus' => 'alliedtelesis',
        'h3c' => 'h3c', 'ruijie' => 'ruijie', 'sangfor' => 'sangfor', 'westell' => 'westell',
        // Wireless / WISP
        'epmp' => 'cambium', 'cambium' => 'cambium', 'cnpilot' => 'cambium', 'pmp' => 'cambium', 'ptp' => 'cambium',
        'mimosa' => 'mimosa', 'siklu' => 'siklu', 'ligoos' => 'ligowave', 'calix' => 'calix',
        // Cellular
        'teltonika' => 'teltonika', 'rutos-rutx' => 'teltonika', 'rutos-rut' => 'teltonika', 'rutos-trb' => 'teltonika',
        'inhand' => 'inhand', 'robustel' => 'robustel', 'netmodule' => 'netmodule',
        // Power / facilities
        'apc' => 'apc', 'apc-epdu' => 'apc', 'apc-mgeups' => 'apc', 'eatonpdu' => 'eaton', 'eaton-ups' => 'eaton',
        'eatonups' => 'eaton', 'eaton-matrix' => 'eaton', 'raritan' => 'raritan', 'sentry3' => 'servertech',
        'sentry4' => 'servertech', 'tripplite' => 'tripplite', 'vertiv-pdu' => 'vertiv', 'liebert' => 'vertiv',
        'wti-power' => 'wti', 'wti-console' => 'wti',
        // Storage / compute / virtualisation
        'dsm' => 'synology', 'qnap' => 'qnap', 'netapp' => 'netapp', 'truenas' => 'truenas', 'vmware' => 'vmware',
        'vmware-esxi' => 'vmware', 'vmware-vcsa' => 'vmware', 'nutanix' => 'nutanix', 'xcc' => 'lenovo', 'imm' => 'lenovo',
        'riverbed' => 'riverbed',
        // Cameras / AV / IoT
        'axiscam' => 'axis', 'axisdocserver' => 'axis', 'hikvision-cam' => 'hikvision', 'hikvision-nvr' => 'hikvision',
        'dahua-nvr' => 'dahua', 'dahua' => 'dahua', 'avigilon' => 'avigilon', 'crestron' => 'crestron',
        'poly' => 'poly', 'polycom' => 'poly', 'barix' => 'barix', 'lantronix' => 'lantronix', 'perle' => 'perle',
        'zebra' => 'zebra', 'zebra-printer' => 'zebra', 'xerox' => 'xerox',
        'meinberg' => 'meinberg', 'endrun' => 'endrun', 'audiocodes' => 'audiocodes', 'patton' => 'patton', 'ribbon' => 'ribbon',
        'avaya-ers' => 'avaya', 'avaya-ipo' => 'avaya', 'avaya-vsp' => 'avaya',
    ];

    public static function for(?string $os): ?string
    {
        $os = strtolower(trim((string) $os));

        return $os === '' ? null : (self::MAP[$os] ?? null);
    }
}
