# Changelog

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
