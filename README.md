# Hardware lifecycle for LibreNMS

[![Packagist version](https://img.shields.io/packagist/v/eol-network/librenms-lifecycle)](https://packagist.org/packages/eol-network/librenms-lifecycle)
[![Tests](https://github.com/torresmva/librenms-lifecycle/actions/workflows/tests.yml/badge.svg)](https://github.com/torresmva/librenms-lifecycle/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/badge/php-8.2%2B-777bb4)](composer.json)
[![LibreNMS plugin](https://img.shields.io/badge/LibreNMS-plugin-d9534f)](https://docs.librenms.org/Extensions/Plugin-System/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue)](LICENSE)

End of sale, end of support and known-exploited vulnerabilities for every device in
LibreNMS, with a place to record what you will do about each one.

Lifecycle data comes from [eol.network](https://eol.network), a catalogue of vendor end-of-life
notices. Lookups use a free integration key.

![Overview](docs/screenshots/overview.png)

## Why in Libre?
This is a valid question, that can quickly become an argument. Many would say this functionality belongs in your source of truth, IPAM, DCIM, etc. They would be correct. It's been my experience that most smaller organizations treat LNMS and tools like it as their inventory. Those without the need or workflow for external SOT's deserve lifecycle capabilities as well. 

## What you get

**One page for the whole fleet.** Every hardware model LibreNMS knows about, most urgent first:
vendor, status, end of sale, end of support, how many devices run it, and
how many CISA Known Exploited Vulnerabilities (KEV) are recorded against the platform. Filter by
status, change the "support ending" window (6 to 36 months) and export every device to CSV.

**A summary for the people who approve the budget.** The Summary tab answers the questions
asked in a review: what share of the fleet is past or near end of support, how much of it runs
platforms with known-exploited CVEs, how much of the risk has a plan, what reaches end of
support in each of the next eight quarters, and which sites and vendors carry the most. Devices
without lifecycle data are reported as their own share, never counted as safe. It prints
cleanly for a report.

![Summary](docs/screenshots/summary.png)

**Honest about what it does not know.** Models without a confirmed match are listed separately
under *Needs attention*: possible matches waiting for a human check, parts eol.network has only
related records for, and vendors it does not cover yet. "No notice found" never counts as
current.

**On every device page.** A Lifecycle panel next to the native System panel: status, dates,
KEV count, the part it was matched to, and the plan for that device.

<p align="center"><img src="docs/screenshots/device-card.png" alt="Device panel" width="620"></p>

**Lifecycle plans.** For each device or model, record the decision (replace, run past
support, retire), the successor you chose, a target date, an owner and notes. Work through
the list with **Save & next**; a plan for a model covers every device reporting it, and a
device can have its own plan instead. Plans are included in the CSV export.

**Ready for an audit.** PCI DSS 4.0 (requirement 12.3.4) asks for a yearly review of
end-of-life hardware with a remediation plan approved by senior management, and cyber
insurers ask whether end-of-life devices are segmented. Each plan records who approved it and
when, the compensating controls for anything running past support, and the date it was last
reviewed. **Review export** writes the yearly record: every device past or near end of
support, with its plan and sign-off, in one dated CSV.

**What is unsupported by a given date.** Choose *Past a milestone by a date* on the plans
list, pick end of support or end of sale and a date, and the list shows exactly the devices
affected. **Export CSV** exports that list as shown, with serials and chassis part numbers.

![Devices reaching end of support by a date](docs/screenshots/plans-as-of.png)

![Lifecycle plans](docs/screenshots/plans-list.png)

![Plan editor](docs/screenshots/plan-editor.png)

**Overrides.** If a model matched the wrong part, or none, pin the right one with its part
number or eol.network link; to leave a model out (virtual machines, generic servers), mark it
not tracked. The Overrides tab lists every LibreNMS model with its vendor, its match and any
override, puts the ones that need a decision first, and has an *Add an override* form. An
override applies to every device reporting that model and is kept across syncs.

![Overrides](docs/screenshots/overrides.png)

**Alerts through LibreNMS.** Get told before support ends, without watching a page. The
plugin keeps a per-device table that LibreNMS alert rules can read, and adds three rules for
you from its settings: end of support within 90 days, past end of support with no plan, and
known-exploited CVEs recorded for the platform. They use your existing transports (mail,
Slack, Teams, Jira, GLPI and others), maintenance windows and acknowledgements, and are added
disabled so you can review them first. Devices without confirmed lifecycle data never alert.

<p align="center"><img src="docs/screenshots/alerts.png" alt="Alerts panel in the plugin settings" width="760"></p>

**Light and dark.** Built with LibreNMS's own styles, so it follows your theme.

![Dark mode](docs/screenshots/overview-dark.png)

## Install

```sh
cd /opt/librenms
./lnms plugin:add eol-network/librenms-lifecycle
```

That is the whole install. The plugin enables itself and creates its tables the first time it
is used. **Plugins > eol.network lifecycle** appears within about a minute, once PHP picks up
the new code.

Then add a key:

1. Create a free integration key at
   [eol.network/account/api](https://eol.network/account/api?purpose=librenms)
   (Account → API → LibreNMS integration).
2. In LibreNMS open **Plugins > eol-network > Settings**, paste the key and save.
3. The first sync starts within a minute. To start one at once, press **Sync now** on the
   overview, or run `./lnms eol-network:sync`.

**Requirements:** a LibreNMS release with plugin support (PHP 8.2 or later) and the LibreNMS
scheduler running, as it is on any standard install.

**Docker (`librenms/librenms`):** plugins added with `plugin:add` live inside the container and
are lost when it is recreated. Keep the list on the data volume by setting
`LIBRENMS_COMPOSER_PLUGINS=/data/composer.plugins.json`, and run `lnms plugin:sync` after the
container is recreated (or from a custom init script).

## Settings

![Settings](docs/screenshots/settings.png)

| Setting | Default | What it does |
|---|---|---|
| Integration key | none | Stored encrypted with your LibreNMS app key; never shown again. |
| Sync every | 24 hours | How often new and changed models are looked up. |
| Re-check matches every | 7 days | Known models are looked up again so catalogue updates come through. |
| Max lookups per sync | 5,000 | Cap for a single run; the rest continues on the next run. |
| Max lookups per 24 h | 15,000 | Rolling cap. Integration keys allow 20,000 a day. |
| Treat as a definite match | exact, prefix | Weaker matches are listed under *Needs attention* instead. |
| Lifecycle plans | on | Turning it off hides plans but keeps them. |

### Custom alert rules

Write your own in **Alerts > Alert Rules** with *Override SQL*, joining the plugin's table on
`device_id`. It holds one row per device with confirmed lifecycle data, refreshed after each
sync and at least hourly: `status`, `vendor_slug`, `product_id`, `end_of_sale_date`,
`end_of_support_date`, `kev_count`, `plan_decision` and `plan_target_date`. For example,
end of sale within six months:

```sql
SELECT devices.*, l.end_of_sale_date AS eol_end_of_sale
FROM devices INNER JOIN eol_network_device_lifecycle l ON l.device_id = devices.device_id
WHERE devices.device_id = ? AND l.end_of_sale_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 6 MONTH
```

## How matching works

- **One lookup per model, not per device.** LibreNMS reports an OS and a hardware string for
  each device; every distinct pair is looked up once. 3,000 devices of 40 models cost 40
  lookups. Models that reduce to the same part number share a lookup.
- **The chassis part number comes first.** When ENTITY-MIB reports one (for example
  `WS-C3560X-24P-S`), it is tried before the hardware string, which is cleaned of revision and
  firmware suffixes.
- **Every lookup counts against your key's daily allowance.** The plugin counts a lookup even
  when the call fails, never runs two syncs at once, and saves results as each batch returns,
  so an interrupted sync never pays twice.
- **KEV counts are refreshed daily** for the parts in use. A count means CVEs in CISA's catalogue
  are recorded against the platform; whether each one applies depends on your software
  version. The link opens the list on eol.network.

## Privacy

Only what identifies the hardware is sent to eol.network: the LibreNMS OS name, the hardware
string, the chassis part number and a vendor hint derived from the OS. No hostnames, IP
addresses, serial numbers, locations or plans ever leave LibreNMS.

## Permissions

- Users see the overview, plans and export for the devices they can already see in LibreNMS.
- Overrides, plans and settings need the `plugin.admin` permission, and plans and overrides
  only for devices and models the user can see.

## Update and uninstall

Update with the same command: `./lnms plugin:add eol-network/librenms-lifecycle`. New tables or
columns are added automatically.

```sh
./lnms plugin:disable eol-network
./lnms plugin:remove eol-network/librenms-lifecycle
```

Removing the plugin keeps its data. To delete it as well, drop the `eol_network_*` tables.

## Troubleshooting

| Symptom | Cause |
|---|---|
| The menu entry is missing right after install | PHP caches code for up to a minute. Reload after that. |
| "Connect eol.network" on the overview | No integration key yet: see *Install*. |
| A model is under *No EOL notice found* | eol.network has no match for that hardware string. Find the part with *search eol.network* on its row, then pin it on the Overrides tab. |
| A model matched the wrong part | Pin the right part on the Overrides tab. |
| Sync errors | Admins see the last error at the bottom of the overview; the full message is in the LibreNMS log. |

## Development

```sh
composer install
vendor/bin/phpunit
```

The tests run against in-memory SQLite with a fake API client: no network, no quota.

## Contributing and security

Bug reports and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Wrong or
missing matches are usually catalogue data; send them to hello@eol.network. Report security
problems privately as described in [SECURITY.md](SECURITY.md).

## License

[Apache-2.0](LICENSE)
