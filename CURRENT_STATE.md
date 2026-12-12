# CURRENT STATE

> Snapshot ringkas status semasa STMS/SAF. Sejarah penuh (Ogos–Disember 2026, termasuk bukti audit, runtime dan quality gate lama): [`docs/archive/CURRENT_STATE-2026-08-to-12.md`](docs/archive/CURRENT_STATE-2026-08-to-12.md). Perubahan terperinci: [`CHANGELOG.md`](CHANGELOG.md). Backlog: [`TODOS.md`](TODOS.md).

**Last updated:** 2 Disember 2026.

## Ringkasan

- **Produk:** MVP web beroperasi di <https://saf.utem.edu.my/>. Aliran utama: Organization/User/RBAC → Session/Tournament/Sport/Category/Event → Participant/Registration/Squad → Dean Verification → Draw/Match/Result → Rankings/Exports/Reports → Notifications/Settings/Activity Logs.
- **Pertandingan SAF 2026** (disahkan product owner): **Fasa 1: 4–6 Disember 2026**, **Fasa 2: 12–13 Disember 2026**. Satu tournament, 30 acara, 8 kontinjen. Tarikh fasa di-hardcode dalam `resources/js/Pages/Public/Index.tsx` (penyimpangan diketahui; dipindahkan ke data Session selepas SAF).
- **Release production:** `stms:release-preflight --json` masih `error` (lihat [Baki sebelum release](#baki-sebelum-release-production)). Production menerima hotfix/deploy terkawal, bukan release `GO` penuh.

## Perubahan Terkini

### 11 Disember 2026 — Sijil digital

- Modul sijil Fasa 1 dibina (ADR-013): templat per sesi, pengeluaran sijil penyertaan/pencapaian per acara selepas keputusan muktamad, muat turun PDF oleh admin dan fakulti, semakan awam `/sijil` (matrik + KP) dan pengesahan `/sijil/sahkan/{kod}`. Templat sebenar dan nama penandatangan belum diterima; PDF menggunakan bingkai sementara. Dilancarkan ke production pada hari yang sama.
- Fasa 2: kod QR pengesahan pada setiap sijil dan muat turun pukal ikut fakulti (`certificates.faculties.pdf`). Menambah pakej composer `chillerlan/php-qrcode`, jadi deploy perlu menyalin `vendor/`.

### 1 Disember 2026 — Keselamatan

- Pembaikan audit keselamatan dideploy ke production (lihat CHANGELOG "Security"). Disahkan live: halaman awam/aset 200, kod perlawanan awam tidak berubah, `/storage/*` 200 tanpa cookie session, fail repo dalam root (cth. `*.md`, `node_modules/*`) 404.
- Log production kini harian (`LOG_STACK=daily`, `LOG_LEVEL=warning`, 30 hari).
- Nota operasi keselamatan terperinci dan tindakan susulan disimpan di luar repo awam ini; rujuk penyelenggara.

### 1–2 Disember 2026 — Pengurusan perlawanan

- Kod rasmi perlawanan mempunyai override `match_code` yang unik dalam event; kod lalai dijana daripada sport + kategori (cth. Badminton + Campuran → `BC9`). Penganjur boleh mengubah kod, waktu dan venue/gelanggang. Migration selesai pada production 1 Disember 2026; semakan staging/browser masih diperlukan.
- Venue dipisahkan daripada gelanggang/meja, dan setiap event boleh menetapkan tempoh perlawanan sendiri (#209).
- Dialog sunting perlawanan memaparkan sebab perlawanan tidak disimpan (#208).
- Semakan clash jadual membenarkan fakulti yang sama bermain sukan berbeza serentak; sekatan merentas event hanya apabila atlet yang sama berada dalam kedua-dua skuad, dan mesej menyatakan sebab clash.
- Jadual kalah mati boleh dijana awal (Matches → event → Schedule Knockout Stage) dengan label "Johan Kumpulan A" / "Pemenang BC13" untuk pasukan yang belum diketahui; separuh akhir diisi automatik apabila liga tamat.
- Susunan fixture boleh diubah dari jadual Draw Result (seret-lepas atau anak panah) sebelum perlawanan bermula; kod tersuai dikekalkan.
- Halaman sukan awam memaparkan satu senarai fixture mengikut nombor susunan; penapis kumpulan kekal.
- Wakil fakulti mempunyai page `/faculty/registrations` (menu “Managers & Athletes”) untuk mengurus pengurus dan pemain bagi penyertaan yang disahkan.
- `docker/supervisord.conf` mempunyai `data-transfer-worker` khusus (`queue:work data-transfers --queue=data-transfers --timeout=900`) untuk job `ProcessDataTransfer`.

### Oktober–November 2026

- Homepage memaparkan tetingkap pendaftaran pengurus dan pemain/pegawai daripada sesi aktif (waktu `Asia/Kuala_Lumpur`, BM/English).
- Dashboard admin: kad kemajuan roster mengikut fakulti/sukan, ringkasan didahulukan, analitik super-admin boleh dibuka bila perlu; carta trend super-admin berasaskan snapshot harian `stms:dashboard-snapshot`.

## Tech Stack

| Layer | Keadaan semasa |
|---|---|
| Backend | PHP `^8.4`, Laravel 13 |
| Frontend | React 18, Inertia React 2, TypeScript 5.9 |
| UI | Tailwind 3, komponen shadcn/Radix tempatan, Lucide |
| Auth/RBAC | Laravel auth controllers + Spatie Permission |
| Audit | Spatie Activity Log + application logs |
| Database | MySQL production; SQLite untuk ujian terasing |
| API | Tiada REST API; web/Inertia sahaja ([`docs/api/`](docs/api/README.md)) |

## Inventori Repository (11 Disember 2026)

Baris bertanda * disemak oleh `npm run check:inventory` dalam CI; kekalkan frasanya tepat.

| Item | Nilai |
|---|---:|
| Laravel routes* | 203 application routes |
| Migrations* | 89 migration files |
| Controllers* | 45 controller files |
| Form Requests | 37 |
| Policies | 22 |
| Actions | 38 |
| Models | 23 |
| Inertia `.tsx` pages | 61 |
| PHP tests* | 133 PHP test files |
| Playwright | `tests/e2e/critical-journeys.spec.ts` (desktop + mobile) |

## Quality Gates

- **Connected CI — 2 Disember 2026:** PR #210 (dokumentasi sahaja, di atas `b575f9fa4`) lulus semua 8 job: secret-scan, dependency-audit, lint, test, coverage, build, browser-e2e dan required quality gate.
- Coverage PCOV mempunyai ratchet minimum 74.5% dalam workflow; ukuran terakhir yang direkod ialah 76.76% (21 September 2026, lihat arkib).
- Untuk menjalankan gate secara lokal, gunakan salinan repo tempatan dengan SQLite; lihat [`docs/testing/README.md`](docs/testing/README.md).

## Operasi & Deploy

- Folder server `E:\others\saf` ialah production langsung (docroot IIS = root projek).
- `composer` gagal pada laluan UNC (cmd.exe): bina `vendor/` `--no-dev` dalam folder lokal dan `robocopy /MIR` ke server, kemudian `php artisan package:discover` dan `php artisan route:cache` (production menggunakan route cache).
- Runbook: [`docs/deployment/operations-runbook.md`](docs/deployment/operations-runbook.md), [`docs/deployment/release-runbook.md`](docs/deployment/release-runbook.md).

## Baki Sebelum Release Production

1. Operator menyediakan mail transport sebenar, secret storage dan approved cutover window; kemudian runtime ditukar kepada baseline production selamat (Redis session/cache/queue, email verification, `PRODUCTION_CONFIG_ENFORCE`).
2. DBA menghadkan principal kepada schema STMS dan merekod grants.
3. Jadual backup/internal health token diaktifkan pada runtime dan release preflight mesti hijau.
4. Deployment disahkan melalui worker/scheduler restart, authenticated smoke/Playwright dan release tag.
5. Reset-password mail delivery direkod sebelum email verification diaktifkan.
