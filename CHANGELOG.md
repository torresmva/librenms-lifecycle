# Changelog

## 0.2.1

- **Fix:** on installs that run the LibreNMS scheduler from its systemd unit
  (`librenms-scheduler.service`) the sync never completed: it was started in the background and
  systemd stopped it when the scheduler run ended
  ([#1](https://github.com/torresmva/librenms-lifecycle/issues/1)). It now runs inside the
  scheduler run. A sync run by the scheduler, *Sync now* included, takes on no new models after
  45 seconds and picks up the rest an hour later; `lnms eol-network:sync` has no limit.
- **Fix:** with lifecycle plans turned off, the "past end of support with no plan" alert rule
  matched every past-support device, even those with a plan. Plans turned off are kept, and the
  alert table now always sees them.
- **Fix:** a matched part whose eol.network record has no end of sale and no end of support
  date was shown as *Current*. It is now *No dates published*, listed under *Needs attention*
  and left out of the totals and the alert table.

## 0.2.0

- **Alerts:** a per-device lifecycle table that LibreNMS alert rules can read, and three rules
  to add from settings (end of support within 90 days, past end of support with no plan,
  known-exploited CVEs recorded). Added disabled for review; they use LibreNMS transports.
- **Unsupported by a date:** the plans list can show every device whose end of support or end
  of sale falls on or before a chosen date. Export CSV now exports the list exactly as
  filtered, with serials and chassis part numbers.
- **Audit sign-off:** plans record who approved them and when, compensating controls for
  devices running past support, and the last review date. Review export writes the yearly
  review record as a dated CSV.

## 0.1.0

First public release.

- **Overview:** every matched model with end of sale, end of support, CISA KEV count, devices
  and plans; models without confirmed lifecycle data listed under *Needs attention*; CSV export.
- **Device panel** on the LibreNMS device page.
- **Lifecycle plans** per model or per device (replace, run past support, retire), with
  successor, target date, owner and notes, and Save & next. On by default.
- **Overrides:** pin a model to the right eol.network part, or stop tracking it.
- **Summary:** share of the fleet past or near end of support, KEV exposure, plan coverage,
  end of support by quarter, and the sites and vendors with the most exposure. Printable.
- **Sync** through the LibreNMS scheduler, one lookup per model, with per-run and rolling
  24-hour caps. Tables are created on first use; no manual migration.
