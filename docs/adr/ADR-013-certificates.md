# ADR-013: Certificates issued per event and rendered on request

**Status:** Accepted
**Date:** 2026-12-11

## Context

The organiser wants digital participation and achievement certificates for
SAF 2026. Delivery is digital only: faculties download certificates for their
teams, and athletes (who have no login) download their own. One design serves
every sport; the signatory is the same on every certificate and is not known
yet, nor is the final design. Production has no queue worker, so bulk work must
fit in one web request. This module sits outside the current P0 milestone and
was approved by the maintainer on 2026-12-11.

## Decision

- **One template per session** (`certificate_templates`): serial prefix,
  achievement ranks (default 1–3), signatory name/title, optional background
  and signature image, and a switch that opens the public lookup (off by
  default). Without a background the PDF draws a plain placeholder frame, so
  certificates can be issued before the design arrives.
- **Certificates are rows, issued explicitly per event** (`certificates`). An
  issuer presses "Issue" when the event is ready: recorded performances are
  approved, every played match has an approved or locked result, and
  `EventPodiumService` (ADR-012) knows a champion. Every active squad member of
  a confirmed entry (athletes and team officials) gets a participation
  certificate; members of an entry whose place is an achievement rank also get
  an achievement certificate. Issuing again only adds what is missing.
- **Snapshot, never recomputed**: name, matrix number, role, faculty, event,
  sport and session are copied on issue. Later edits do not change a
  certificate. A wrong certificate is revoked (with a reason) and issued again;
  a revoked one shows as not valid on the verification page.
- **Serial numbers** are `<prefix>-<5 digits>`, sequential per session, drawn
  under a row lock on the template. **Verification codes** are 12 random
  characters without look-alike letters.
- **PDFs are rendered on request** with the existing dompdf, never stored.
  Images are embedded as data URIs from the private `local` disk (a signature
  must not have a public URL). Bulk downloads are cut into parts of
  `certificates.max_per_pdf` (100).
- **Access**: super-admin, org-admin and technical-sport manage the template;
  they and admin-sport (assigned sports only) issue and revoke. A faculty
  representative downloads only certificates of their own faculty.
- **Public side** (`/sijil`): lookup with matrix number and IC/passport
  number, both compared without spaces or dashes, rate limited per IP; results
  carry signed relative download links valid for 30 minutes. `/sijil/sahkan/{code}`
  shows whether a certificate is valid, without the matrix number. A member
  with no IC number on record must ask their faculty.
- Wording (rank, role and title labels in BM/English) lives in
  `config/certificates.php`, not in code.

## Consequences

- Certificate contents (name, faculty, event, place) are already public on the
  athlete profile; the matrix + IC check exists to stop bulk harvesting of
  PDFs, not to hide those facts.
- An achievement certificate goes to every active member of the winning
  entry, because the system does not record who played in each match.
- Officials outside squads (referees, committee) are not covered yet.
- Phase 2 added a QR code of the verification link to each page, drawn as SVG
  with `chillerlan/php-qrcode` so the server needs neither GD nor Imagick, and
  a whole-faculty PDF per session for template managers and the faculty's own
  representative. Sport admins keep the per-event download only, because a
  faculty PDF crosses sports they may not manage.
