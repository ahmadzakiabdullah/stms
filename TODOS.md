# TODOS

> Backlog baharu berdasarkan audit keseluruhan sistem pada 20 September 2026.
> Sumber rujukan: `CURRENT_STATE.md`, `ROADMAP.md`, `docs/architecture/`, `docs/database/` dan working tree semasa.

## Status semasa

- MVP web STMS sudah mempunyai asas Laravel + Inertia/React, multi-tenant, public portal, pengurusan peserta, pasukan, sukan, event, match dan keputusan.
- Production belum `GO`: preflight gagal pada konfigurasi production, database/Redis, mail, backup dan monitoring.
- Fokus backlog ini ialah menutup risiko release dan mengukuhkan MVP. Fasa masa depan seperti accreditation, live scoring, mobile app dan AI kekal ditangguhkan.
- Hierarki domain wajib dikekalkan: `Organization → Session → Tournament → Sport → Event → Match → Result`.
- Keputusan operasi semasa: Redis, SMTP/API mail dan email verification ditahan atas arahan pemilik sistem; item lain diteruskan apabila tidak memerlukan credential/provider sebenar.

## P0 — Release blockers production

### Ujian PHPUnit yang gagal pada `master` (ditemui 12 November 2026)

Run SQLite in-memory pada `master` (`de576d9e2`) gagal pada ujian berikut. Semua telah dibaiki pada branch `fix/mvp-transfer-hardening-20260922` (592/592 lulus secara lokal, 12 November 2026); CI MySQL perlu mengesahkan.

- [x] `DashboardTest::test_dashboard_snapshot_command_is_repeatable…` — punca: `TournamentFactory` sentiasa mencipta Session tambahan; factory kini mencipta Session secara lazy.
- [x] `HealthCheckTest::test_production_smoke_command_*` (2 ujian) — punca: output JSON satu baris hanya memenuhi satu `expectsOutputToContain`, dan satu URL berformat Markdown; ujian kini menyahkod JSON.
- [x] `PerformanceBaselineTest` — tiada N+1; query pendua trend dashboard dikongsi (56→54) dan bajet dinaikkan kepada dashboard 56 dan Reports 48 (didokumenkan dalam `docs/architecture/performance.md`).
- [x] `PublicPortalTest::test_public_athletes_directory_filters…` — punca: ujian tidak menetapkan `name_ms` yang dijangka.
- [x] `SecurityHeadersTest::test_csp_header_present_in_production` — `style-src 'unsafe-inline'` disengajakan sejak 24 September 2026 untuk inline style React; ujian dikemas kini (skrip kekal dilindungi nonce).
- [x] `EventTest::test_batch_delete_records_reason_and_summary_activity` — punca: ujian mencipta dua event dengan kategori sama; kini guna kategori berbeza.

### Runtime, configuration dan deployment

- [ ] Tetapkan `PRODUCTION_CONFIG_ENFORCE=true` dan luluskan `php artisan stms:release-preflight --json` dalam environment sebenar.
  Nota: preflight production pada 20 September 2026 berjaya berjalan dan mengesahkan database MySQL serta public organization/session lulus. Ia masih `error` kerana runtime menggunakan file session, database queue/cache, log mailer dan email verification `false`; backup berjadual serta health monitoring juga belum tersedia. `AppServiceProvider` akan menolak boot web/worker/Artisan biasa sehingga prerequisite dipenuhi. Command preflight dibenarkan boot dalam audit mode untuk melaporkan blocker.
- [x] Tetapkan timezone production kepada `Asia/Kuala_Lumpur` dan sahkan portal live masih HTTP 200 dengan timestamp +08:00.
- [ ] Gunakan Redis untuk session, cache dan queue; aktifkan secure session cookie.
- [ ] Sediakan worker queue yang diselia process manager serta scheduler yang dipantau.
- [ ] Tukar mailer daripada `log` kepada provider SMTP/API sebenar dan uji penghantaran email.
- [ ] Aktifkan email verification dan lengkapkan end-to-end flow reset password.
- [x] Tukar CSP daripada Report-Only kepada enforcing selepas semua violation diperiksa; kurangkan `unsafe-inline` secara berperingkat. Nonce untuk inline Ziggy/style elements dan polisi font self-hosted kini disediakan; `style-src-attr unsafe-inline` masih diperlukan untuk style attributes dinamik.
- [x] Bina dan deploy semula `public/build` selepas perubahan CSP/style, kemudian luluskan Playwright CSP smoke test pada asset live; CSS NProgress Inertia kini dibundle dalam `app.css` supaya tiada lagi `<style>` runtime tanpa nonce.
- [x] Matikan public registration secara eksplisit melalui `PUBLIC_REGISTRATION_ENABLED=false`.

### Backup, restore dan monitoring

- [ ] Sediakan database principal/schema-only yang mempunyai grant minimum untuk aplikasi.
- [ ] Jadualkan backup terenkripsi dengan retention policy, salinan off-host dan semakan freshness.
- [x] Lakukan restore drill pada environment terasing dan rekodkan sasaran RPO/RTO. (bukti: CURRENT_STATE — restore MySQL 8 terasing, RTO 7.699 s)
- [ ] Aktifkan health monitoring dengan token bukan kosong, external alert dan owner yang dinamakan.
- [x] Dokumentasikan runbook incident, rollback, worker queue, scheduler dan restore. (bukti: CURRENT_STATE; named owner/alert destination sebenar kekal P0)

### Cutover release

- [ ] Freeze release candidate dan semak semua perubahan tracked/untracked sebelum deploy.
- [ ] Jalankan migration, cache clear/warm, worker restart dan scheduler verification dalam urutan cutover.
- [ ] Jalankan smoke test authenticated, cross-tenant negative test, Playwright dan axe pada deployment sebenar. Partial unauthenticated smoke pada 23 September 2026 mengesahkan `GET /` dan `GET /up` di `https://saf.utem.edu.my` return HTTP 200; `stms:production-smoke` kini menyediakan evidence command untuk ulang HTTP smoke dan tokened `/health`. Authenticated/cross-tenant/Playwright/axe evidence masih diperlukan.
- [ ] Tag commit release dan simpan bukti preflight, smoke test, backup serta rollback readiness.

## P0 — Keselamatan authorization dan tenant isolation

### Faculty dashboard

- [x] Centralize separate start/end windows for event registration and officials/athletes at Session level; squad entry/import requires a confirmed registration, a closed event window, and an active squad window.
- [x] Lindungi route `/faculty/squad*` dengan middleware role dan semakan controller untuk faculty representative yang mempunyai participant; jangan bergantung pada `participant_id` sahaja.
- [x] Tambah negative tests untuk user biasa, user tanpa role, peserta lain dan organisasi lain.
- [x] Pastikan user yang auto-created melalui `ParticipantService::ensureUserLinked` tidak mendapat akses faculty sebelum role diberikan; akses route kini memerlukan role dan linked participant.

### Cross-tenant mutation

- [x] Scope `StoreTournamentRequest.organization_id` kepada organisasi user untuk semua user bukan super-admin; session dan sport kini mesti seorganisasi dengan tournament.
- [x] Jangan benarkan `UpdateParticipantRequest` menukar `organization_id` melalui payload client; validasi `session_id` dalam organisasi yang sama.
- [x] Audit mass assignment untuk `organization_id` dan parent foreign key: service layer kini mengunci tenant pada event, participant, registration, match, result, session, sport, user dan squad; parent relations mesti seorganisasi dan regression tests ditambah.
- [x] Pastikan super-admin mutation memilih tenant sasaran daripada event/match/tournament yang dipilih; operasi match/result tidak lagi bergantung pada `auth()->user()->organization` yang kosong.
- [x] Tambah invariant validation bahawa tournament/session/sport dan participant/session berada dalam organisasi yang sama.
- [x] Tambah HTTP tests untuk pola tenant A → tenant B dan payload isolation pada tournament/participant mutation.

### Public portal, activity log dan dokumen

- [x] Pilih session awam aktif terkini dalam `PUBLIC_ORG_SLUG`; pertukaran session tidak lagi memerlukan `PUBLIC_SESSION_SLUG`.
- [x] Selaraskan release preflight supaya `PUBLIC_ORG_SLUG` wujud dan mempunyai sekurang-kurangnya satu session aktif.
- [x] Tapis activity log tenant menggunakan `properties.audit.organization_id` untuk system activity; rekod tanpa causer yang tiada audit organization kini tidak dipaparkan kepada tenant.
- [x] Validasi session/sport pada upload dan select dokumen terhadap organisasi yang sedang aktif.
- [x] Simpan dan deliver dokumen mengikut partition tenant/session yang konsisten; `available`, upload dan select kini menggunakan canonical path tenant/session serta path legacy yang masih selamat.
- [x] Tambah tests untuk public session selection, null-causer activity log, dokumen organisasi lain dan shared-file path traversal/session isolation.

### User model dan schema

- [x] Jadikan `users.is_active` field rasmi: migration baharu, fillable/cast, factory, request/service, toggle UI dan regression test telah diselaraskan; akaun inactive ditolak semasa log masuk.
- [x] Jalankan migration incremental production (`php artisan migrate --force`) dan `php artisan optimize:clear`; smoke test login dummy kembali ke `/login` dengan HTTP 302 tanpa lagi 500 `is_active`.

## P1 — Quality gates dan dokumentasi

- [x] Reconcile inventory sebenar (12 November 2026): 176 routes, 80 migrations, 42 controllers, 48 Inertia pages dan 104 PHP test files; `npm run check:inventory` hanya menyemak routes/migrations/controllers/test files.
- [x] Kemas kini `CURRENT_STATE.md`, `README.md`, `docs/architecture/system-overview.md` dan inventory checks supaya tidak lagi menunjukkan angka lama; `docs/database/schema.md` tiada matriks inventori untuk dikemas kini.
- [x] Selaraskan arahan Composer production mengikut subcommand (`install --optimize-autoloader`, `dump-autoload --optimize`) dan tambah recovery langkah untuk stale package metadata/provider.
- [x] Review working tree: 15 perubahan yang belum commit semuanya berkaitan dengan release slice UI/UX, dokumentasi, E2E dan production schema verification; tiada perubahan package atau fail tidak berkaitan untuk diasingkan. Commit kekal sebagai langkah release berasingan.
- [x] Pulihkan dependency development lengkap supaya PHPUnit dan build native boleh dijalankan dalam environment CI yang konsisten. `composer install` dengan `require-dev` dipulihkan; PHPUnit 526/526, Pint, TypeScript, Vite build/budget dan audit dependency lulus pada runner lokal terasing 21 September 2026.
- [x] Jadikan gate release wajib: `php artisan test`, Pint, typecheck, inventory, tenant-bypass check, production build, budget, E2E, `composer audit` dan `npm audit`. Aggregator `Required quality gate` dan GitHub branch protection telah disahkan aktif; run `35555960111` lulus semua job dan PR #139 telah merged ke `master` (`4689e8e1`).
- [x] Ukur coverage daripada commit yang sama dan kekalkan sekurang-kurangnya baseline 74.5% sebelum menambah feature baharu. Artifact PCOV daripada master commit `7bddf3c8` (CI run `35556552952`) merekod **76.76% statement coverage (6,062/7,897)** dan lulus ratchet minimum 74.5%.
- [ ] Tulis Feature/Unit tests untuk setiap item P0 sebelum menandakan item selesai.

## P1 — Reliability, performance dan operability

- [x] Tetapkan metrics, threshold, owner dan escalation untuk error rate, latency, queue lag, failed jobs, DB saturation, Redis dan disk. Kontrak didokumenkan dalam `docs/architecture/monitoring.md`; alert delivery runtime kekal P0.
- [x] Tetapkan query budget untuk public pages dan admin tables; selesaikan N+1 serta index yang hilang berdasarkan profiling sebenar. `PerformanceBaselineTest` dan `stms:query-profile` (23 September 2026).
- [ ] Ukur dan tetapkan sasaran LCP, INP dan CLS untuk public portal pada mobile.
- [x] Dokumentasikan cache invalidation untuk session, schedule, results, ranking, documents dan localization (`docs/architecture/caching.md`).
- [x] Pindahkan export/import besar kepada queue dengan progress, retry, idempotency dan failure report. `DataTransfer` + `ProcessDataTransfer` dengan worker `data-transfer-worker`; bukti Redis/worker production masih belum ditutup.
- [x] Uji concurrency untuk draw, result entry, bulk import, correction dan conflict resolution (`ConcurrencyRegressionTest`); ujian multi-worker MySQL/Redis staging masih diperlukan.

## P1 — Public UI/UX dan accessibility

- [x] Satukan fixture pada halaman sukan awam dalam satu senarai mengikut nombor susunan; buang kumpulan tajuk pusingan dan kekalkan penapis kumpulan.
- [x] Jadikan dialog Event boleh discroll pada viewport pendek supaya venue tambahan tidak menyorokkan butang simpan.
- [x] Tambah susun semula jadual perlawanan dalam Draw Result (seret-lepas/anak panah), penyimpanan berkelompok dan nombor turutan berterusan; susunan dikunci selepas perlawanan bermula.
- [ ] Sahkan reorder jadual pada browser/staging dan pastikan sejarah draw memulihkan kod manual serta susunan asal.
- [ ] Sahkan aliran kod rasmi perlawanan dan penetapan gelanggang pada staging selepas migration `match_code`; pastikan penganjur boleh mengubah kod tanpa menukar nombor turutan.

- [x] Paparkan tarikh Fasa 1 dan Fasa 2 SAF 20 pada hero homepage mengikut tarikh yang ditetapkan; susun kad responsif dan kira detik ke fasa seterusnya.
- [x] Paparkan tarikh mula/tamat sebenar setiap event pada kad `/sports`, dengan julat tarikh responsif, pemformatan `Asia/Kuala_Lumpur` dan fallback jelas jika tarikh belum direkod.
- [x] Tukar butang Log in pada header awam kepada Dashboard apabila `auth.user` tersedia; gunakan pautan yang sama pada desktop dan menu mobile.
- [x] Paparkan maksimum jumlah atlet pada direktori sukan hanya untuk kategori `open_total`/`mixed_total`; kekalkan quota lain daripada rekod kategori tanpa mereka atau mengira nilai gantian.
- [x] Kosongkan cache direktori awam apabila kategori/kuota sukan ditambah, diubah atau dipadam supaya paparan mengikuti rekod sistem terkini.
- [x] Paparkan kad notifikasi tarikh pendaftaran pengurus dan pemain/pegawai di homepage, dipacu medan sesi aktif dan status semasa.
- [x] Besarkan maskot utama `pose-welcome.webp` pada hero homepage secara responsif.
- [x] Tambah maskot SAF 20 kecil pada semua 23 kad `/pengerusi-permainan`.

- [x] Seragamkan lebar container utama semua halaman public kepada `max-w-7xl` sejajar dengan header/menu; kekalkan max-width untuk long-form copy.
- [x] Pastikan semua 11 template awam menggunakan `PublicPageHero` dan breadcrumb shared; homepage mengekalkan tindakan, maskot dan poster sebagai kandungan hero.
- [x] Samakan hero dan breadcrumb halaman Jawatankuasa Induk/Pelaksana dengan `PublicPageHero` shared; kekalkan logo dan kandungan dokumen dalam kad halaman.
- [x] Selaraskan lapisan shared pada semua 11 template public serta semak kandungan khusus homepage, jadual, FAQ dan Downloads.
- [x] Lengkapkan halaman Muat Turun dengan enam PDF rasmi SAF 20 dan jadikan jawapan FAQ pautan tindakan ke Jadual & Keputusan atau Hubungi Kami.
- [x] Dahulukan tajuk, tarikh dan tindakan utama homepage sebelum poster; padatkan hero jadual, seragamkan tipografi seksyen awam dan umumkan hasil penapis kepada assistive technology.
- [x] Buang aksen jingga mendatar di atas hero homepage yang kelihatan seperti garis bawah menu.
- [x] Selaraskan warna default portal awam dengan banner SAF 20: navy, ungu/biru elektrik, merah dan jingga sambil mengekalkan permukaan kandungan cerah.
- [x] Samakan latar penuh kawasan header awam dengan warna gelap tema untuk mengelakkan jalur cerah di belakang menu.

- [x] Letakkan header awam dalam aliran dokumen, seragamkan jarak hero dan tambah ujian regressi supaya tajuk semua public page tidak bertindih dengan navigasi.
- [x] Tambah breadcrumb, carian dan empty states pada direktori fakulti/venue; tukar Tarikh Penting kepada paparan mudah baca pada skrin kecil.
- [x] Audit 19 guest routes dan seragamkan visual shell: hero, card, footer serta latar homepage statik tanpa animasi dekoratif. Inventori dan skop perubahan: `docs/design-system/public-page-inventory.md`.
- [x] Besarkan pose larian pada hero `/schedule` mengikut viewport tanpa crop.
- [x] Letakkan pose piala di standings, semangat di direktori atlet, tunjuk arah di venues, pose tunjuk di downloads dan pose rehat di maklumat am.
- [x] Pastikan imej maskot/ikon sukan public tidak terpotong, mempunyai bayang dan saiz yang jelas pada desktop serta mobile.
- [x] Paparkan pose maskot bendera pada seksyen “Competition overview” homepage.
- [x] Letakkan pose maskot thumbs-up di Contact, pose juara di standings, pose larian di Schedule dan pose bendera di General Information.
- [x] Paparkan maskot pose sambutan di hero homepage dan kekalkan kemajuan pertandingan pada panel di bawah hero.
- [x] Paparkan semua sukan pada homepage “Explore the sports” sebagai grid responsif dengan maskot besar daripada katalog.
- [x] Gunakan ikon yang dimuat naik/dikonfigurasi pada pengurusan sukan di direktori awam `/sports`; kekalkan ikon nama sebagai fallback dan invalidate cache portal selepas perubahan katalog.
- [x] Pastikan pilihan sukan dan kategori pada `/athletes` dihantar sebagai string supaya React tidak cuba memaparkan objek `{name, name_ms}`; naikkan cache ke v3 supaya payload lama dibuang. Label nama kekal asal tanpa terjemahan.
- [x] Paparkan roster panjang pada `/athletes` dalam dialog dengan carian, penapis atlet/pegawai, kiraan kategori dan kawasan skrol berasingan supaya kad serta halaman tidak memanjang.

- [x] Lengkapkan navigasi mobile/tablet supaya Competition dan Information tidak hilang berbanding desktop.
- [x] Redesign public Venues directory dengan kad venue yang boleh membuka jadual mengikut venue.
- [x] Redesign homepage public supaya state sebelum jadual diterbitkan mempunyai CTA jelas ke sukan, venue dan atlet.
- [x] Letakkan poster rasmi SAF 20, 2026 secara full-width dalam hero homepage, di atas tajuk “Sukan Antara Fakulti”, tanpa paparan banner berganda di bawah hero.
- [x] Selaraskan default warna dan gaya public page dengan banner SAF 20 2026 menggunakan palet navy, biru/ungu, merah dan oren yang kekal mudah dibaca.
- [x] Pastikan palet baharu mengatasi default theme lama yang tersimpan dalam Settings melalui fallback backend dan migration data yang selamat.
- [x] Tambah branding per-session dengan logo standard/inverse pada Session, public shell dan fallback logo organisasi.
- [x] Paparkan logo organisasi UTeM dan logo SAF session secara bersebelahan pada public header.
- [x] Ringkaskan public header kepada logo UTeM/SAF di atas dan nama session di bawah tanpa label “Official portal”.
- [x] Tambah maklumat Hadiah pada halaman General Information: 30 pingat emas, 30 perak dan 30 gangsa.
- [x] Redesign halaman Jawatankuasa Induk mengikut lampiran dengan logo UTeM/SAF dan susun atur jawatan dua kolum.
- [x] Selaraskan halaman Jawatankuasa Pelaksana dengan susun atur dokumen dan branding logo yang sama.
- [x] Paparkan dua peta venue SAF 20 pada `/venues` dengan galeri pratonton, modal zoom dan navigasi antara peta.
- [x] Paparkan enam borang/dokumen rasmi SAF 20 sebagai pautan muat turun pada `/general-information`.
- [x] Gunakan route `/public-files` untuk serving dokumen awam melalui Laravel apabila route `/storage` bertembung dengan route vendor/IIS.
- [x] Tambah tiga variant card public berasaskan visual SAF 20: gradient edge, stadium dark dan competition ticket.
- [x] Sediakan state loading, empty, stale, error dan permission untuk semua public routes. `PublicLayout` mengumumkan loading Inertia dan `aria-busy`; homepage serta semua halaman public mempunyai error state dengan retry, empty/stale/loading state yang relevan; permission state kekal backend HTTP 403/404 kerana route ini anonymous by design.
- [x] Gunakan komponen shadcn untuk filter, input, select, tabs, pagination, alert dan accordion secara konsisten. Public filter/search controls, athlete tabs/pagination, FAQ/roster disclosure, error alert dan refresh actions kini menggunakan primitive shared di `components/ui`.
- [x] Jalankan keyboard navigation, focus management, screen-reader labels dan axe pada semua public routes; production smoke Playwright lulus **6/6** pada 21 September 2026.
- [ ] Uji viewport mobile/tablet/desktop, zoom 200%, contrast, reduced motion dan touch target minimum 44px. Smoke production 1/1 lulus untuk viewport 390/768/1440px, reduced motion dan touch target; browser zoom 200% sebenar masih memerlukan verifikasi manual.
- [x] Tambah metadata SEO yang konsisten: title, description, canonical, Open Graph/Twitter, sitemap lengkap dan robots policy; tambah E2E regression check.
- [x] Sediakan metadata title/description/Open Graph/Twitter khusus route dalam HTML awal, termasuk locale, dan tunjukkan status fixture belum diterbitkan dengan pautan ke jadual umum, tarikh penting dan program sukan.
- [x] Elakkan tahun bercanggah pada label dokumen sukan awam dan sediakan pautan daripada event tanpa venue ke direktori venue.
- [x] Optimumkan aset utama public portal kepada WebP dan tukar modal peta kepada Radix Dialog dengan pengurusan fokus keyboard.
- [x] Tambah ruang atas 16px untuk semua hero public: hero bersama, homepage dan halaman jawatankuasa.
- [ ] Lengkapkan venue pada 23/30 event yang masih tiada lokasi dalam live data; gunakan nilai yang diluluskan dalam admin selepas venue setiap acara disahkan.
- [x] Semak alt text, external links, image loading dan fallback apabila asset atau public data gagal. `SafeImage` kini menyediakan fallback untuk branding, banner dan ikon sport; `ParticipantLogo` kembali kepada initials apabila logo gagal; external links menetapkan `noopener noreferrer`; regression E2E ditambah. Verifikasi browser zoom 200% masih manual dan kekal pada item viewport di atas.

## P1 — Authenticated UI/UX

- [x] Betulkan input tarikh mula/tamat event yang sebelum ini mengosongkan input semasa pengguna menaip; gunakan input tarikh native dan kekalkan tarikh secara berasingan bagi setiap event/sukan.
- [x] Sidebar dashboard menggunakan menu rata tanpa dropdown supaya semua menu yang dibenarkan kelihatan terus.
- [x] Samakan gap, padding dan tinggi item sidebar antara Dashboard dan semua authenticated pages.
- [x] Compactkan sidebar secara konsisten selepas spacing standard didapati terlalu besar.
- [x] Kurangkan lagi whitespace sidebar tanpa menurunkan target klik menu di bawah 44px.
- [x] Redesign dashboard mengikut workspace role: administration, competition operations dan reporting.
- [x] Tambah page Registration khusus wakil fakulti untuk mengurus pengurus dan pemain bagi setiap penyertaan yang disahkan, menggunakan service dan tindakan roster sedia ada.
- [x] Tambah trend platform berdasarkan snapshot harian sebenar dan filter analitik mengikut sesi/kejohanan; konfigurasi scheduler serta command snapshot tersedia.
- [x] Tambah kad dashboard admin untuk memantau pendaftaran pengurus dan pemain mengikut fakulti/sukan, berserta liputan roster aktif per penyertaan acara.
- [x] Ringkaskan dashboard melalui progressive disclosure untuk analitik/aktiviti sekunder dan dahulukan gabungan fakulti/sukan yang paling belum lengkap.

## P2 — Cadangan tambah baik produk

- [x] Tambah calendar view, print-friendly schedule dan export schedule/results yang mesra operasi. Calendar view dan print action pada `/schedule`.
- [x] Tambah bulk actions dengan preview, permission, audit trail dan undo/rollback apabila sesuai. Events batch delete, Event Participants batch approve/reject, batch register serta import dengan preview/report.
- [x] Wujudkan correction workflow untuk keputusan: draft → review → publish, termasuk reason dan audit log. Status `draft → submitted → approved → locked`; correction reason wajib untuk update/unlock approved result.
- [x] Sediakan operations dashboard untuk queue, failed jobs, data freshness, active sessions dan incident signal. Monitor operasi dalam Reports.
- [x] Jadikan format pertandingan, scoring, ranking dan tie-break configurable; jangan hardcode peraturan sukan. Ranking tie-breaker UI, draw format/pool size/qualifiers dan sport scoring profile; formula/rules engine penuh kekal future enhancement. Nota: tarikh Fasa 1/2 SAF masih di-hardcode dalam `resources/js/Pages/Public/Index.tsx`.
- [x] Tambah data quality checks untuk duplicate peserta, missing parent relation, orphan result dan invalid timeline (`DataQualityService`).
- [x] Tambah report comparison, export governance, retention/archive policy dan data ownership yang jelas.
- [x] Lengkapkan halaman reports dengan pecahan perlawanan mengikut kejohanan, refresh manual, amaran data separa, terjemahan status dan accessibility progress bar.
- [x] Sokong acara berasaskan catatan masa (format `timed`): rekod masa, kedudukan automatik, kelulusan rasmi, paparan awam dan pingat. Pingat acara liga juga dikira. Susulan: jadual acara tanpa lawan (persiapan trek, pendaftaran, sesi perlumbaan) dalam jadual awam; cubaan/heat berbilang; unit selain masa (jarak, mata).
- [x] Modul sijil digital Fasa 1 (diluluskan penyelenggara 11 Disember 2026, di luar milestone P0): sijil penyertaan/pencapaian per acara, muat turun fakulti, semakan awam dan pengesahan (ADR-013). Susulan: masukkan templat dan nama penandatangan sebenar; Fasa 3 sijil pegawai/urusetia.
- [x] Modul sijil Fasa 2 (11 Disember 2026): kod QR pengesahan pada PDF dan muat turun pukal ikut fakulti.
- [ ] Tambah penapis laporan mengikut sesi, kejohanan, sukan, tarikh dan status apabila keperluan operasi dimuktamadkan.
- [ ] Selepas MVP stabil, nilai REST API versioning, mobile/offline workflow, realtime updates, accreditation dan analytics berdasarkan keperluan sebenar.

## Definition of Done untuk setiap item berisiko tinggi

1. Kod, migration dan authorization disemak untuk tenant isolation.
2. Policy, Form Request, Service/Action dan regression tests lengkap.
 3. Semua quality gates lulus pada commit yang sama.
4. Dokumentasi, ADR atau `CHANGELOG.md` dikemas kini apabila kontrak/architecture berubah.
5. Bukti deployment sebenar tersedia; contoh konfigurasi sahaja tidak dikira sebagai selesai.
