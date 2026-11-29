# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.2 - 2026-11-29

### Added

- Geo maps: location fields with a configurable OpenStreetMap tile server, map pin picker for reporters, and a click-to-set-centre preview under Settings → Map.
- Report consolidation: report detail view with ticket links; structured answers rendered into the canonical ticket description block.
- Map settings section: tile server URL, attribution, centre coordinates and default zoom.

### Fixed

- Tracking authentication bypass (MQC-1) closed.
- Token-rotation race and error oracles from the Atlas audit round resolved; l10n orphans cleaned.
- IPv6 addresses normalize to site prefix in IpHasher (MQC-5).
- Guest-form controls, dialog id-scope and enum labels fixed; l10n context QA pass.
- App-admin gate, silent saves and script load order corrected.

## 1.0.1 - 2026-11-28

### Added

- Config-transfer contract: export, import and reconcile of form configurations between instances.

### Fixed

- Unfinished facade writes heal on idempotent replay; ticketNumber is now wired end-to-end.
- Atlas first-pass findings resolved.
- Role chip and catalog-backed JS l10n on all page surfaces.

## 1.0.0 - 2026-11-27

### Added

- Initial release: anonymous public defect reporting as a TicketCheck add-on.
- Admin form builder with text, textarea, number, date, select, multiselect, checkbox, photo upload and location field types, mapped to TicketCheck categories.
- Public report pages at `/f/{slug}` — no Nextcloud account required.
- Unguessable reference codes per report; optional e-mail tracking via the TicketCheck guest portal.
- Abuse hardening: per-IP rate limits, honeypot, staged-attachment caps, per-form kill switch.
- Form presets for facility/housing, construction/warranty and municipal use cases.
- Multilingual admin-entered content (label-i18n maps) and UI translations for 15 languages.
