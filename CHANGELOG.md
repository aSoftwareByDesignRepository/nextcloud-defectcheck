# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.4 - 2026-12-20

### Fixed

- Map views work in packaged installs again: the bundled Leaflet assets (`js/vendor`, `css/vendor`) are no longer dropped from the release archive.
- Release builds now fail if any runtime file is missing from the archive (completeness gate).

## 1.0.3 - 2026-12-17

### Fixed

- form rhythm on public report surface + store metadata
- resync self-contained dropzone focus ring
- VerifyDeployedTree guard update + DI factory arity fix
- guide tracking mismatch correction
- reflow dense table by container width
- catalogue transfer dropzone instructions
- resync license cards and plural metadata
- complete Russian license copy and Polish register
- honor shared save-key aliases and state contract
- allow occ app:remove in UninstallRepairFlow (pack sync)
- sync license companion-device Polish copy
- cover .dfc-hint on admin surfaces, keep public copy
- drop stale *TableCatalog import in UpgradeBackupIntegrityTest
- close tracking validation existence oracle
- close static accessibility and token gaps
- sync license seat template
- align map settings breakpoint boundary
- harden mutation wiring and responsive cards
- localize map settings copy
- restore compliant OSM tile loading
- orphaned-reports surface — the surface the delete-confirm promised
- normalize sibling l10n catalogs to en canonical key order
- land en/de privacy-note msgids skipped by 43f3b6c partial regen
- real ru/zh translations for privacy-note msgids + native-script guard
- atomic field-set replace + form delete cascades
- make preset import atomic — no orphan form on 400
- stop phantom 0,0 pin satisfying required location field
- atlas r4 heal — attribution sanitize, transfer manifest, l10n canon
- normalize IPv6 to site prefix in IpHasher (MQC-5)
- atlas round — token-rotation race, error oracles, l10n orphans

### Added

- transcreate store descriptions + summaries into 13 locales
- icon catalog update + deployed-tree repair gate
- declare agentExposure none (suite MCP readiness)
- wire privacy-note editor control on form builder

### Changed

- sync pending worktree changes
- resync config-transfer
- commit pending worktree changes
- resync app-feedback, config-transfer and support-us consumer copies
- add generated repair-step and container DI registration guards
- import table catalog in backup integrity test
- resync config-transfer hidden-input pin
- resync config-transfer disclosure affordance
- resync shared engine (apply locks released post-commit, REPLACE wipe in locked window)
- drop unresolved table catalog import
- resync config-transfer dropzone
- drop unresolved table catalog import
- register harmonization — cohort-aligned address forms, key-order sync
- license-page de polish + mirror regen
- re-sync pack drift (config-transfer/license-page/support-us)
- Expand UI API contract coverage
- commit pending workspace changes (bulk sync)
- align store copy with copy-lint rules
- locale-aware store screenshot capture
- app-store readiness — repo docs, release Makefile, store screenshots

## 1.0.2 - 2026-12-07

### Added

- Geo maps: location fields with a configurable OpenStreetMap tile server, map pin
  picker for reporters, and a click-to-set-centre preview under Settings → Map
- Report consolidation: report detail view with ticket links; structured answers
  rendered into the canonical ticket description block
- Map settings section: tile server URL, attribution, centre coordinates and
  default zoom
- Privacy-note editing in the form builder and an orphaned-reports administration
  surface matching the delete-confirmation flow

### Fixed

- Tracking authentication bypass (MQC-1) and tracking validation existence oracle
  closed
- Token-rotation race and error oracles from the Atlas audit round resolved;
  l10n orphans cleaned
- IPv6 addresses normalize to site prefix in IpHasher (MQC-5)
- Preset import, field-set replacement, and form deletion are atomic, avoiding
  orphan forms and cascading residue on failures
- Required location fields no longer accept a phantom 0,0 pin; compliant OSM tile
  loading and attribution sanitizing restored
- Guest-form controls, dialog id-scope, enum labels, responsive cards, static
  accessibility, license-seat template, map localization, and script load order
  corrected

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
