# DefectCheck for Nextcloud

Public defect reporting (Mängelmelder) for Nextcloud: admin-defined forms, anonymous intake, TicketCheck integration.

App ID in Nextcloud: **`defectcheck`**. Clone path:

```bash
git clone https://github.com/aSoftwareByDesignRepository/nextcloud-defectcheck.git /path/to/nextcloud/apps/defectcheck
```

---

DefectCheck adds a configurable public intake to your Nextcloud: admins define forms (fields, categories, privacy text), reporters file defects anonymously from any phone, and every report lands as a ticket in [TicketCheck](https://github.com/aSoftwareByDesignRepository/nextcloud-ticketcheck) — no accounts, no email ping-pong, no spreadsheet.

## Features

- **Anonymous public reporting** — citizens, tenants and customers report defects in under two minutes, no Nextcloud account
- **Admin-defined forms** — text, textarea, number, date, select, multiselect, checkbox, photo upload, location; mapped to TicketCheck categories
- **Pin-drop map** — location fields with a configurable OpenStreetMap tile server, draggable marker and a click-to-set-centre settings preview
- **Reference codes** — every report gets an unguessable reference; optional e-mail tracking through the TicketCheck guest portal
- **Abuse-hardened** — per-IP rate limits, honeypot, staged-attachment caps, per-form kill switch
- **TicketCheck native** — reports become normal tickets; agents work where they already work
- **External embeds** — public form pages embed into existing websites (see the municipality demo in `integrations/defectcheck-wordpress`)
- **Multilingual admin content** — form titles, labels and help texts stored per locale
- **Config transfer** — export/import/reconcile form configurations between instances

## Clear limits

- Requires TicketCheck (hard dependency — the app cannot run without it).
- Reporter tracking without an e-mail address is not possible by design.
- Free tier: 1 published form. Multi-form, external embeds and advanced fields are DFC2-licensed.

## Requirements

- Nextcloud 32–35
- PHP 8.2–8.5
- MySQL/MariaDB or PostgreSQL
- [TicketCheck](https://apps.nextcloud.com/apps/ticketcheck) installed and enabled

## Installation

Install TicketCheck first, then enable DefectCheck from the Nextcloud App Store, or place this repository as `apps/defectcheck` and enable it under *Apps* (or via `occ app:enable defectcheck`).

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).

## Security

See [SECURITY.md](SECURITY.md).
