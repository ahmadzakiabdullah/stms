# Database Schema

> **Inventori repository (12 November 2026):** Repositori mengandungi **80 migration files**. Migrasi dashboard menambah `dashboard_metric_snapshots` untuk sejarah metrik platform; migrations runtime production mesti dijalankan melalui release runbook.

## Domain dan Tenancy

| Jadual | Tujuan utama |
|---|---|
| `data_transfers` | Transfer import/export tenant-scoped, requester, progress, idempotency dan failure report. |
| `organizations` | Root tenant dan hierarki `parent_id`. |
| `users` | Akaun UUID (`uuid` sebagai PK), organisasi, participant, username/e-mel dan status `is_active`. Akaun inactive tidak boleh log masuk. |
| `event_sessions` | Tempoh pertandingan organisasi, default ranking strategy dan JSON rules (model `App\Models\Session`). |
| `session_sports` | Sport yang diaktifkan bagi satu session (`session_id` + `sport_id` unik, `is_active`). |
| `session_sport_categories` | Konfigurasi kategori per session-sport: nama, mod/had quota atlet dan pegawai, sistem pertandingan, venue dan tarikh. |
| `sports` | Katalog sport organisasi. |
| `sport_categories` | Kategori dan quota roster. |
| `sport_documents` | Dokumen sport per session (fail, MIME, saiz, `is_published`, susunan, pencipta). |
| `tournaments` | Tournament di bawah session; ranking strategy dan JSON rules override. |
| `tournament_sport` | Pivot many-to-many tournament–sport. |
| `events` | Tournament + sport + category, format dan pendaftaran. |
| `participants` | Individu/pasukan bagi organisasi dan session; `logo_path` serta `inverse_logo_path`. |
| `registrations` | Participant pada tournament. |
| `event_participants` | Participant pada event, seed, pool dan status. |
| `squad_members` | Roster/pegawai bagi event registration. |
| `pools` | Kumpulan draw event. |
| `matches` | Fixture; model Eloquent bernama `Fixture`. `match_number` ialah nombor turutan; `match_code` ialah kod paparan opsyenal yang unik bagi event dan boleh diubah penganjur. `venue` menyimpan gelanggang/lokasi fixture. |
| `results` | Satu result bagi satu match melalui unique `results.match_id`, dengan status approval/lock serta actor timestamps. |
| `match_scoring_events` | Event jaringan individu yang menghubungkan result, pasukan dan atlet roster. |
| `draw_versions` | Snapshot draw berversi dengan actor/action/seed. |
| `sport_user` | Pivot tugasan pengguna kepada sport. |
| `settings` | Tetapan key/value setiap organisasi. |
| `notifications` | Database notifications Laravel. |
| `activity_log` | Activity log Spatie. |
| `dashboard_metric_snapshots` | Snapshot harian (`snapshot_date` + `scope_key` unik) bagi bilangan organizations, users, events dan matches untuk trend dashboard; diisi oleh `stms:dashboard-snapshot`. Bukan tenant-scoped. |

## Framework/RBAC (12 jadual)

- Framework: `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`, `sessions`.
- Spatie Permission: `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`.

Jadual framework turut merangkumi `migrations`; jumlah migration files bukan jumlah jadual runtime.

## Konvensyen dan Pengecualian

- Data domain tenant menggunakan `organization_id`; parent/child mesti seorganisasi.
- Kebanyakan entity domain menggunakan UUID dan soft deletes.
- `users` menggunakan kolum PK bernama `uuid`, bukan `id`.
- `settings` ialah pengecualian legacy: integer auto-increment `id` dan tiada soft delete.
- `dashboard_metric_snapshots` juga menggunakan integer auto-increment `id` (`$table->id()`) dan tiada `organization_id`/soft delete.
- `squad_members` serta `draw_versions` tidak mempunyai soft delete; draw version ialah snapshot sejarah.
- `tournament_sport`, `sport_user` dan pivot RBAC tidak memerlukan model/soft delete biasa.
- `match_scoring_events` dipadam bersama result; score agregat kekal pada `results`.
- Jangan mengubah migration yang telah deployed. Tambah migration baharu untuk pembetulan.

## Data Workspace Yang Diaudit

Baris aktif: 1 organization, 1 session, 3 tournaments (Sukan Antara Fakulti 2026, SAF 2026 Fasa 1, SAF 2026 Fasa 2), 24 sports, 30 categories, 30 events, 8 participants, 248 event participants, 24 matches, 1 result dan 17 users. Database juga mempunyai 4 queued jobs, 0 failed jobs dan 898 activity logs. Angka ini ialah snapshot baca-sahaja 19 Ogos 2026 daripada pangkalan data yang disambungkan, bukan kontrak seed atau production guarantee. Snapshot asal 17 Ogos 2026: 1 tournament, 30 categories, 30 events, 0 results, 32 queued jobs dan 882 activity logs.

Lihat [ERD](erd.md), [migration guidelines](migration-guidelines.md) dan [audit penuh](../audits/2026-08-17-full-project-and-production-audit.md).
