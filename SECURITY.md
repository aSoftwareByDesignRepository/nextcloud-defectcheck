# Security Policy

## Supported versions

We support the latest published DefectCheck release on currently supported Nextcloud majors listed in `appinfo/info.xml`.

## Reporting a vulnerability

Please email **info@software-by-design.de** (or use GitHub Security Advisories on this repository) with a description and steps to reproduce. Do not open a public GitHub issue for security reports.

We aim to acknowledge reports within a few business days.

## Operator notes

- **Public intake is an attack surface.** The `/f/{slug}` report pages accept unauthenticated writes by design. Keep the per-IP rate limits and the per-form kill switch in mind, and review staged attachments before they are forwarded into TicketCheck tickets.
- **Reporter contact data is PII.** Optional name, e-mail and phone fields are stored to enable status tracking through the TicketCheck guest portal. Treat report exports and abuse logs accordingly.
- **Reference codes are bearer secrets.** A reference code plus the reporter's e-mail address authenticates status tracking. Do not post reference codes into shared channels.
- **Abuse log retention.** The abuse log stores hashed IP addresses for rate limiting and is purged by a background job; tune retention under Settings → Spam if your policy requires it.
- **Tile server.** Map fields load tiles from the configured OpenStreetMap server; reporters' browsers contact that host directly. Pick a tile server your privacy policy covers.
