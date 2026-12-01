# Changelog

All notable changes to the STMS project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),  
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Security
- `web.config`: fail dalam root projek tidak lagi dihidangkan/dijalankan terus; hanya fail dalam `public/` yang disenaraikan.
- Wakil fakulti dan dekan hanya boleh mengubah/memadam/menarik diri penyertaan fakulti sendiri; keputusan status (sahkan/tolak) melalui kebenaran baharu `decideStatus` yang tidak diberi kepada mereka. Dekan mesti mematuhi `canTransitionTo`. Borang pasukan (IC, matrik, telefon) terhad kepada fakulti pemilik dan pengurus.
- Admin-sport tidak lagi boleh memindahkan keputusan (`match_id`) atau perlawanan (`event_id`) ke sukan yang tidak diurusnya.
- SVG yang dimuat naik dengan nama bukan `.svg` kini tetap disanitasi; fail bukan imej ditolak. `logo_path_existing` terhad kepada logo organisasi sendiri dan fail hanya dipadam jika tiada rekod lain merujuknya.
- Pengguna yang dinyahaktifkan/dipadam dilog keluar pada permintaan seterusnya (`EnsureUserIsActive`).
- Respons `/storage`, `/public-files`, `/portal/storage` tidak lagi menghantar cookie session/XSRF; route `serve` disk `local` dimatikan (ia membayangi `PublicStorageController` dan mendedahkan `PUT storage/{path}`).
- Pelawat tanpa log masuk hanya menerima tetapan awam (logo, nama, `public_theme_*`, `secretariat_*`).
- Eksport Excel melindungi daripada formula injection (`App\Support\SpreadsheetCell`).
- Dependency: Laravel 13.44.1, PhpSpreadsheet 1.30.9 (XXE), svg-sanitize 1.1.1 (XSS), Symfony 7.4.2x/8.2, league/commonmark 2.10.10; `composer audit` bersih.

### Fixed
- Susun semula/resequence/rollback fixture tidak lagi gagal apabila event mempunyai perlawanan yang dipadam (`Fixture::parkTrashed()`); kod perlawanan yang dipadam boleh digunakan semula; ralat indeks unik dipaparkan sebagai ralat borang.
- Kod lalai perlawanan dijana di server (`App\Support\MatchCode`, cermin `matchNumber.ts`, vektor bersama `tests/fixtures/match-code-vectors.json`) dan kod tersuai yang bertembung dengan kod lalai perlawanan lain ditolak. Kod dipaparkan secara konsisten pada eksport, helaian perlawanan dan panel keputusan; cache awam dikosongkan selepas susunan berubah.
- Import skuad fakulti menyimpan fail dahulu sebelum diimport (ralat "Path must not be empty") dan tidak lagi memaparkan mesej exception kepada pengguna; padam ahli skuad mematuhi tetingkap pendaftaran.

### Added
- Pada halaman Draw Result, penganjur boleh menyeret perlawanan atau menggunakan anak panah untuk menyusun seluruh jadual; sistem menyimpan susunan dan menetapkan semula nombor turutan secara atomik. Kod manual dikekalkan, sementara kod automatik mengikuti nombor baharu. Perubahan dikunci selepas perlawanan bermula.
- Kod rasmi perlawanan boleh dijana daripada acara, disunting penganjur dengan semakan unik per acara, dan dipaparkan pada halaman perlawanan awam serta eksport. Medan nombor turutan kekal berasingan; borang perlawanan menyediakan kod, waktu dan gelanggang.
- Halaman awam `/medals` (`Public/Medals`, `PublicPortalService::medalsDirectory`, cache `public-medals:v1`): statistik hero (acara selesai, emas, perak, gangsa), jadual pingat penuh untuk setiap fakulti aktif (termasuk yang belum mendapat pingat, tanpa kedudukan) dengan pautan ke kontinjen, dan senarai pemenang pingat mengikut acara yang dikumpul ikut sukan dengan penapis (Semua / Selesai / Belum ditentukan) dan carian. Halaman dikemas kini automatik setiap 60 saat. Ditambah ke sitemap, menu dan footer; homepage kini memautkan "Lihat kedudukan penuh".
- Navigasi bawah untuk telefon (`PublicBottomNav`): Utama, Jadual, Pingat, Sukan.

### Changed
- Halaman sukan awam tidak lagi memecahkan senarai fixture mengikut pusingan; perlawanan dipaparkan sekali gus mengikut nombor susunan, dengan penapis kumpulan dikekalkan.
- Kod lalai perlawanan kini dijana daripada nama sukan dan kategori sebenar (cth. Badminton + Campuran → `BC9`); borang membezakan kod paparan daripada nombor turutan dan memaparkan ralat jika nombor turutan sudah digunakan.
- Menu awam disusun semula: Utama · Jadual & Keputusan · Pingat · Pertandingan (Sukan, Fakulti, Lokasi, Atlet & Pasukan) · Maklumat · Hubungi.
- Teks kecil (10–11px) di portal awam dinaikkan ke 12px dan teks putih berkontras rendah (55–60%) dinaikkan ke 75% supaya lebih mudah dibaca di luar.
- Homepage kini menyusun seksyen mengikut fasa pertandingan (tarikh fasa dalam `competitionPhases`): **sebelum** — banner, kemajuan, gambaran keseluruhan, sukan, kemas kini langsung, fakulti, pingat; **semasa** (atau bila ada perlawanan langsung) — kemas kini langsung terus di bawah hero, kemudian kemajuan, pingat, sukan, fakulti; **selepas** — pingat dahulu, kemudian keputusan. Panel tarikh pendaftaran dalam hero disembunyikan apabila kedua-dua tempoh telah tamat atau pertandingan sudah bermula. Countdown kini dikemas kini setiap 30 saat (bukan setiap saat) dan banner hanya di-preload apabila ia berada di bahagian atas. Komponen `MedalCard` yang tidak digunakan dibuang.
- Halaman awam `/sports` direfaktor kepada halaman sendiri (`Public/Sports`, `PublicPortalController::sports`, `PublicPortalService::sportsDirectory`) dan tidak lagi memuatkan payload homepage penuh (fixture, keputusan, pingat). `Public/Directory` dibuang. Reka bentuk baharu: statistik hero (sukan, acara, lokasi, hari pertandingan), carian sukan/kategori/lokasi, penapis kategori, isihan (nama, bermula paling awal, acara terbanyak), dan kad ringkas yang keseluruhannya satu pautan (ikon, nama dwibahasa, kategori, julat tarikh, lokasi, bilangan acara, tanda peraturan). Kuota skuad, tarikh/lokasi acara dan dokumen peraturan dipindah ke tab baharu "Maklumat acara" di `/sports/{slug}` (dibuka secara automatik sebelum undian). Data dicache di `public-sports:v1`; halaman sukan kini `public-sport:v2`.
- Halaman awam `/faculties` direfaktor kepada halaman sendiri (`Public/Faculties`, `PublicPortalController::faculties`, `PublicPortalService::facultyDirectory`) dan direka semula: statistik hero (fakulti, atlet, penyertaan acara, sukan), carian mengikut fakulti atau sukan, isihan (nama, atlet terbanyak, penyertaan terbanyak, kedudukan pingat), serta kad fakulti dengan logo, nama dwibahasa, kiraan atlet/pegawai/penyertaan, ringkasan pingat, cip sukan dan pautan "Lihat kontinjen" ke `/athletes?faculty=…`. Data dicache di `public-faculties:v1` dan dibersihkan bersama cache portal; hanya roster yang disahkan dan ahli aktif dikira. Kod fakulti dibuang daripada `Public/Directory`.
- Halaman awam `/venues` direfaktor kepada halaman sendiri (`Public/Venues`, `PublicPortalController::venues`, `PublicPortalService::venueDirectory`) dan tidak lagi memuatkan payload homepage penuh (fixture, pingat, cuaca). Reka bentuk baharu: statistik hero (lokasi, sukan, perlawanan, sedang berlangsung), carian lokasi/sukan, penapis sukan, isihan (nama, perlawanan seterusnya, perlawanan terbanyak), dan kad lokasi dengan lencana live, cip sukan, kiraan akan datang/selesai/acara, masa perlawanan seterusnya serta pautan ke jadual lokasi. Perlawanan tanpa venue mewarisi venue pertama acara (sama seperti halaman jadual); keputusan yang belum diluluskan tidak dikira. Peta venue kini boleh dilayari dengan kekunci anak panah. Data dicache di `public-venues:v1`. Komponen `PublicSearchInput` dikongsi oleh halaman fakulti dan lokasi.
- Bahagian "Live competition updates" di homepage direka semula sebagai komponen `PublicLiveUpdates`: bar ringkasan (Sedang berlangsung / Akan datang / Selesai), jalur perlawanan langsung, dan panel "Akan datang" serta "Keputusan terkini" dengan baris perlawanan padat (masa, sukan, logo pasukan, skor, venue). Notis amber dan sepanduk live berganda dibuang; auto-refresh tidak lagi menggantikan senarai dengan skeleton.
- Halaman sukan awam (`/sports/{slug}`) direka semula: statistik sukan dalam hero (acara, pasukan, perlawanan, selesai), pemilih acara bergaya segmented, kad acara dengan tarikh/venue/masa kemas kini dan bar kemajuan, serta tab "Kumpulan & kedudukan", "Perlawanan peringkat kumpulan" dan "Peringkat kalah mati". Senarai pasukan dan jadual kedudukan digabung dalam satu jadual setiap kumpulan; perlawanan dipaparkan sebagai baris padat mengikut pusingan dengan penapis kumpulan. Baris perlawanan dikongsi dengan homepage melalui komponen `PublicMatchRow`.
- Nama pemain dan pegawai kini dipaparkan dalam Title Case pada direktori awam, profil atlet, pendaftaran acara dan roster wakil fakulti; nilai asal dalam rekod tidak diubah.
- Tarikh Fasa 1 SAF 2026 pada kad pertandingan homepage dikemas kini kepada 4–6 Disember; Fasa 2 kekal 12–13 Disember.
- Hero homepage kini menunjukkan tarikh Fasa 1 dan Fasa 2 SAF 20 pada kad responsif, dengan kira detik ke fasa seterusnya.
- Kad acara pada `/sports` kini memaparkan tarikh pertandingan daripada rekod event dalam gaya ringkas dengan ikon kalendar dan julat tarikh tempatan.
- Header portal awam kini memaparkan Dashboard untuk pengguna yang sudah log masuk dan Log in untuk tetamu, termasuk dalam menu mobile.
- Direktori `/sports` kini hanya memaparkan “Max Total Athletes” untuk kategori kuota jumlah (`open_total`/`mixed_total`); kuota yang dipaparkan kekal berdasarkan rekod sistem.
- Cache direktori awam kini dibersihkan selepas kategori sukan ditambah, diubah atau dipadam supaya nama dan kuota terkini daripada sistem dipaparkan.
- Borang Event kini menggunakan input tarikh native supaya tarikh mula/tamat boleh ditaip atau dipilih tanpa input dikosongkan, dan setiap acara boleh mempunyai tarikh sendiri.
- Roster pada `/athletes` kini dibuka dalam dialog yang mempunyai carian nama, penapis semua/atlet/pegawai, kiraan kategori dan senarai skrol responsif.
- Homepage kini memaparkan kad notifikasi tarikh pendaftaran pengurus dan pemain/pegawai di bawah tarikh pertandingan dan kiraan detik; tarikh serta status dibaca terus daripada sesi aktif dan dikemas kini dalam Bahasa Malaysia atau English.
- Hotfix homepage disajikan oleh IIS pada 3 November 2026; HTML tanpa cache memuatkan `app-BNtaag30.js` dan menerima medan tarikh pendaftaran sesi.
- Sidebar Registration kini mempunyai page khusus `Managers & Athletes` untuk wakil fakulti, dengan senarai penyertaan, roster, tambah/padam ahli dan import template.
- Dashboard super-admin kini menyediakan trend harian daripada snapshot sebenar dengan filter sesi/kejohanan; scheduler menjalankan `stms:dashboard-snapshot` setiap hari pada 23:55.
- Dashboard admin kini mempunyai kad kemajuan roster mengikut fakulti dan sukan, dengan liputan event registration yang mempunyai pengurus dan pemain aktif; menghormati skop tenant dan filter sesi/kejohanan.
- Dashboard diringkaskan dengan paparan utama yang mendahulukan ringkasan dan kemajuan roster; analitik super-admin, aktiviti sukan/acara dan rekod sesi/kejohanan menggunakan bahagian buka-tutup. Senarai roster mengutamakan gabungan yang belum lengkap dan boleh dikembangkan.
- Halaman `/athletes` kini memaparkan nama fakulti BM dalam dropdown, menyokong carian nama fakulti BM, menggunakan filter fakulti merentas tab pasukan/atlet, dan mempunyai fallback ralat direktori yang diterjemahkan.
- Fix React #31 pada `/athletes`: pilihan sukan dan kategori kini dihantar sebagai senarai nama string yang sepadan dengan kontrak komponen; cache direktori dinaikkan ke `public-athletes:v3` supaya props lama dibuang. Nama sukan/kategori kekal seperti yang disimpan tanpa translate.
- Halaman lupa kata laluan kini mempunyai pautan jelas `Kembali ke log masuk` selepas borang reset dihantar.
- Halaman login kini memaparkan maskot `pose-welcome.webp` secara responsif di sisi kad login pada desktop dan di bawah logo pada telefon.
- Halaman login kini memaparkan logo UTeM bersebelahan logo SAF tanpa mengubah background atau susun atur asal.
- Notifikasi lama kini diperkaya semula daripada rekod peserta/keputusan semasa page dibuka, supaya nama fakulti BM turut berfungsi untuk data yang telah wujud sebelum medan `name_ms` ditambah.
- Halaman `/notifications` kini menterjemah tajuk, filter, jenis/severity dan mesej notifikasi mengikut bahasa pilihan; notifikasi baharu turut menyimpan nama BM peserta untuk fallback yang lebih baik.
- Halaman `/reports` kini memaparkan pecahan perlawanan mengikut kejohanan, menyokong refresh manual, amaran data separa, format tarikh ISO, nama peserta Bahasa Malaysia dan label status yang diterjemahkan.
- Progress bar laporan kini mempunyai metadata accessibility dan ujian backend memastikan breakdown kejohanan dihantar mengikut tenant.
- Maskot utama `pose-welcome.webp` pada hero homepage dibesarkan sehingga 560px pada desktop dan diskalakan untuk skrin lebih kecil supaya lebih menonjol sebagai identiti SAF 20.
- Halaman `/pengerusi-permainan` kini memaparkan maskot SAF 20 kecil pada setiap satu daripada 23 kad untuk memudahkan imbasan visual.
- Container kandungan public diseragamkan kepada `max-w-7xl` seperti header/menu; blok teks panjang kekal dibatasi untuk keselesaan membaca.
- Homepage kini menggunakan `PublicPageHero` dan breadcrumb shared seperti semua halaman awam lain, sambil mengekalkan CTA, maskot dan banner SAF.
- Halaman Jawatankuasa Induk dan Jawatankuasa Pelaksana kini menggunakan hero dan breadcrumb shared seperti halaman maklumat lain; logo dikekalkan pada kad kandungan.
- Refine portal awam merentasi 11 template melalui layout/hero/tipografi shared, dengan penambahbaikan khusus pada homepage, jadual, FAQ dan muat turun.
- Halaman Muat Turun kini memaparkan enam PDF rasmi SAF 20; pautan FAQ membawa pelawat terus ke jadual/keputusan atau urus setia.
- Homepage kini mendahulukan tajuk, tarikh dan CTA sebelum poster; hero jadual lebih padat, masa dipaparkan konsisten dalam waktu Malaysia dan tajuk seksyen awam diseragamkan.
- Aksen jingga mendatar pada puncak hero homepage dibuang supaya ia tidak kelihatan seperti sempadan bawah menu.
- Palet default tema portal awam dilaras mengikut banner SAF 20: navy gelap dan ungu/biru elektrik; aksen merah/jingga dikekalkan, latar kandungan kekal cerah.
- Jalur latar navigasi public kini mengikut warna gelap tema supaya ruang di belakang menu tidak menjadi putih.
- Header awam kini menggunakan aliran dokumen supaya tidak menindih kandungan; hero menggunakan jarak yang konsisten tanpa padding pampasan.
- Halaman public dalaman kini mempunyai breadcrumb; direktori fakulti/venue boleh dicari dan Tarikh Penting bertukar kepada senarai responsif pada skrin kecil.
- Gaya hero shared public portal dipermudah dan ruang navbar diperjelas; kad menggunakan elevasi minimum, footer mempunyai pautan berkelompok, active state navigasi lebih jelas, senarai sekretariat mesra telefon dan latar homepage tanpa animasi dekoratif.
- Jarak atas hero ditambah 16px pada semua halaman public, termasuk homepage, untuk memberi ruang yang lebih selesa di bawah navbar.
- Poster hero, maskot awam dan peta venue kini menggunakan aset WebP yang dioptimumkan; PNG/JPEG asal dikekalkan untuk sumber kualiti.
- Dialog peta venue kini menggunakan Radix Dialog untuk pengurusan fokus/keyboard dan target butang minimum 44px.
- Jadual awam kini menunjukkan status fixture belum diterbitkan bersama tarikh pertandingan dan pautan ke jadual umum rasmi, Tarikh Penting serta Program Sukan; public HTML menerima metadata awal khusus route/locale.
- Event sukan tanpa venue kini memaut ke direktori venue; label dokumen awam menggugurkan tahun apabila ia bercanggah dengan tahun dalam nama fail.
- Maskot larian pada hero `/schedule` dibesarkan untuk desktop dan telefon tanpa memotong imej.
- Pose maskot baharu kini muncul pada Medal standings, Athletes & Teams, Venues, Downloads dan General Information; semua asset diletakkan dalam `public/images/mascots`.
- Semua imej maskot dan ikon sukan public kini dikekalkan sepenuhnya tanpa crop, dibesarkan mengikut ruang dan diberi bayang lembut.
- Pose maskot bendera turut dipaparkan pada seksyen “Competition overview” homepage.
- Pose maskot thumbs-up, juara, larian dan bendera kini muncul pada halaman Contact, medal standings, Schedule dan General Information; imej tersedia daripada `public/images/mascots` untuk deployment.
- Homepage hero kini menggunakan maskot pose sambutan di sebelah tajuk sebagai asset statik dalam `public/images/mascots`; kemajuan pertandingan dan perlawanan seterusnya dipindahkan ke panel bawah hero.
- Homepage “Explore the sports” kini memaparkan semua sukan dalam grid responsif dengan maskot besar yang dipusatkan pada kad.

### Fixed
- Borang tambah/sunting Event kini mengehadkan tinggi dialog dan menyediakan scroll menegak supaya butang Simpan tidak terpotong apabila senarai venue panjang.
- Kiraan pingat (`MedalTallyRankingStrategy`) kini hanya mengira keputusan final/gangsa yang rasmi (`approved`/`locked`). Sebelum ini keputusan `draft`/`submitted` sudah memberi pingat di homepage walaupun skornya disembunyikan. Ini juga mempengaruhi halaman ranking pentadbiran dan eksport pingat.
- Peratus kemajuan pertandingan di homepage tidak lagi terhad kepada 12 perlawanan selesai: `completed_matches` kini dikira dengan query berasingan, bukan daripada senarai keputusan yang dihadkan. Cache homepage dinaikkan ke `public-portal:v17`.
- Direktori `/sports` kini menghantar locale ke kad sukan dengan betul supaya pemformatan tarikh tidak menghasilkan `ReferenceError: locale is not defined`.
- Faculty and event registration pages now safely render bilingual names when `name` arrives as a `{name, name_ms}` object, preventing React error #31.
- Sport document uploads now fall back to the uploaded file pathname when PHP cannot resolve its real path, preventing a 500 while streaming the file into public storage.
- Quality gate repository dipulihkan: Pint diformat semula, carian organisasi untuk log aktiviti menggunakan `withTrashed()` dan bukan bypass global scope, `stms:dashboard-snapshot` didaftarkan sebagai bypass tenant yang dibenarkan, dan runtime React/Inertia/i18n dipecah kepada chunk berasingan supaya setiap chunk berada di bawah bundle budget 400 KB.
- `docker/supervisord.conf` kini menjalankan `data-transfer-worker` (`queue:work data-transfers --queue=data-transfers --timeout=900`); sebelum ini tiada worker memproses import/export bergilir dalam Docker. Runbook operasi juga menggunakan arahan worker yang betul.
- Ujian import skuad fakulti kini menetapkan tetingkap pendaftaran skuad yang terbuka dan menjangka redirect ke `faculty.registrations`; ujian tarikh event membandingkan melalui cast model supaya lulus pada MySQL dan SQLite.
- Lapan ujian PHPUnit yang gagal pada `master` dibaiki: `TournamentFactory` mencipta Session secara lazy (tiada sesi tambahan), ujian `stms:production-smoke` menyahkod output JSON, ujian CSP mengikut polisi `style-src 'unsafe-inline'` yang disengajakan, data ujian atlet/event dibetulkan, dan bajet query dashboard/Reports dikemas kini kepada 56/48 selepas query trend pendua dibuang.
- Dokumentasi diselaraskan dengan kod semasa (inventori, tarikh Fasa 1/2 Disember 2026, status CSP/keselamatan, model dan jadual baharu, matriks navigasi, worker queue); dokumen lapuk dipindahkan ke `docs/archive/`.
- Direktori sukan awam menggunakan ikon daripada rekod sukan yang diuruskan, dengan fallback ikon sedia ada apabila imej tidak tersedia. Cache portal dibersihkan selepas sukan ditambah, dikemas kini atau dipadam.

- **24 Sep 2026 — Public card variants:** Menambah tiga gaya kad semantik berasaskan tema SAF 20: `default`, `primary` dan `secondary`.

- **24 Sep 2026 — Public document delivery:** Membetulkan pautan PDF borang supaya menggunakan route unik `/public-files` dan fallback Laravel, mengelakkan konflik dengan route vendor `/storage` pada IIS.

- **24 Sep 2026 — Student forms & documents:** Menambah enam PDF SAF 20 ke `public/documents/forms` dan memaparkan seksyen muat turun dwibahasa pada halaman General Information.

- **24 Sep 2026 — Interactive venue maps:** Menambah dua peta venue SAF 20 ke halaman `/venues` melalui `public/images/venues`, dengan kad pratonton, paparan modal, navigasi sebelumnya/seterusnya dan alt text dwibahasa.

- **24 Sep 2026 — Student committee page redesign:** Menyamakan halaman Jawatankuasa Pelaksana dengan layout dokumen Jawatankuasa Induk, termasuk logo UTeM/SAF dan susunan jawatan dua kolum.

- **24 Sep 2026 — Committee page redesign:** Menyusun semula Jawatankuasa Induk kepada layout dokumen berpusat dengan logo UTeM/SAF, jadual jawatan dua kolum, pegawai universiti dan senarai ahli jawatankuasa.

- **24 Sep 2026 — General information prizes:** Menambah seksyen Hadiah pada Maklumat Am dengan tawaran 30 pingat emas, 30 perak dan 30 gangsa, serta terjemahan English.

- **24 Sep 2026 — Public header hierarchy:** Mengalih keluar label “Official portal” dan menyusun logo UTeM + SAF di atas nama “Sukan Antara Fakulti”.

- **24 Sep 2026 — Public header session logo:** Public header kini memaparkan logo organisasi UTeM dan logo SAF session secara bersebelahan, dengan divider dan inverse variant untuk latar gelap.

- **24 Sep 2026 — Session branding:** Sessions kini menyokong upload logo standard dan inverse, dengan varian session digunakan pada public header/footer dan fallback kepada branding organisasi.

- **24 Sep 2026 — Theme defaults propagation:** Selaraskan fallback backend dan migrasi setting lama supaya palet SAF baharu benar-benar dihantar ke public page, termasuk tenant yang sudah mempunyai rekod warna lama.

- **24 Sep 2026 — SAF 20 visual theme:** Menyesuaikan default public theme dengan identiti banner SAF 20 2026 menggunakan midnight navy, biru elektrik/ungu, merah dan oren, serta latar kad yang lebih lembut.

- **24 Sep 2026 — Hero poster:** Memindahkan poster rasmi SAF 20, 2026 ke hero homepage dalam format full-width, tepat di atas tajuk “Sukan Antara Fakulti”, dan menghapuskan paparan banner berulang selepas hero.

- **23 Sep 2026 — Split registration windows:** Sessions now support separate start/end windows for event registration and officials/athletes registration. Faculty squad changes require Dean approval, a closed event-registration window, and an active squad-registration window.

### 23 September 2026 — Centralize faculty registration deadline

- Added a Session-level `registration_deadline` shared by all sports and events in the session.
- Added the deadline field to Session create/edit UI and removed per-event deadline editing from the Events UI.
- Faculty event registration now respects the Session deadline; squad registration/import requires both a confirmed event registration and a closed Session registration window.
- Updated faculty registration UI to show the global deadline and use the Session deadline for event status display.

### 22 September 2026 — Start bulk-action and ranking configurability hardening

- Added a dedicated Form Request for Events batch deletion with required reason, UUID validation and batch size limits.
- Updated the Events batch-delete flow with selected-event preview, mandatory operator reason, same-organization enforcement and activity-log summary metadata.
- Updated Event Participants batch approve/reject with selected-registration preview, mandatory reject reason, mixed-organization protection and activity-log summary metadata.
- Updated batch event registration with selected-event preview for eligible/already registered/deadline-passed events and activity-log summary metadata for registered/skipped outcomes.
- Added activity-log summary metadata for participant import confirmation and event-registration CSV import, including created/error counts and failure reports.
- Replaced free-text ranking tie-breaker entry with ordered, validated field selection for points, win-rate and medal-tally strategies.
- Tightened ranking rule validation so points and win-rate tie-breakers cannot contain duplicate fields.
- Added Event draw configuration for qualifiers per pool alongside format and pool size, including backend validation and Events list visibility.
- Added configurable Sport scoring profiles with score unit, max score, draw policy and allowed individual scoring event types; result recording now enforces configured score limits, draw policy and event type allow-lists.
- Added Reports governance panels for 7-day report comparison, 30-day export governance, retention/archive policy and data ownership, backed by tenant-scoped DataTransfer and activity metrics.
- Added a post-MVP capability evaluation matrix covering REST API versioning, mobile/offline workflow, realtime updates, accreditation and analytics, including start triggers, MVP non-goals and sequencing guidance.
- Switched Reports quick Excel exports to the queued DataTransfer flow with status polling, progress display, failure reporting and ready-file download links.
- Switched participant and event-registration imports to queued DataTransfer UI flows with JSON queue responses, status polling, progress bars, failure reporting and refresh actions.
- Added DataTransfer regression coverage for JSON queued participant and event-registration imports returning polling-ready transfer status payloads.
- Added a read-only `stms:query-profile` Artisan command and performance documentation for collecting MySQL EXPLAIN evidence on representative public schedule, results, event-registration and Reports governance query paths.
- Recorded live MySQL query-plan evidence for organization `utem`; representative paths returned low row counts with `ref`/`eq_ref` joins, so the query-budget P1 item is closed without adding speculative indexes.
- Expanded the production operations runbook with incident evidence commands, rollback go/no-go checks, worker/scheduler supervision requirements, restore-drill records and release evidence pack guidance.
- Recorded 23 September 2026 production preflight evidence: MySQL and public portal checks passed, health check showed healthy database/cache/queue/disk with no pending or failed jobs, and scheduler listed the five-minute health check; release remains blocked by production config enforcement, Redis, non-log mailer, scheduled backup and health monitoring activation.
- Added `stms:production-smoke` for repeatable deployed HTTP smoke evidence, including homepage, `/up` and optional tokened `/health`; recorded partial production HTTP smoke evidence for `https://saf.utem.edu.my/` and `/up`, both returning HTTP 200.
- Hardened production smoke URL parsing for pasted Markdown links and documented PHP cURL CA bundle requirements for TLS-verified smoke evidence.
- Added regression coverage for missing reason, audited deletion/status/register summaries and mixed-organization rejection.
- Verified PHP syntax for the changed PHP files and TypeScript typecheck; PHPUnit/Pint could not run in the current network vendor workspace because development binaries are not installed there.

### 22 September 2026 — Promote P2 product improvements into Reports and public schedule

- Added a public schedule Calendar view, print action and print-friendly schedule header while keeping the existing list, filters and public schedule/result data contract.
- Added Reports operations monitoring for queue pending/failed counts, data freshness, active domain/application sessions and incident signal from repository health checks.
- Added tenant-scoped data quality checks for duplicate participants, missing parent relations, orphan results and invalid timelines.
- Required correction reasons when updating approved results or unlocking locked results; reasons are recorded in activity log properties.
- Added feature coverage for Reports operations/data-quality payloads and correction-reason enforcement.
- Verified SQLite PHPUnit 563/563 (2,791 assertions), Pint, TypeScript, Vite build, bundle budget, inventory, tenant-bypass and dependency audits on the isolated runner.

### 22 September 2026 — Harden asynchronous transfers and verify the working tree

- Added requester-only transfer policies, current-permission checks, tenant-aware queue middleware, scoped failure callbacks and private tenant file partitions.
- Serialized idempotency creation and rejected key reuse across requesters/types/payloads; added overlap protection and a dedicated queue connection with a retry interval longer than its timeout.
- Added Form Requests and JSON exception responses for export queue/status endpoints, plus feature/unit regressions for access, worker context, retries and import isolation.
- Reused the public event catalog for counts, names and venues to meet the existing query budget without increasing its threshold.
- Restored development dependencies on an isolated local runner; full SQLite PHPUnit passed 559/559 (2,738 assertions), Pint, TypeScript, tenant-bypass, Vite build/budget and Composer/npm audits passed. Updated stale English-locale Contact/navigation assertions; Playwright passed 22 cases in the full run and the remaining two in a focused rerun. Production operations remain on hold.

### 21 September 2026 — Add asynchronous data-transfer contract

- Added tenant-scoped `DataTransfer` records and a retryable queue job for large Excel exports and participant/event-participant imports.
- Added progress, idempotency, row-level failure reports, status polling and private output download endpoints.
- Kept synchronous transfer routes available while the UI polling flow and production queue worker are migrated.

### 21 September 2026 — Add P1 concurrency regression coverage

- Added deterministic race-regression tests for draw fixture generation, result entry/approval/correction, bulk registration import, and match schedule conflicts.
- Added event/match/result row locking and transaction-local conflict validation so duplicate requests cannot silently create duplicate state.
- Documented the remaining requirement for a real multi-worker MySQL/Redis staging run.

### 21 September 2026 — Correct public Malay home label

- Changed the public navigation and footer home label from `Tuan Rumah` to `Utama` in Bahasa Malaysia without changing match terminology such as home team.

### 21 September 2026 — Localize Information submenu labels

- Added English labels for the Information submenu while retaining the official Bahasa Malaysia names in the BM locale.

### 21 September 2026 — Complete public navigation localization

- Added dedicated public navigation labels for Schedule & Results and Contact so the BM locale displays `Jadual & Keputusan` and `Hubungi`.

### 21 September 2026 — Strengthen P1 reliability baselines

- Added repository query-budget regression coverage for the public homepage, public schedule and authenticated Events index.
- Documented metric thresholds/owners/escalation and a tenant-scoped cache invalidation matrix; production alert activation remains held with the P0 runtime work.

### 21 September 2026 — Refresh public typography

- Kept Geist for public body text, navigation and headings so long titles remain readable.
- Limited locally bundled Barlow Condensed 700/800 to display numbers and selected sport-oriented accents.

### 21 September 2026 — Complete public portal localization

- Added English/Bahasa Malaysia content switching for the General Information, Main Committee, Student Executive Committee, Game Chairpersons and Important Dates pages.
- Localized the Contact secretariat table headings, roles and staff labels while preserving official names, sports and venue names.
- Reused the existing EN/MS locale switcher, session/cookie persistence and public translation dictionary.

### 21 September 2026 — Standardize public card design

- Added a shared `public-card` visual treatment based on the Venues directory card.
- Applied the same rounded layout, soft shadow, border highlight, hover lift and decorative accent to public information, directory, athlete, fixture and contact cards.

### 21 September 2026 — Simplify Information submenu

- Removed About, Download, News and FAQ from the public Information submenu.
- Kept the corresponding pages and routes available for direct access; the submenu now focuses on the active SAF information pages.

### 21 September 2026 — Enrich sports programme information

- Added event-level male, female and official quota information to the public Sports page.
- Added configured event venues to each public sport card, sourced from the existing `SportCategory` and `Event` data.
- Added a feature regression test for the public quota and venue payload.

### 21 September 2026 — Add secretariat game contacts

- Added the Sekretariat section to the public Contact page.
- Added 23 sport-event coordinator and chairperson entries with public phone links.

### 21 September 2026 — Add important dates page

- Added the public Tarikh Penting page under the Information submenu.
- Added the supplied meeting, preparation, registration and event schedule for SAF 2026.

### 21 September 2026 — Add game chairpersons page

- Added the public Pengerusi Permainan page under the Information submenu.
- Added the supplied chairperson, technical and referee requirements for all listed games.

### 21 September 2026 — Add student committee page

- Added the public Jawatankuasa Pelaksana page under the Information submenu.
- Added the supplied student committee roles, faculty representatives and volunteer task assignments for the 2025 faculty sports championship.

### 21 September 2026 — Add committee page

- Added the public Jawatankuasa Induk page under the Information submenu.
- Added the supplied committee, university representative and committee member listings for the 2025 faculty sports championship.

### 21 September 2026 — Add general information page

- Added the public General Information page under the Information submenu.
- Added the supplied SAF 2026 eligibility, participant registration and team participation requirements.

### 21 September 2026 — Reorder Information submenu

- Reordered the Information submenu to About, Download, News and FAQ.

### 21 September 2026 — Reorder public navigation

- Moved Information to the second public menu position after Home.
- Kept Contact as the final public menu item and synchronized the order across desktop and mobile navigation.

### 21 September 2026 — Standardize public shadcn controls

- Added shared shadcn/Radix wrappers for public tabs, pagination, accordion and alert patterns.
- Replaced remaining raw public filter inputs, clear actions, athlete tabs/pagination, FAQ/roster disclosures and refresh/error controls with shared UI primitives.
- Kept the public controls keyboard-accessible and tenant-theme compatible without adding a new UI framework.

### 21 September 2026 — Complete public route data-state coverage

- Standardized public loading announcements through `PublicLayout` with `aria-busy` during Inertia navigation.
- Added homepage error rendering and consistent retry actions across public error states; stale notices now ignore invalid timestamps safely.
- Added Malay translations for shared loading and retry labels, and documented that anonymous public routes use backend 403/404 handling instead of an in-page permission state.

### 21 September 2026 — Harden public image fallbacks and external links

- Added a shared `SafeImage` component with graceful fallback rendering for public branding, the homepage banner and sport icons.
- Participant logos now fall back to initials when a stored image cannot load; decorative/meaningful image alt attributes are covered by browser regression checks.
- Added `noopener noreferrer` to links opened in a new tab and E2E checks for external-link safety, missing alt attributes and persistent broken images.
- Browser zoom at 200% remains a manual verification item because no controllable browser target was available in the local session.

### 21 September 2026 — Lock connected-CI coverage baseline

- Measured PCOV coverage from the exact master commit `7bddf3c8` using CI run `35556552952`: **76.76% statement coverage (6,062/7,897)**.
- Recorded the 74.5% minimum as the maintained coverage ratchet; the required quality gate passed with this baseline.
- Production P0 runtime and cutover work remains on hold.

### 21 September 2026 — Add aggregate required quality gate

- Added a `Required quality gate` CI job that waits for secret scanning, dependency audits, Pint, PHPUnit, coverage, frontend build/budget and browser E2E.
- The aggregate check fails on any failed, cancelled or skipped prerequisite, providing one status check for GitHub branch-protection configuration.
- GitHub branch protection now requires `Required quality gate`; PR #139 was merged after run `35555960111` passed all gates. Production P0 work remains on hold.

### 21 September 2026 — Resume repository quality-gate verification

- Reconciled the live inventory to 163 application routes across `CURRENT_STATE.md`, `README.md`, `TODOS.md` and `docs/architecture/system-overview.md`.
- Restored missing Composer development dependencies and verified the isolated suite at **526/526 tests (2,577 assertions)**, Pint, TypeScript, Vite build/budget, tenant-bypass and dependency audits.
- Corrected the remaining Pint `concat_space` finding in `SecurityHeaders` without changing CSP behavior.
- Kept PCOV/Playwright and all production runtime/cutover items open until a suitable CI/deployment environment provides exact-candidate evidence.

### 21 September 2026 — Standardize public SEO metadata and crawler policy

- Consolidated public title, description, canonical, Open Graph and Twitter card metadata in the shared public layout.
- Marked Blade fallback description/canonical tags as Inertia-managed so page-specific SEO values do not create duplicate tags.
- Added `/robots.txt` with authenticated-route exclusions and a canonical sitemap reference.
- Extended `/sitemap.xml` to include public news, downloads and FAQ pages; added feature and Playwright regression coverage.

### 21 September 2026 — Resolve public accessibility findings

- Enlarged public sport-document links to meet the axe target-size check and added a visible keyboard focus ring.
- Updated the shared shadcn button primitive to forward refs, restoring focus to the mobile menu trigger after Escape.
- Tightened public navigation E2E selectors and excluded the separate `Log in` action from the navigation parity list.

### 21 September 2026 — Verify public production build and accessibility smoke

- Vite production build berjaya: 4,119 modules transformed, selesai dalam 1.76 saat.
- Playwright public smoke production lulus **6/6** termasuk axe serious/critical, keyboard navigation, focus management, menu parity, locale switching, overflow dan CSP checks.
- Warning dependency `dlv` tentang invalid `main` field tidak menghalang build dan tidak menghasilkan failure.

### 21 September 2026 — Preserve public touch targets at tablet width

- Public mobile trigger dan hero CTA kini mengekalkan minimum `44px` pada tablet; sebelum ini responsive `sm:min-h-0` mengecilkannya kepada 36px.
- Responsive smoke production lulus **1/1** untuk mobile/tablet/desktop, reduced motion dan touch target checks.

### 20 September 2026 — Allow release preflight to report enforced config blockers

- Production configuration enforcement remains fail-closed for web requests, workers and ordinary Artisan commands.
- `stms:release-preflight` can now boot in audit mode and report every invalid production prerequisite instead of failing before its JSON/table output is generated.

### 20 September 2026 — Capture production release preflight evidence

- Production preflight berjaya mencapai semua checks: database MySQL dan public organization/session lulus.
- Release kekal `error` secara jujur kerana Redis, real mail transport, scheduled backup dan health monitoring belum dikonfigurasi.

### 20 September 2026 — Extend public data states

- Directory fakulti kini mempunyai empty state khusus apabila tiada fakulti diterbitkan.
- Homepage, directory, contact, information dan athlete profile kini menggunakan notis stale-data yang sama dengan schedule/athlete directory.

### 20 September 2026 — Expand public accessibility smoke coverage

- Added axe checks for all public routes: home, schedule, athletes, sports, faculties, venues, contact, news, downloads, FAQ and about.
- Added keyboard regression coverage for mobile menu focus entry, Escape restoration and focus wrapping.

### 20 September 2026 — Verify production user active-state migration

- Migration production dijalankan dengan `php artisan migrate --force` dan cache/config/views dibersihkan melalui `php artisan optimize:clear`.
- Smoke test login dengan credential dummy kembali ke `/login` melalui HTTP 302, mengesahkan regression `Unknown column 'is_active'` tidak lagi direproduksi.

### 20 September 2026 — Tighten sidebar whitespace

- Kurangkan lagi padding luar, gap seksyen dan padding horizontal/vertical item sidebar.
- Kekalkan minimum `44px` untuk setiap pautan menu dan logout.

### 20 September 2026 — Compact authenticated sidebar spacing

- Kurangkan gap, padding dan tinggi item sidebar secara seragam pada Dashboard dan semua module pages.
- Kekalkan target klik minimum 44px untuk menu dan logout sambil menambah kapasiti menu yang kelihatan.

### 20 September 2026 — Normalize authenticated sidebar spacing

- Dashboard kini menggunakan gap, padding dan tinggi menu yang sama seperti `/manage/matches` dan page authenticated lain.
- Dibuang `compactDesktop` route-specific spacing yang menyebabkan sidebar Dashboard kelihatan lebih rapat.

### 20 September 2026 — Role-aware authenticated dashboard

- Dashboard generic kini mempunyai hierarchy berbeza untuk administration, competition operations dan reporting.
- Admin Sport menerima KPI matches/results serta CTA terus ke matches dan results; pautan analytics yang tidak dibenarkan dibuang.
- Faculty Representative dan Dean kekal menggunakan dashboard workflow khusus mereka seperti routing backend sedia ada.

### 20 September 2026 — Simplify authenticated sidebar navigation

- Dashboard sidebar kini menggunakan menu rata tanpa dropdown; semua menu yang dibenarkan kelihatan terus pada desktop dan mobile.
- Kekalkan role filtering, active-route indicator dan spacing compact pada dashboard.

### 20 September 2026 — Redesign public homepage pre-fixture experience

- Homepage kini menyesuaikan CTA utama mengikut ketersediaan jadual; sebelum fixtures diterbitkan, pengguna dibawa ke program sukan.
- Panel hero tidak lagi memaparkan progress `0%` tanpa konteks; ia menerangkan status penerbitan jadual dan mengekalkan maklumat competition yang sebenar.
- Tambah quick-access hub responsive ke sports programme, venue directory dan Athletes & Teams untuk menjadikan homepage berguna sebelum jadual tersedia.

### 20 September 2026 — Lengkapkan navigasi awam mobile

- Menu mobile/tablet kini turut memaparkan seksyen `Competition` dan `Information` bersama pautan anaknya seperti desktop.
- Desktop dan mobile kini menggunakan struktur pautan/kumpulan yang sama; tambah regression check Playwright yang membandingkan semua pautan kedua-dua viewport.
- Sub-menu desktop kini keluar di bawah `Competition` dan `Information` apabila klik, hover atau keyboard focus, dengan petunjuk anak panah yang jelas.

### 20 September 2026 — Redesign public Venues directory

- Redesigned `/venues` dengan layout directory yang lebih jelas: hierarchy lokasi, numbered venue cards, visual map-pin treatment, empty state dan CTA ke schedule.
- Setiap venue kini deep-link ke `/schedule?venue=...`, dan halaman schedule membaca filter venue daripada query string.

### 20 September 2026 — Enforce CSP after live browser verification

- Enabled the enforcing `Content-Security-Policy` header in production after rebuilding the live frontend bundle and passing the public-page Playwright CSP smoke test with zero browser violations.

### 20 September 2026 — Prepare CSP for nonce-based enforcement

- Added a per-response CSP nonce for the inline Ziggy route bootstrap, so enforcing `script-src 'self'` does not break route helpers.
- Added nonces for HTML style elements and isolated dynamic React style attributes under `style-src-attr`.
- Removed unused Bunny Fonts sources from the CSP.
- Disabled Inertia's runtime NProgress CSS injection and moved its styles into the bundled application stylesheet, removing the remaining un-nonced `<style>` violation.
- Added a Playwright regression check for browser-reported CSP violations, with an optional `E2E_USER_AGENT` override for gateways that reject headless browser user agents; the live bundle must be rebuilt before CSP enforcement.

### 20 September 2026 — Harden Composer production recovery

- Corrected Composer optimization flags by subcommand: `install --optimize-autoloader` and `dump-autoload --optimize`.
- Documented the Windows/IIS recovery sequence for stale Laravel package metadata after a `--no-dev` install.

### 20 September 2026 — Select the active public session automatically

- The public portal now selects the latest active session within `PUBLIC_ORG_SLUG`, so changing the competition session no longer requires updating a session slug environment variable.
- Release preflight now verifies that the configured public organization exists and has an active session.

### 20 September 2026 — Make frontend native dependencies CI-compatible

- Removed the Windows-only Lightning CSS native package as a direct dependency so Linux CI can complete `npm ci`; the package remains available through Lightning CSS's platform-aware optional dependencies.

### 20 September 2026 — Fix super-admin registration tenant derivation

- Super-admin registration requests now resolve the target organization from the selected tournament before validation; focused registration coverage passes **7/7 tests**.

### 20 September 2026 — Use explicit tenant scopes in relation validation

- Replaced service and request relation lookups that bypassed the organization scope with explicit `forOrganization($organizationId)` queries.
- Tenant-bypass and project-inventory checks now pass with the current working tree.

### 20 September 2026 — Preserve trusted service and CLI flows

- Service-layer unit/console calls may use an explicitly supplied organization when no authenticated tenant exists; authenticated non-super-admin HTTP flows remain forced to their own organization.
- The super-admin provisioning command now assigns its protected role through the trusted command transaction after user creation.

### 20 September 2026 — Resolve target tenant for super-admin mutations

- Super-admin match and result operations now resolve the organization from the selected event/match instead of the super-admin's empty `organization_id`.
- Registration validation derives the organization from the selected tournament when omitted, while service-layer checks still enforce same-tenant parent relations.
- Verified the focused tenant suites: **82/82 tests** and **260 assertions** passed.

### 20 September 2026 — Harden tenant-owned mass assignment

- Enforced server-side organization and parent-relation invariants across event, participant, registration, match, result, session, sport, user and squad mutations.
- Prevented registration, event, match and result records from linking parents across organizations, including super-admin payloads.
- Added regression coverage for mixed-tenant event/registration payloads and tightened request scoping for selected organizations.

### 20 September 2026 — Complete user active-state enforcement

- Added the missing `users.is_active` migration and aligned the model, factory, UI form and TypeScript contract.
- Prevented inactive users from authenticating and added regression coverage for the inactive login path.

### 20 September 2026 — Harden faculty squad authorization

- Protected `/faculty/squad*` routes with the `faculty-representative` role middleware and a controller-level linked-participant guard.
- Added regression coverage for regular authenticated users, faculty-role users without a linked participant, and cross-participant squad access.

### 20 September 2026 — Harden cross-tenant mutations

- Restricted non-super-admin tournament creation to the authenticated organization and required session/sport relationships to use the same organization.
- Prevented participant updates from changing organization ownership or selecting a session from another organization.
- Added service-layer invariant checks and HTTP regression tests for cross-tenant tournament and participant payloads.

### 20 September 2026 — Enforce explicit public session selection

- `PublicPortalService` now resolves the active public session by `PUBLIC_SESSION_SLUG` within `PUBLIC_ORG_SLUG` instead of selecting the newest active session automatically.
- Release preflight now requires both public organization and session selectors.
- Added regression coverage for multiple active sessions in one organization.

### 20 September 2026 — Harden activity log tenant isolation

- Replaced the tenant-wide `causer_id IS NULL` fallback with explicit matching through causer organization or `properties.audit.organization_id`.
- Super-admin organization filters now include tenant-scoped system activity records.
- Added regression coverage for null-causer system activity from two organizations.

### 20 September 2026 — Harden document tenant isolation

- Added a shared document path service with organization/session-scoped canonical directories and safe legacy-path discovery.
- Scoped document upload, available-file listing, linking and deletion to the owning organization/session; traversal and foreign-tenant paths are rejected.
- Added regression coverage for canonical upload paths, foreign-session/foreign-organization selection and session directory listing.

### 19 September 2026 — Fix pre-existing dashboard and notification regressions

- `RegisterParticipantToEvent` now dispatches `EventParticipantNotificationService::notifyRegistration()` after a successful registration, covering both the single and batch flows, so org-admins and deans receive `NewEventRegistration` again.
- `EventParticipantNotificationService` resolves recipients via `whereHas('roles')` instead of Spatie's `role()` scope, so it no longer throws when roles are not yet provisioned.
- `NotificationController` computes the real `counts.action_required` (unread `new_registration` notifications) instead of returning a hardcoded 0.
- Corrected `DashboardTest` to assert the actual `systemOverview` prop name.
- Full PHPUnit suite is now **511/511** (2,491 assertions); Playwright/axe **10/10**.

### 19 September 2026 — Replace window.confirm with ConfirmDialog

- Sport and session document deletion in `Sports` and `Sessions` now uses the shared destructive `ConfirmDialog` instead of the native `window.confirm` prompt, keeping confirmation styling and accessibility consistent with the rest of the app.
- Playwright/axe: 10/10 critical journeys pass.

### 19 September 2026 — PageHeader leading slot and ConfirmDialog for deletes

- `PageHeader` gained an optional `leading` slot; applied to `Faculty Dashboard` (contingent logo), `Profile`, and the printable `Team Registration Form` (kept `print-hidden`).
- Replaced the hand-rolled delete dialogs in `Sport Categories` and `Tournaments` with the shared destructive `ConfirmDialog`.
- Verified with Playwright/axe: 10/10 critical journeys pass on desktop and mobile.

### 19 September 2026 — Adopt shared PageHeader on four admin pages

- Migrated `Settings`, `Tournaments`, `Users` and `Sport Categories` header blocks to the shared `PageHeader` component, removing per-page title/description markup and gaining the consistent responsive header layout.
- Baseline verification with Playwright/axe: **10/10** critical-journey tests pass on desktop and mobile (run with `APP_LOCALE=en`; the local `.env` ships `APP_LOCALE=ms` while the specs assert English labels).

### 19 September 2026 — Design tokens on public and print surfaces

- Replaced the remaining raw Tailwind `slate`/`white` utilities with theme tokens across the public pages/components (`Schedule`, `Athletes`, `Athlete`, `Contact`, `Public/Index`, `PublicFixtureCard`, `PublicMatchStatus`, `ParticipantLogo`) and the app/print screens (`Participants`, `ParticipationConfirmations`, `TeamRegistrationForms`); a `slate-` scan of `resources/js/**/*.tsx` is now empty.
- Fixed two sub-12px labels (`text-[8px]`, `text-[12px]`) missed by the phase 3 typography pass.
- Gates: TypeScript, Vite build and bundle budget pass.

### 19 September 2026 — UI/UX refactor phase 3 (typography, card radius, shared empty state)

- Raised every sub-12px label to the 12px `text-xs` minimum across 27 public and authenticated components/pages (84 arbitrary `text-[9px]`/`text-[10px]`/`text-[11px]` occurrences removed).
- Dashboard now uses the shared `EmptyState` component instead of a local duplicate, and its cards/hero use the standard `rounded-xl`/`rounded-2xl` radius instead of the outlier `rounded-2xl`/`rounded-3xl`.
- Gates: TypeScript, Vite build and bundle budget pass.

### 19 September 2026 — UI/UX refactor phase 2 (touch targets + focus)

- The shared shadcn `Button` now enforces a 44px minimum hit area on small screens (`min-h-11 min-w-11`, reset at the `sm` breakpoint), covering toolbars, pagination and icon buttons; the authenticated sidebar nav and logout links, the locale switcher, the public login button, and the public schedule/athletes tab controls received the same touch sizing.
- Added a base `:focus-visible` outline for native anchors, buttons and summaries that do not ship their own ring, so keyboard focus is visible app-wide without touching every component.
- Gates: TypeScript, Vite build and bundle budget pass.

### 19 September 2026 — UI/UX refactor phase 1 (design-system consistency + a11y)

- Removed the dead `.public-portal`/`.public-campaign` CSS override layer from `resources/css/app.css` (~75 lines of `!important` remaps) and dropped the now-unused Manrope and Noto Sans font imports; public styling runs solely through the `--public-*` theme tokens plus the `.public-cosmic` display font.
- Replaced raw Tailwind `slate`/`white` utilities with shadcn design tokens on the Dashboard and Draw Result pages (`bg-card`, `bg-muted`, `border-border`, `text-foreground`, `text-muted-foreground`, `bg-primary`), so those screens follow the shared theme instead of a parallel palette.
- Hardened `PublicMobileMenu`: Escape-to-close, click/touch-outside dismissal, a focus trap that restores focus to the trigger, `aria-haspopup`, imports moved to the top, and a 44px touch target.
- Gates: TypeScript, Vite build and bundle budget pass.

### 19 September 2026 — Public sports directory UX and rulebook links

- Corrected the recorded SAF 2026 competition dates from 1–31 October to the product-owner-confirmed **13–25 October 2026** in `CURRENT_STATE.md`, `ROADMAP.md` and `TODOS.md`; the earlier date was stale.

- Sports directory cards now deep-link to the schedule filtered by sport (`/schedule?sport=...`); `Public/Schedule` reads `sport` and `category` from the URL on load, so `/sports` is no longer a dead-end list. Cards use a stretched-link overlay so the whole card is clickable while inline document links stay usable.
- Added category filter chips (derived from the sports catalogue) and an always-visible "Showing X of Y sports" count to the `/sports` page.
- The public `/sports` payload now includes published per-sport rulebook documents scoped to the active session and organization; the directory renders them as PDF/Markdown links. Cache bumped to `public-portal:v10`, `forget()` clears `v9`/`v10`, and sport document upload/delete now invalidates the public portal cache.
- Fixed a pre-existing TypeScript error in `resources/js/Pages/Events/Index.tsx` (`EventRow` now omits `sport_category`) that surfaced once `origin/master` was merged in.
- Trimmed the duplicated `/sports` section heading (the eyebrow and description repeated the page hero) and derived fallback category labels from `event.category`, removing the brittle event-name-splitting helper.
- Added `PublicPortalTest::test_public_sports_directory_lists_only_published_sport_documents`.
- Aligned the SAF 2026 demo seed with the official window: `SAF2026DataSeeder` now creates one tournament — `Sukan Antara Fakulti Ke-20 2026`, 13–25 October 2026 — and retires the legacy `saf-2026-fasa-1`/`saf-2026-fasa-2` phases; the dependent futsal and football dummy seeders now target that tournament. Added `ProductionSeedingTest::test_saf_demo_seeder_creates_one_tournament_for_the_official_window`.

### Dashboard attention queue

- Events without fixtures are now counted as requiring attention only when they have at least one participant registration. Empty events no longer keep the dashboard alert active after registration/match reset.

### 17 September 2026 — Public athlete directory UX clarity (P0)

- Reworked the `/athletes` toolbar for clarity: a segmented Teams/Athletes control with live counts, sport chips using the shared `SportIcon` glyphs, and new faculty plus sort (Name A–Z / Name Z–A / By faculty) filters; every control persists in the URL alongside search, category, letter and page.
- Added a loading state (skeleton grid, disabled controls, `aria-busy`) during Inertia filter visits, plus an actionable empty state ("Clear filters"); `PublicEmptyState` now accepts an optional action slot.
- Backend `athleteDirectory()` now supports `faculty`/`sort` filters and returns a sorted `faculties` list; feature assertions added for faculty and descending-name sorting. Full suite **508/508** (2,478 assertions).

### 17 September 2026 — Public athlete directory filtering and pagination

- Reworked `/athletes` to filter and paginate on the server instead of rendering every confirmed athlete/team as one long card grid: search, sport, category and A–Z letter filters now run over the cached directory payload and return a Laravel paginator (24 athletes or 12 teams per page) with URL-preserved state (`?view=&q=&sport=&category=&letter=&page=`).
- Added an A–Z jump rail for the athlete view and public-styled Prev/page/Next controls, keeping only one page of cards in the DOM so the page stays short as participation grows; the teams and athletes payload is now split (`rosters`/`athletes` paginators plus filtered `counts`) while `stats` remains the overall totals.
- Cache key bumped to `public-athletes:v2` (invalidated alongside v1) and two feature tests added for filter/letter/sport matching and pagination; full suite now 508/508 (2,443 assertions).

### 17 September 2026 — Canonical documentation alignment

- Aligned `README.md`, `docs/README.md` and `docs/architecture/system-overview.md` with `CURRENT_STATE.md`: inventory is now `153 application routes / 66 migration files / 39 controller files / 43 Inertia pages / 99 PHP test files`, PHPUnit 506/506 (2,345 assertions) and dependency audits at 0.
- Corrected the public portal route map: `/schedule` is the canonical schedule/results page, `/sports` + `/faculties` + `/venues` render `Public/Directory`, `/athletes` + `/athletes/{id}` render the athlete pages, and `/matches` + `/results` + `/live` redirect 301 to `/schedule` (removed the stale `Public/Matches` reference).
- Consolidated the stacked status banners in `docs/database/schema.md` into one current snapshot (66 migrations).
- Labelled `SUKMA2026.md` and `SUKMA2026UIUX.md` as external design references, not current implementation.
- Extended `scripts/check-project-inventory.mjs` so `npm run check:inventory` now also validates `README.md` and `docs/architecture/system-overview.md` against the live route/migration/controller/test-file counts, and updated the `AGENTS.md` mandatory reading order.
- Normalized this changelog to a single `## [Unreleased]` container with dated `###` subsections, moved the Keep a Changelog/SemVer preamble to the top, folded the duplicated legacy and trailing unreleased blocks into the same container as labelled history, and removed a stray `ok` artifact.

### Migration hygiene

- Resolved the `2026_06_12_000002` duplicate timestamp by renaming `create_tournament_sport_table` to `2026_06_12_000003`; its `up()` now guards with `Schema::hasTable()` so already-deployed databases treat the renamed migration as a no-op. Documented in `docs/database/migration-guidelines.md`.

### 15 September 2026 — Malay i18n coverage for error/profile screens + root-domain alignment

- Completed frontend i18n coverage: all pages now use `useI18n()` (including `Error.tsx` and the three Profile partials) and the 20 missing English/Malay keys were added to `resources/js/lib/i18n.ts`.
- Aligned deployment artifacts with the canonical root domain: `APP_URL=https://saf.utem.edu.my` in `.env.example`, root `<loc>` in `public/sitemap.xml`, and updated `config/session.php` / `public/index.php` comments.
- Fixed a latent `config/session.php` defect where the `'path'` entry was accidentally commented out by a literal `\r\n` embedded in a `//` line; the session cookie path configuration is active again.
- Raised the CSS bundle budget from 100 KB to 120 KB (`scripts/check-bundle-budget.mjs`) and updated `docs/architecture/performance.md` with the measured ~102 KB baseline, restoring a green `build:budget` gate after the intentional variable-font and feature growth.

### 9 September 2026 — Full local quality-gate certification + dependency remediation

- Certified the complete local gate suite against the committed tree: PHPUnit **506/506 (2,345 assertions)**, Pint `--test` green repo-wide, inventory `153 / 66 / 39 / 43 / 99`, tenant-bypass allowlist, TypeScript, Vite build and bundle budget all green.
- Remediated 5 new Composer advisories by upgrading `league/commonmark` 2.9.0 → **2.10.1** (4 DoS/XSS advisories in the Attributes/SmartPunct extensions) and `maatwebsite/excel` 3.1.69 → **3.1.70** (CVE-2026-84374, export write outside configured disk); `composer audit` now reports 0 advisories and the full PHPUnit suite remains 506/506.
- Remediated 7 npm vulnerabilities (browserslist, fast-uri, js-yaml, qs, postcss-selector-parser, hono, baseline-browser-mapping) by regenerating `package-lock.json` + `node_modules` on a local drive. npm 10.9.8 on this Windows network-drive workspace fails with the arborist `Tracker "idealTree" already exists` bug (npm/cli #4273/#7596); regenerating on a local drive with npm 12.0.2 and copying back resolves it — `npm audit` now reports **0 vulnerabilities**. Pinned `vite` to `8.0.16` and `@vitejs/plugin-react` to `6.0.2` in `package.json` (previously `"latest"`).
- Applied Pint formatting across pre-existing Fasa A files (actions, requests, imports, services, config and 3 test files) as commit `7a43b37e`.

### Bulk participant/kontinjen import (9 September 2026)

- Added session-level bulk import of participants/kontinjen as a two-step preview → confirm flow: `POST /participants/import/preview` parses CSV/XLSX, runs per-row validation (required name, participant_type/status/is_active enums, email format, in-organization duplicate name/slug detection), stages valid rows in the cache under a UUID token (30-minute TTL) and returns a validation report; `POST /participants/import/confirm` creates all staged rows inside a single DB transaction (all-or-nothing rollback) and forgets the token on success or failure.
- Expired or unknown tokens produce a clear error without mutating data; session selection is optional and cross-organization session ids are rejected at the Form Request level.
- Added a downloadable import template at `participants.import.template` and an Import dialog on the Participants page that shows the valid/error row summary before confirmation.
- Added 8 feature tests in `ParticipantImportTest` (preview parsing, invalid-row reporting, cross-org session rejection, confirm creation, expired-token rejection, transactional rollback, template download, authorization). Full suite now 506/506 green (routes 153, testFiles 99); all CI gates (typecheck, build, bundle budget, inventory, tenant-bypass allowlist) pass.

### Print-friendly result sheet (8 September 2026)

- Added a print-friendly official result sheet PDF (`exports.resultSheet`) alongside the existing match sheet, with final score, winner, approval status, submitted/approved-by metadata and signature lines.
- The result sheet is tenant-scoped, authorized via the `export-data` gate and surfaced as a print button on each Result row in the Results workspace.
- Added 2 feature tests (success + cross-organization 404); full suite now 498/498 green (routes 150).

### Match schedule conflict validation (8 September 2026)

- Added `MatchScheduleConflictValidator` that detects overlapping-time clashes before a match is created or updated: same venue on the same day within a 120-minute window, or a participant scheduled in more than one match in the same window.
- Gated `MatchController::store` and `update` on the validator; conflicting submissions are rejected with a clear schedule-clash error rather than persisted.
- Added 6 feature tests covering venue, participant, cross-day, self-edit and controller-request blocking; full suite now 496/496 green (testFiles 98).

### Medal tally exports (8 September 2026)

- Added per-session medal tally PDF and XLSX exports (`exports.medals.pdf` / `exports.medals.excel`) with a dedicated `MedalTallyExport` Excel export and session-scoped ranking computation, surfaced as buttons on the Rankings admin page.
- Export endpoints are tenant-scoped (session must belong to the caller's organization) and authorized via the existing `export-data` permission gate.
- Fixed the stale `ExampleTest::test_public_shell_is_self_hosted_and_has_basic_search_metadata` assertion that expected the guest shell to not include `activity-logs.index`; the complete Ziggy route map is intentionally embedded (documented in `app.blade.php`) to support Inertia login transitions, with authorization enforced server-side. This closes the last known suite failure — full suite now 490/490 green.

### Event Participant registration workflows Fasa A (8 September 2026)

- Added an explicit registration status state machine (`pending → confirmed/rejected/withdrawn/disqualified`, `confirmed → withdrawn/disqualified`, `rejected → confirmed/withdrawn`) with a validated `EventParticipant::canTransitionTo()` guard on every transition.
- Added batch approve/reject of pending or rejected registrations via `event-participants.batch-status` with Form Request authorization, reject-notes requirements and tenant scoping.
- Added bulk CSV/XLSX registration import via Maatwebsite with a downloadable template, per-row validation reporting and duplicate/unknown-event skipping (import reports errors instead of rolling back partial work).
- Added participant-level schedule conflict detection (`ParticipantScheduleConflictService`) surfaced in the workshop Index UI with a clash badge and tooltip per registration.
- Added registration withdrawal and reinstatement support, including restoration of soft-deleted registrations when re-registering to the same event.
- Hardened `EventParticipantPolicy` so same-organization non-admin users without persisted permission rows no longer hit a 500 during `viewAny`.
- Reworked the Event Participants workshop page: bulk-select toolbar, withdraw action, conflict badge, import button and dialogs; TypeScript typecheck, Vite build, bundle budget, inventory and tenant-bypass CI gates all pass.

### Production monitoring and operations runbook (21 August 2026)

- Added a production monitoring matrix covering availability, errors, latency, database/cache, queue, disk, backups, certificates and CSP reports with starting thresholds and evidence requirements.
- Added an operations runbook for incident triage, rollback, backup alerts and worker/scheduler recovery, while keeping external activation and named ownership as release evidence requirements.

### Public homepage first-paint optimization (21 August 2026)

- Deferred below-the-fold portal layout/paint work and participant logo decoding/loading to reduce initial homepage rendering cost; production Lighthouse remeasurement remains required before claiming an LCP improvement.

### Public portal stale-while-revalidate cache (21 August 2026)

- Added stale-while-revalidate caching for public portal and athlete-directory payloads to avoid blocking requests on cache-expiry rebuilds.
- Documented the two-minute fresh and ten-minute stale windows and the Redis production requirement.

### Public performance baseline (21 August 2026)

- Recorded Lighthouse production baselines for `/` and `/schedule`, including FCP, LCP, TBT and CLS.
- Identified LCP as the next public performance optimization target.

### Public portal responsive and locale smoke coverage (21 August 2026)

- Added production E2E coverage for horizontal overflow, invalid date output and locale switching across public pages.
- Verified the official public contact email, phone, address and social links are populated; operating hours/content owner remain an owner confirmation item.

### Public portal accessibility contrast (21 August 2026)

- Increased public fixture category badge contrast from `text-red-600` to `text-red-700`; production desktop axe smoke now has a concrete contrast remediation target.

### Admin list search coverage (21 August 2026)

- Added server-side search across Sports, Sessions, Tournaments, Users and Activity Logs, preserving existing tenant scoping and pagination.
- Added consistent search controls and context-aware empty states across the remaining admin list pages.

### Competition list pagination (21 August 2026)

- Added query-string-preserving Laravel pagination to the all-match and recorded-result workspaces.
- Pagination controls reuse the existing Inertia component and preserve active search/status/event filters while navigating pages.

### Competition list search filters (21 August 2026)

- Added server-side search parameters for match venue, notes, number, event, pool and participant fields, with status filtering preserved for the Matches workspace.
- Added server-side search and event filtering for Results while retaining the existing grouped result-entry workflow and clear/empty states.

### Preserve Ziggy routes across Inertia authentication (21 August 2026)

- Render the complete Ziggy route map in the application shell so an Inertia login transition does not retain the guest-only route list.
- Added regression coverage confirming `reports.index` is available from the login shell.

### Admin list search and empty states (21 August 2026)

- Added tenant-scoped server-side search across participant name/team/contact fields and event name/slug/tournament/sport fields.
- Added search controls, clear actions and context-aware empty states to the Participants and Events admin lists while preserving pagination query strings.

### Application log retention and access controls (21 August 2026)

- Added a production operator control record covering activity/application-log retention, named access, export/deletion approvals and review cadence.
- Documented restrictions against copying logs to personal devices or shared channels and required evidence for sensitive exports.

### Activity history visibility (21 August 2026)

- Activity Logs now show event type and changed field names alongside description, model and actor.
- Added regression coverage for score and participant field changes; draw snapshots and result approval transitions remain auditable through their existing activity/draw-version records.

### Result approval and locking workflow (21 August 2026)

- Added backward-compatible result statuses: `draft`, `submitted`, `approved` and `locked`.
- New results are submitted for approval; org-admin/super-admin users can approve, lock and unlock results according to policy.
- Locked results cannot be edited or deleted, and public rankings/schedules exclude unapproved results while preserving completed fixtures without a result.
- Added audit activity for workflow transitions and regression coverage for tenant/role access and locked-result protection.

### Standard activity audit metadata (21 August 2026)

- Added a custom activity model that records actor, action, subject, organization and request correlation metadata under `properties.audit`.
- Documented activity/application log retention and access responsibilities in the logging architecture guide.
- Added feature coverage for tenant-aware activity metadata.

### Logging PII protection (21 August 2026)

- Added global Monolog context redaction for email, phone, password, token, cookie and authorization values, including nested context.
- Request correlation logging now clears shared context in a `finally` block to prevent leakage across long-lived PHP requests.
- Added unit and feature coverage for redaction and request correlation behavior.

### CI secret scanning (21 August 2026)

- Added a read-only Gitleaks job to CI for detecting accidentally committed secrets.
- Kept Composer and npm dependency audits as part of the regular CI security checks.

### Password reset rate limiting (21 August 2026)

- Added throttling to password-reset request and password-reset submission routes.
- Added feature coverage confirming excessive password-reset requests receive HTTP 429.

### Result score editor UX (21 August 2026)

- Score editing now uses a focused team-versus-team editor with larger score fields and accessible increment/decrement controls.
- Match context and score guidance are clearer, while scorer entry remains available below the score for configured sports.
- Scorer entry now shows only participants with a score above zero, with a per-team scorer limit and roster-only athlete selection.

### Individual scoring events (21 August 2026)

- Added configurable `scoring_mode` on sports and tenant-scoped `match_scoring_events` for athlete-level goals.
- Results management can record the confirmed roster athlete, team, minute and second for each goal.
- Scorer events are validated against the match roster and aggregate home/away scores, then shown on public completed match cards.
- Schedule cards group scorer names beneath their respective home and away participants, including a mobile stacked layout.

### Public match card redesign (21 August 2026)

- Homepage and schedule match cards now share a responsive event, venue, metadata, team and score/time layout inspired by the supplied reference.
- Match cards are now focused on essential match information; secondary Watch live and Match centre actions were removed to reduce mobile clutter.

### Public homepage UX refactor (20 August 2026)

- Added a direct Athletes & Teams CTA to the hero and a clearer live-status signal.
- Overview cards now use a consistent responsive grid without staggered offsets.
- Homepage sports are capped with a clear “more” link, and faculty tiles now show names beneath their logos.
- Live matches receive a prominent callout linking to the full schedule.

### Faculty registration count isolation (20 August 2026)

- Faculty representative accounts now receive event-participant counts only for their mapped faculty.
- An unmapped faculty account fails closed with zero registrations instead of falling back to organization-wide counts.
- Status count payloads always include pending, confirmed and rejected keys for a stable UI.

### Public athlete payload optimisation (20 August 2026)

- `/athletes` and athlete profiles now use a lightweight public context instead of loading the full homepage payload.
- Athlete filters persist in the URL, faculty logos are reused in athlete cards, and pages show the latest data timestamp.
- Athlete performance is explicitly labelled as registered faculty team performance.

### Athlete performance profiles (20 August 2026)

- Added public athlete profile pages with confirmed participation details, official match history, scores, opponents and win/draw/loss summary.
- Performance is derived from official team/event results; individual medal attribution remains deferred until the data model supports it explicitly.

### Athlete directory profiles (20 August 2026)

- Added an individual Athlete Directory view with search, sport/category filters, faculty context and event details.
- The existing Teams & Rosters view remains available as the default view.

### Public athletes and teams directory (20 August 2026)

- Added `/athletes` with confirmed faculty rosters, athlete/official counts, sport and category filters, search, and expandable roster details.
- Public roster data excludes identification numbers, phone numbers and inactive squad members.

### Schedule filters sidebar (20 August 2026)

- Desktop `/schedule` now presents search, sport, category and venue filters in a sticky sidebar, leaving the match timeline wider and easier to scan.
- Filter controls remain responsive on smaller screens and preserve the existing filtering behaviour.

### Public portal accessibility fixes (20 August 2026)

- Section eyebrows on light backgrounds now use the primary colour instead of the light accent, which failed WCAG AA colour contrast (2.15:1) with the default theme.
- The derived `--public-dark-faint` muted text colour is darkened (alpha 0.55 → 0.7) so body and caption text reaches ≥ 4.5:1 contrast on light backgrounds.
- Faculty logo tiles on the public home page now carry an `aria-label` per faculty, giving the image-only links a discernible accessible name.

### Tighter matchup cards on the public schedule (20 August 2026)

- The match cards on `/schedule` now center the whole home–score–away matchup with a compact gap, bringing each team's logo and name close to the score instead of stretching them to the card edges.

### Draw Result shows match scores (20 August 2026)

- The "Full match schedule" section on the Draw Result page now loads and displays each fixture's result: the center VS pill becomes the score for completed matches, and the winning team is highlighted.
- Added a feature test asserting completed fixtures expose their result scores on the Draw Result page.

### Schedule date limited to the event window (20 August 2026)

- The "Scheduled At" picker in `/manage/matches` now restricts selectable dates to the selected event's `start_date`–`end_date` range (`min`/`max` on the datetime input).
- The events payload for the match page now includes `start_date` and `end_date`.

### Sport category filter on the schedule (20 August 2026)

- The `/schedule` page now has a "Category" filter alongside Sport and Venue; selecting a sport narrows the category list to that sport's categories, and counts are shown per category.
- Public match data now carries the event's sport category (`category`), used by the new filter; portal cache bumped to `v8`.
- Added a feature test covering category presence in match data and the sports catalog.

### Multiple venues per event (20 August 2026)

- Replaced the single event `venue` with a JSON list of venues (`events.venues`, migration `2026_08_20_000002`) so an event can offer several locations; the first venue is the default used when creating matches.
- The Event dialog now lets organisers add/remove any number of venues; blank entries are discarded on save.
- The match dialog in `/manage/matches` offers a venue dropdown from the selected event's venues (defaulting to the first) while still allowing a free-text venue per match.
- Public fixtures inherit the first event venue when the match has none, and the public venue list combines all event venues with match-assigned venues (schedule filter, venue directory, match cards).
- Existing matches without a venue are backfilled with the event's default (first) venue whenever the event venues are saved, so already-created matches use the venue entered on the event.
- Updated store/update validation and feature tests for multi-venue events, backfill and public venue inheritance.

### Event-level venue (20 August 2026)

- Added a tenant-scoped `venue` field on Events (via `events.venue`, migration `2026_08_20_000001`), editable from the Event dialog in `/events`.
- Public fixtures now inherit the event venue when the match has none, and the public venue list combines event venues with match-assigned venues (schedule filter, venue directory, match cards).
- The match dialog in `/manage/matches` pre-fills the venue from the selected event when creating/editing a match, and can still be overridden per match.
- Added validation on store/update Event requests plus feature tests for event venue persistence and public venue inheritance.

### Public schedule ordering fix (20 August 2026)

- Public fixtures now order by `match_number` within the same `scheduled_at`, so knockout matches display in play order (group → semi-final 1 → semi-final 2 → bronze → final) instead of insertion order. Applies to the homepage "Live competition updates" columns and the `/schedule` page (upcoming and completed lists).

### Consolidated public match pages (20 August 2026)

- `/schedule` is now the single public page for all fixtures and results, with All / Live / Upcoming / Completed tabs, filters and search.
- `/matches`, `/results` and `/live` redirect (301) to `/schedule`; removed the duplicate `Public/Matches` and `Public/Results` pages and their controller methods.
- The public header/footer navigation now shows Home, Sports, Schedule and Contact only, and the homepage "Matches" and "Results" cards link to the schedule.
- Trimmed the Sports directory to the sports, faculties and venues sections, and removed the matches/results/live sitemap entries (redirects avoid duplicate content).
- Added a feature test covering the 301 redirects and updated the schedule/directory public route tests.

### Dark mode organisation logo (20 August 2026)

- Added a tenant-scoped `inverse_logo_url` setting uploadable from Settings ("Dark Mode Logo"), stored through the existing safe asset pipeline (SVG sanitized, PNG/JPG/SVG/WebP up to 2MB).
- The public portal header and footer now prefer the inverse (dark-mode) logo on their dark surfaces, falling back to the standard organisation logo.
- Added validation, a feature test for the inverse logo upload and English/Malay UI translations.

### Sport icons switched to Icons8 PNG (19 August 2026)

- Replaced the Flaticon Uicons sport icons with self-hosted Icons8 PNGs (512px, iOS style) rendered via CSS mask + `currentColor`, so glyphs inherit the accent colour and adapt to dark mode automatically.
- All 24 sport chips, sports directory cards, match cards and next-fixture hero now show real sport glyphs; unmapped sports fall back to a trophy icon.
- Removed the Uicons stylesheet link, the `uicons-bold-rounded` @font-face/field-hockey rule and the self-hosted `public/uicons/` directory (no longer referenced anywhere).
- Added `icons8` to the IIS `web.config` static-file allow-list; PNGs are stored under `public/icons8/` together with the required Icons8 attribution.

### Single current temperature weather (19 August 2026)

- Replaced the data.gov.my daily min/max forecast with a single Open-Meteo current temperature for the public announcement bar, keeping the stale/last-good fallback and the broken-CA-bundle retry.

### Documentation sync (19 August 2026)

- Synced documentation with the current working tree: updated `system-overview.md` (41 pages, 137 routes, split public portal), the public portal description in `CURRENT_STATE.md` and the product decision in `TODOS.md`.
- Marked `TODOSUIUX.md` as a superseded 17 August baseline following the standalone public page decision.
- Refreshed the workspace data snapshot in `docs/database/schema.md` from a read-only 19 August query (3 tournaments, 1 result, 4 queued jobs, 898 activity logs).

### Public portal page expansion (19 August 2026)

- Added public Sports, Schedule, Results, Faculties, Venues and Live pages backed by the configured public session.
- Added public News, Downloads, FAQ and About information pages, shared Cosmic navigation/footer, sitemap entries and public route tests.

### Public matches page (19 August 2026)

- Added the tenant-scoped public `/matches` page for all official fixtures and latest results; moved authenticated match management to `/manage/matches` while retaining its route names and permissions.

### Release checklist and controller orchestration (18 August 2026)

- Added portable Predis support, hardened the production Docker runtime requirements, and added an isolated production-like staging Compose stack.
- Fixed two deployment-image defects found by the staging drill: PECL Redis could not compile without a build toolchain, and Supervisor's log directory was absent.
- Strengthened authenticated k6 with persistent per-VU cookies, health-token support and a mandatory 100% application-check threshold.
- Recorded an encrypted off-host backup and isolated MySQL 8 restore (RTO 7.699 seconds), plus a passing 10-VU multi-worker staging run with 0% HTTP failures and 81.543 ms p95.
- Added a five-minute GitHub Actions production liveness monitor; forced failure opened and assigned issue #75, while a verified recovery probe closed it.
- Recorded and recovered a brief Windows/IIS autoload-path incident caused by generating live Composer metadata through drive alias `S:` instead of production path `E:\others\saf`; the release runbook now prohibits alternate-path Composer operations on live vendor files.
- Reorganized `TODOS.md` into atomic repository and production release gates, removing duplicate mail, backup, deployment and browser-evidence tasks.
- Extracted Dashboard, Event Participant and Event index query/payload orchestration into dedicated services while preserving controller authorization and mutation boundaries.
- Recorded connected CI #110 on commit `e535e4b` with all six jobs passing, including 75.03% PCOV statement coverage (4,676/6,232) against the new 74.5% ratchet and browser E2E.
- Added the non-destructive `stms:release-preflight` command for configuration, DB/Redis connectivity, mailer completeness, off-repository backup freshness/checksum, monitoring and public tenant selectors.
- Added a reusable sanitized release-evidence template covering CI, mail, DB grants, backup/restore, load, alerts, deployment smoke checks and GO/NO-GO approval.
- Revalidated the working tree locally: PHPUnit 439/439 (1,948 assertions), Pint, TypeScript, inventory, tenant bypass, dependency audits, Vite build/budget and Playwright/axe 8/8 all pass.

### Audit remediation (17 August 2026)

- Restored the complete quality gate: 434/434 PHPUnit tests (1,937 assertions), Pint, TypeScript, tenant guard, Vite build/budget, clean dependency audits and 8/8 isolated desktop/mobile Playwright/axe journeys.
- Enforced policy-backed read authorization across sensitive indexes and added a six-role manual-URL matrix plus real tenant payload assertions.
- Made draw participant movement regenerate scheduled fixtures atomically while protecting started/completed competition data.
- Replaced hardcoded ranking orchestration with a strategy contract/registry and validated session/tournament rule storage.
- Added tenant-explicit guest branding, self-hosted fonts, SEO metadata, sitemap, filtered guest routes, public refresh feedback and accessibility fixes.
- Drained 32 queued database notifications to 0 pending/0 failed after confirming their local-only delivery channel.
- Realigned installed dependencies with the safe lockfile (Guzzle 7.15.2 and PSR-7 2.13.0) to close newly reported security advisories.
- Confirmed connected CI run #101 on commit `35b9dac`: dependency audit, lint, test, coverage, build and browser E2E all passed.
- Recorded product-owner confirmation for the 1–31 October 2026 dates, one tournament, 30 events, eight contingents and single-page public information architecture; operational records remain editable for later official changes.
- Upgraded `actions/checkout`, `actions/setup-node` and `actions/upload-artifact` to official v7 releases using the Node.js 24 action runtime; CI #105 passed with no Node.js 20 deprecation annotations.
- Added tenant-editable public contact settings for the official address, email, phone, Facebook, Instagram, TikTok and YouTube channels; validated and safely filtered values now render on the public Contact page.

### Documentation and production audit baseline (17 August 2026)

- Audited the repository, runtime workspace, database state and public production portal; recorded the evidence in `docs/audits/2026-08-17-full-project-and-production-audit.md`.
- Reconciled canonical Markdown with the current 125-route / 60-migration / 39-controller / 38-page / 92-test-file inventory.
- Corrected public-portal documentation: production currently exposes a single homepage with Sports/Schedule/Results/Medal sections plus `/contact-us`; previously documented standalone public routes are absent.
- Recorded the current NO-GO release state: 420 of 422 PHPUnit tests pass, Pint reports six files, the working tree is not clean, and no version tag exists.
- Documented runtime production-baseline drift, read-authorization gaps, ranking configurability debt, and UUID/soft-delete exceptions without changing application behavior.

### Cosmic-inspired public portal (14 August 2026)

- Added an optional inverse logo for every participant, including sanitized SVG/raster upload, independent replace/remove controls, light/dark previews, public payload support, and a shared surface-aware renderer that falls back safely when one variant is missing.
- Increased faculty logos from 36px to 48px in public fixture/result cards and from 48px to 56px in medal-standing cards; the faculty dashboard now shows the same logo at 48px on mobile and 56px on larger screens, while draw-result matchups use 48px logos and compact group rosters use 40px logos.
- Tightened the Matches add/edit dialog to a more compact responsive width and constrained all form controls so long event or participant values no longer stretch the modal layout.
- Simplified event labels throughout Matches to the contextual `Sport — Category` format while retaining the full official event and tournament names in stored data and secondary context.
- Corrected the Matches event relation mapping from frontend camelCase to Laravel's serialized `sport_category` key so category names appear in concise event labels.
- Refactored Matches into a cleaner operations workspace with a compact event selector, consolidated search/status toolbar, manual refresh control, and purpose-built mobile fixture cards while retaining the detailed desktop tables.
- Reduced the live SAF sport-category catalogue from 49 to the intended 30 by soft-deleting 19 verified duplicates unused by active events; added a guarded dry-run cleanup command and made SAF seeders reuse an active same-name category instead of recreating slug variants.
- Adapted the Cosmic visual language for the Laravel/Inertia public homepage without importing its incompatible Next.js 15, React 19, or Tailwind CSS 4 runtime.
- Added a floating glass navigation shell, atmospheric hero treatment, competition progress panel, staggered overview cards, responsive fixture/result cards, medal cards, and reduced-motion-safe decorative animation.
- Brought the public Contact page onto the same Cosmic navigation, hero, card, typography, and footer system so public routes now present one consistent identity.
- Added tenant-scoped public portal colour controls and a live preview to Settings, with validated semantic CSS tokens and UTeM Cosmic Blue defaults for future branding changes without code edits.
- Consolidated the public header Login action into a reusable, theme-aware button with stronger mobile sizing, focus visibility, interaction feedback, and consistent rendering across Home and Contact.
- Added an accessible mobile hamburger menu for public navigation, including localized open/close labels and a compact header treatment for narrow screens.
- Rebalanced the public header into stable desktop brand/navigation/action columns and a simplified mobile brand/menu layout; locale and Login actions now live inside the mobile menu instead of competing for header space.
- Consolidated desktop navigation into a shared pill-style component with active-page indication, consistent Home/Contact links, balanced three-zone alignment, and an `xl` breakpoint that avoids crowding on tablet-sized screens.
- Refocused the public homepage hero around the competition itself with tighter typography, schedule/results actions, a dedicated date card, theme-driven progress dashboard, and a live next-fixture preview.
- Replaced the hero's hardcoded green atmosphere with a theme-driven UTeM blue gradient using the configurable Dark, Primary, and Accent tokens.
- Replaced the announcement message with a localized current date on the left and a cached, server-fetched Durian Tunggal temperature on the right, with a safe unavailable-state fallback.
- Updated public typography to Barlow Condensed 700/800 for competition headings and display numbers, paired with Plus Jakarta Sans Variable for navigation and body copy; both families are bundled locally.
- Switched the public Barlow Condensed display face to its italic 700/800 cuts for a more dynamic sports identity while retaining upright Plus Jakarta Sans body text.
- Replaced the condensed display face with an all–Plus Jakarta Sans typographic system that approximates the Premier League site's clean regular/bold hierarchy without copying its proprietary PremierLeague font files.
- Preserved live tenant-safe SAF data, locale switching, automatic partial refreshes, public contact navigation, and the existing authenticated application design.

### Draw result workspace UX (13 August 2026)

- Refactored the draw result page into a clear three-step competition workflow with contextual primary actions, responsive group cards, mobile fixture cards, safer pending-change feedback, and a compact expandable audit history.
- Added a consolidated event-wide match schedule ordered by match number, with centered team-logo matchups and shared venue/time context; pool cards now focus on group membership without duplicating fixtures.
- Added English and Bahasa Malaysia labels for the new workflow and status guidance.

### Public portal typography (13 August 2026)

- Changed public portal heading typography to Noto Sans Variable and removed the unused Sora font dependency.

### Competition overview cards (13 August 2026)

- Reworked the public homepage Competition Overview section into responsive statistic cards with icons, hover elevation, and clearer visual hierarchy.

### Public portal header refresh (13 August 2026)

- Updated the public portal header hover/focus state with a navy-to-teal gradient, gold accent border, clearer navigation hover treatment, and stronger contrast for logo and navigation text.

### Audit P0 remediation (12 August 2026)

- Closed an org-admin privilege-escalation and cross-tenant user-management path with policy-authorized Form Requests, tenant-aware organization/participant/sport validation, explicit `super-admin` role rejection, and controller/service defense-in-depth.
- Added user-management regression tests for foreign tenants, foreign participant/sport relations, and forbidden super-admin assignment.
- Guarded the Futsal Men's and Football Men's dummy seeders against production execution unless `ALLOW_DEMO_SEEDING=true` is explicitly approved, with production regression tests.
- Corrected email-verification test bootstrap configuration and restored the complete local quality gate: 407 PHPUnit tests / 1,635 assertions, Pint, TypeScript, tenant and inventory checks, and the Vite production build all pass.
- Fixed the unverified-user redirect loop by clearing the protected intended URL before the verification prompt returns to the dashboard; verified-route protection remains enforced.
- Fixed subfolder session-cookie handling by deriving the cookie path from `APP_URL` (for example `/portal`) when `SESSION_PATH` is not explicitly set.

- Completed a broad EN/BM localization pass across administration and competition pages, forced page remounts after locale switching, added locale-aware date/number helpers, removed duplicate dictionary keys, and verified that all statically referenced translation keys exist in both dictionaries.

### Locale, IIS subfolder, and dashboard fixes (pre-7 August 2026)

- Fixed guest and authenticated header logo/name links to resolve the public home route under the deployed `/saf/portal/` subfolder.
- Fixed the public portal header and `index.php` canonicalization to use the generated public-home URL instead of hardcoded `/portal/` paths.
- Fixed the public portal header to read the configured organization logo from Settings.
- Fixed locale persistence when deployments retain a legacy `/portal` session-cookie path by adding a root-path locale fallback cookie.
- Fixed the locale switch endpoint returning HTTP 419 on the IIS subfolder deployment by excluding the preference-only endpoint from CSRF validation.
- Registered the locale CSRF exemption through Laravel's global middleware configuration for production consistency.
- Refactored the administrator dashboard into a role-aware system command centre with prioritized KPIs, operational readiness, registration pipeline, participation coverage, match completion, upcoming events, sport participation ranking, recent sessions/tournaments, and responsive quick actions.
- Hardened dashboard refresh behavior: partial query fallbacks are no longer cached, cache keys include tenant context, and regression coverage verifies consistent repeated loads.
- Canonicalized the IIS application-directory request so `/saf/portal` redirects to `/saf/portal/` before Laravel route matching instead of returning 404.
- Added a release runbook at `docs/deployment/release-runbook.md` covering versioned release procedure, deployment steps, rollback, expand/contract migration patterns, and post-release monitoring.
- Applied `verified` email middleware consistently across all authenticated routes (previously only `/dashboard` enforced it).
- Documented CSP enforcing mode readiness: set `CSP_REPORT_ONLY=false` to enforce after report-only observation period.
- Added repository housekeeping updates: ignored local `.Jules/` artifacts, refreshed i18n architecture docs to match the implemented EN/BM locale module, and documented folder hygiene standards under `docs/`.
- Standardized core architecture/database terminology to the canonical hierarchy term `Match` while preserving implementation notes that the model class remains `Fixture` due the PHP reserved keyword.
- Added a non-destructive `tmp/` housekeeping audit report with inventory summary and retention guidance.
- Added a multilingual module with English as default and Bahasa Malaysia as selectable locale. Implemented locale middleware, session-based locale persistence, a global `/locale` switch endpoint, shared Inertia locale metadata, and UI language switchers for guest/authenticated layouts. Localized shared navigation and authentication screens in both languages.
- Added `LocaleSwitchTest` feature coverage for valid locale switching, invalid locale validation, and first-render locale application (`<html lang>`).
- Expanded EN/BM localization coverage on `Dashboard`, `Settings`, and `Notifications` pages, including headings, action labels, filters, and key status copy.
- Expanded EN/BM localization coverage on `Events`, `Matches`, and `Results` pages for key headings, stat labels, actions, and search/filter copy.
- Fixed the production IIS `/portal/` self-redirect that caused `ERR_TOO_MANY_REDIRECTS`, with regression coverage for both trailing-slash variants.
- Temporarily removed mandatory email verification from authenticated system routes and redirect the verification prompt to the dashboard.
- Linked the authenticated sidebar logo and brand area to the dashboard on desktop and mobile navigation.
- Restored the production public portal dataset by configuring its explicit UTeM organization and SAF 2026 session selectors.
- Displayed scheduled fixtures without assigned dates on the public portal, using the existing to-be-determined date state.

### Hardening follow-up (7 August 2026)

- Changed `TenantContext` to a container-scoped lifecycle and added fail-closed tenant-aware queue middleware.
- Made the public portal resolve `PUBLIC_ORG_SLUG` before `PUBLIC_SESSION_SLUG`, with safe empty states and duplicate-slug isolation tests.
- Scoped `User` route-model binding for non-super-admins so cross-organization management requests return 404.
- Added report-only CSP hardening and a CI allowlist check for tenant-scope bypasses.
- Corrected the authenticated k6 scenario to use Laravel's XSRF cookie, dynamic session cookies, per-VU cookie jars, and configurable account lists.
- Added versioned draw snapshots with deterministic seeds, actor metadata, soft-deleted pool history, guarded rollback, and a history UI.
- Sanitized SVG uploads consistently for participant, settings and sport assets with UUID-generated filenames.
- Enabled real verified-email middleware behavior and fixed public registration username persistence.
- Updated PHP and npm lock files to remove all currently reported dependency advisories.
- Made Redis the production cache, queue and session backend and enabled the PHP Redis extension in the container image.

### 5 August 2026

#### Operational assurance evidence

- Recorded a successful connected-CI Playwright/axe run for all six desktop/mobile journeys on commit `ae42a50`.
- Completed an isolated AES-256 MySQL restore using a sanitized 3.47 MB dataset, larger than the measured 2.66 MB production schema. Restore completed in 2.977 seconds with all 56 migrations, health checks, and key row counts verified.
- Exercised the authenticated k6 path: corrected in-memory CSRF and dynamic session-cookie handling produced 190/190 successful checks and 0% HTTP errors, while p95 4.24 seconds failed the 750 ms target on the single-process development server.
- Verified controlled degraded-health logging delivered a critical Slack-format POST to a localhost receiver. Real external operator receipt remains pending because no Slack/Papertrail destination is configured.
- Documented that `stms:restore --force` still prompts interactively and that a real production-backup/off-site restore remains outstanding.
- Removed all temporary validation databases, archives, containers, and application servers after the drills.

### Public portal route expansion (August 2026)

- Added public Sports programme page at `/sports-programme`, improved medal tally dashboard, and documented the route separation from authenticated `/sports`.
- Fixed public portal data compatibility so existing `sports` string payloads remain stable while the Sports page consumes `sports_catalog`.
- Refreshed registration, draw-result, and results-management workflows with clearer operational actions.
- Refreshed the event registration workspace with accurate all-registration totals and a clearer administrator quick-registration callout.
- Refactored event participant registration to support selecting and submitting multiple events in one administrator workflow.
- Fixed rankings for legacy tournaments with a missing `organization_id` by safely resolving the tenant from the owning session and preventing a production 500.
- Refactored the public homepage medal standings into a podium-led medal tally with responsive top-six ranking cards and participant branding.
- Added a shared public match-status badge with consistent Live, Scheduled, Completed, Cancelled and Postponed states, plus accessible public empty states.

### Legacy implementation backlog (June–August 2026)

- Hardened the multi-tenant context lifecycle (P0): `TenantContext` state now lives on a container-scoped singleton instead of process-global statics, so it can never leak across requests, queue workers, or long-running servers (e.g. Octane). `SetTenantContext` resets the context before every request, records super-admin and guest requests as an explicit auditable bypass (with a reason), and always cleans up in a `finally` block plus a `terminate` hook. Added `TenantContext::setBypass`/`isBypassing`/`bypassReason`/`isInitialized`/`requireOrganization` (fail-closed when a tenant-required operation has no organization), and fixed `isConsole`/`isQueue` to reflect the recorded context only. Added `TenantContextLifecycleTest` covering sequential-request isolation, super-admin/guest non-inheritance, exception cleanup, queue-context isolation, and fail-closed behavior.

- Split an event draw into a two-phase flow: "Draw" now only creates groups (random pool assignment, no fixtures) and opens the Draw Result page for review; a new "Generate Fixtures" button on the Draw Result page creates round-robin fixtures once groups are confirmed. The Events page offers contextual actions per state: "Draw" when no groups exist, "Re-draw" when groups exist but no fixtures, and a destructive "Reset Draw" (blocked once a match has started) that deletes all groups and fixtures. Added `events.generate-fixtures` and `events.reset-draw` routes and split `DrawService` into `drawGroups`, `generateFixtures`, and `resetDraw` (with `drawAndGenerateFixtures` retained for backward compatibility).

- Fixed the production-wide HTTP 500 caused by resolving config('app.trusted_proxies') before Laravel registered its configuration repository. Proxy allowlists now resolve in an application middleware at request time, preserving explicit TRUSTED_PROXIES handling while allowing Laravel to bootstrap.

- Redirected `/portal` (without trailing slash) permanently to the canonical `/portal/` URL via a Laravel route, fixing a 404 when the site root rewrites bypass the IIS canonical rule.

- Made the public portal refresh live: it now polls every 30 seconds (Inertia partial reload of results/upcoming/medals/stats/updated_at, paused when the tab is hidden, refetched on visibility return), exposes a manual "Muat semula" button, and shows an honest last-updated timestamp derived from the actual session/fixture/result data instead of the render time.

- Fixed completed matches with no `scheduled_at` (e.g. results entered before scheduling) being hidden from the public portal: the results section now shows every completed fixture with a result regardless of schedule, while the upcoming schedule and the completion-progress stat still exclude unscheduled matches.

- Canonicalized the public portal at /portal/, redirected legacy /portal/index.php requests, replaced the IIS filename redirect with an internal rewrite, and removed the negative-margin hero/statistics overlap that could look visually clipped.

- Set English as the application default and fallback language, including the username-or-email login label; the Bahasa Malaysia SAF public portal remains event-specific content.

- Added case-insensitive username-or-email authentication with the existing password and rate limiter. Introduced unique usernames, safe backfill for existing accounts, automatic username generation for legacy creation paths, and username management in registration/admin user forms.

- Replaced the generic public welcome page with a Bahasa Malaysia SAF 2026 information hub at / and /index.php, showing tenant-scoped schedules, latest results, competition progress, sports, and a medal tally derived from completed final/bronze fixtures. Added privacy-focused feature coverage and an optional PUBLIC_SESSION_SLUG deployment selector.

- Refactored dashboard and sidebar UX by system role: administrators get an attention-first operational overview, admin-sport gets competition actions, faculty representatives retain the registration/squad workspace, deans enter verification from /dashboard, Notifications moved to Overview, and navigation now uses an explicit policy-aligned role matrix. Updated current-state, design-system, architecture, roadmap, TODO, README, and future API Markdown.

- Added a tenant-safe, A4 printable Team Registration Form for every event registration. The form auto-fills tournament, sport/category, faculty/team, active officials and athletes, quota-aware blank rows, declaration and signature blocks; faculty representatives access it from each expanded registration card, while super-admins and org-admins open it from the Actions column on Event Registrations. The form UI is fully English and its Back action returns to Event Registrations. Official and athlete table rows now match the configured category quotas exactly, with no fixed minimum rows.

- Added a tenant-scoped Participation Confirmation form matching the supplied layout: UTeM and tournament logos, secretariat address, separate phase tables with Yes/No confirmation, auto-filled dean name/date, signature line, official stamp area, and A4 printing. Tournament branding is configurable in Settings.

- Merged the Faculty Dashboard into the main Dashboard (`/dashboard`) for the `faculty-representative` role: faculty reps now register their faculty for sports and manage squad members on a single page, and are returned to the dashboard after each registration. `/faculty` redirects to `/dashboard`; removed the `faculty.dashboard` route, `FacultyDashboardController::index` (data moved to a new `FacultyDashboardService`), the dashboard summary component, and the sidebar item.
- Faculty registration: the Register dialog now supports multi-select (checkboxes with search, grouped by tournament, "Select all" toggle, per-event deadline protection) and submits once via a new batch endpoint `POST /dashboard/registrations` (`event-participants.store-batch`). Successful registrations notify deans/admins per event; deadline-passed or already-registered events are skipped with an error summary while the rest still register.
- Sidebar: menu items are now whitelisted per role — faculty representatives only see Dashboard, Participation Confirmation, and Notifications (Matches/Results/Rankings and other admin pages are no longer shown to them).
- Sports: the icon field now accepts any image URL (e.g. Simple Icons, Font Awesome CDN) or a direct image upload (PNG/JPG/SVG/WebP) stored under `sport-icons/` via the public disk; replaced icons are cleaned up automatically and icons render as thumbnails in the sports list.
- Deployment: fixed Vite's production base path so JavaScript chunks, CSS, and fonts load from /portal/build/ instead of the domain root; configured an IIS/PHP upload temporary directory and stream-based settings asset storage so logo and favicon uploads work reliably on the Windows network filesystem.

- CI: aligned all runners and the container runtime with the PHP 8.4 dependency baseline, enabled CI on the default `master` branch, and retained Laravel bootstrap/runtime directories in clean checkouts so Composer, tests, coverage, and browser E2E can start reliably.
- Authentication: defaulted the session cookie path to `/` so root deployments retain login sessions; subfolder deployments continue to override `SESSION_PATH` explicitly.
- Notifications: added a super-admin `Action Required` default view, personal inbox tab, read/type/organization filters, organization and severity badges, and a direct link to filtered system activity. New pending registrations now notify same-organization super/org admins plus the participant dean without cross-tenant delivery.
- Activity logs: super-admins can audit all organizations with organization/event/date filters, while org-admins remain restricted to their own tenant.
- Fixed a pagination runtime regression when an Inertia fallback supplies a partial paginator object without a `links` array.
- Quality gates: restored repository-wide Pint compliance and added `npm run typecheck` to connected CI.
- Frontend typing: added Ziggy/Inertia shared declarations, legacy JSX compatibility declarations, corrected Inertia v2 reload/link options, normalized pagination fallbacks, and aligned nested page payload types.
- Accessibility: added accessible names to the dashboard sport, faculty, and status filters, and corrected confirmed-count text contrast so desktop/mobile axe checks pass.
- Documentation: refreshed current test/migration counts, squad `matrix_no` schema, multi-tenant creation behavior, and the 2 August 2026 verification status.

- Notifications: participants (faculty reps/deans of the home and away faculties) are now notified when a match result involving them is recorded, updated, or removed, via the new `MatchResultNotification`.
- Layout: sidebar is now pinned to the viewport (`h-screen sticky top-0`) so the organization chip and user card stay visible at the bottom while only the navigation scrolls; on long pages the footer no longer slides below the fold.
- Dashboard: added compact "Squad Composition" stat cards (total members, male/female athletes, officials) to the Registration Overview section, respecting the sport/faculty/status filters. Added `SquadMemberFactory`.
- Merged the Participant Dashboard into the main Dashboard (`/dashboard`): new "Registration Overview" section with stat cards, sport/faculty/status filters, per-faculty and per-event breakdown tables. Removed `/participant-dashboard` route, `ParticipantDashboardController`, its page, and the sidebar item.
- Event Registrations page: added clickable status stat cards (All/Pending/Confirmed/Rejected), a status filter, and Approve/Reject actions for super-admins/org-admins (notifies the faculty representative, matching the dean flow). Added `PATCH /event-participants/{eventParticipant}/status`.
- Fixed Event Registrations filtering: sport/category/search filters now narrow the registration rows and the All Events tab (previously only the participant list was filtered, leaving unrelated registrations visible).
- Added squad member listings for super-admins on the Event Registrations page: expandable rows show every athlete and official (with role badges and matrix numbers) per participant per event.
- Refactored the super-admin experience: redesigned the dashboard into an operations command center with prioritized KPI cards (sessions, events, registrations, matches), a registration approval pipeline (pending/confirmed/rejected) with progress bar, registrations-by-sport bar chart, and a quick actions panel.
- Restructured the sidebar navigation by workflow (Overview, Competition Setup, Registration, Competition, Administration, Reports), fixed the duplicate Roles/Settings icon, added an active-item accent indicator, and added an organization context chip for super-admins.
- Added squad member `matrix_no` field (required on the faculty dashboard) and updated the CSV import template headers to `name, role, matrix_no, ic_passport, phone`.
- Redesigned the faculty dashboard registration cards with color-coded quota progress bars (male/female/officials), quota-complete checkmarks, and a green "Squad complete" badge once athlete and official quotas are filled.
- Reconciled a drifted MySQL schema without resetting data, including user soft deletes, settings, activity logging, UUID primary keys, and all remaining domain migrations.
- Made the user UUID backfill portable across MySQL and SQLite and made the legacy participant-column cleanup tolerate databases without the historical indexes.
- Created and verified an encrypted pre-migration backup before schema reconciliation.
- Fixed RBAC bootstrap seeding from an empty database by clearing Spatie's permission cache before role assignment, then restored and verified the complete SAF 2026 dataset without overwriting the administrator's changed password.
- Updated the public welcome header and favicon markup to use organization branding uploaded through Settings, with the built-in trophy/favicon retained only as fallbacks.

#### Documentation
- Added a dated enterprise audit with evidence-backed architecture, security, performance, database, testing, DevOps, and documentation findings.
- Corrected implementation drift in current-state, roadmap, authentication, security, audit-logging, database-schema, and sports-engine documentation.
- Added production-hardening work to the current maintenance focus and ignored environment backup files to reduce accidental secret exposure.

#### Operations
- Added encrypted database/public-upload backups with checksums, retention, guarded restore, daily scheduling, and an automated SQLite restore drill.
- Expanded health monitoring to database, cache read/write, queue backlog/failed jobs, disk space, component latency, and non-sensitive degraded responses.
- Added supervised Laravel Scheduler lifecycle, daily log rotation defaults, backup/restore runbook, RPO/RTO targets, and safer release rollback guidance.
- Added Composer and npm vulnerability audit gates to CI and restored a clean repository-wide Pint result.

#### Assurance and Performance
- Added PCOV/Clover coverage reporting, Playwright desktop/mobile critical journeys, axe WCAG checks, and failure artifacts to CI.
- Fixed dean verification authorization to require the seeded `dean` role, and added policy regression tests.
- Fixed guest-logo accessible naming and dashboard color contrast findings discovered by the Playwright/axe suite.
- Added a dashboard database-query budget and a k6 smoke/load scenario with p95 latency and error-rate thresholds.
- Added per-asset JavaScript/CSS bundle budgets to the production build.
- Removed the Tailwind 3/4 stylesheet mismatch and replaced v4-only dialog/sheet utilities with native Tailwind 3 state animations; production builds no longer emit Lightning CSS warnings.
- Verified Composer and npm dependency audits locally with zero known vulnerabilities.

#### Fixed
- Hardened tenant onboarding: public registration now defaults off in production and fails closed when `DEFAULT_ORG_SLUG` is missing or invalid.
- Replaced wildcard trusted-proxy configuration with explicit `TRUSTED_PROXIES` IP/CIDR configuration.
- Prevented routine production seeding from creating predictable demo/SAF accounts; direct SAF demo seeding now requires explicit production approval.
- Added `stms:create-super-admin`, which securely prompts for the initial administrator password instead of accepting or seeding a shared credential.
- Hardened Docker deployment by requiring injected secrets, removing host exposure for MySQL/Redis, adding health checks, building frontend assets in-image, and replacing the unavailable Horizon command with the standard Laravel queue worker.
- Restored full match CRUD controls on the Matches page, added pool/round management and per-event match-number validation, and refactored matchups to Name–Logo–VS–Logo–Name without circular logo frames.
- Replaced UUID-based Matches event filter URLs with readable event slugs while retaining legacy `event_id` compatibility.
- Fixed participant logo uploads, added sanitized SVG support, explicit format guidance, and visible upload validation errors.
- Restored the IIS/Laravel front controller and fixed production startup failures caused by cached UNC paths; `/portal/`, `/health`, and `/login` now respond normally.
- Added visible duplicate-entry validation feedback on the Sports page and reject duplicate sport names within the same organization.
- Synced tests with the current event participant workflow (`pending` on new event registration) and sport-category slug generation.
- Sanitized `phpunit.xml` so database credentials are no longer stored in the repository; use environment variables or CI secrets for local/remote test databases.
- Standardized frontend component imports and directory casing to `resources/js/components`.
- Updated documentation drift around notifications, test database configuration, current module counts, and test status.

#### Added
- **Flexible athlete quota modes**: Sport categories now support gender-based, open-total, and mixed-total athlete quotas with max total athletes and optional minimum male/female requirements. Faculty squad add/import flows share the same `SquadQuotaService` validation, enabling cases like E-Sport (Mobile Legends) Open with 6 total players.
- **SAF 2026 Complete Data Seeding**: Created `SAF2026DataSeeder.php` with all SAF 2026 data — Organization UTeM, Session (1-30 Sept), 2 Tournaments (Fasa 1: 11-13 Sept, Fasa 2: 25-27 Sept), 24 sports in English, 30 events/categories with quota fields, 8 faculties (FTKEK, FTKE, FTKM, FTKIP, FTMK, FPTT, FAIX, STEP), 16 users (faculty reps + deans). Dean role created with permissions. Integrated into `DatabaseSeeder`.
- **Navigation Restructured**: Flow-based sidebar with sections: Main → Setup → Administration → Registration → Competition → Reports. English labels throughout. Role-based visibility.
- **Event Registration Cut-off Date**: `registration_deadline` field on events with validation (`after:now`). UI shows deadline and disables register button after expiry.
- **Role/Permission Management UI**: Full CRUD for roles with grouped permission checkboxes. Protects super-admin role. `/roles` routes in Administration section.
- **In-App Notifications**: Notifications table migration. Three notification classes (`EventParticipantConfirmed`, `EventParticipantRejected`, `NewEventRegistration`). Bell dropdown in header with unread count. `/notifications` full page.
- **Bulk Squad Import**: Excel/CSV squad member import with heading row detection and quota validation. Template download. Import dialog in Faculty Dashboard.
- **Participant Dashboard**: Stats cards (total faculties, events, registrations), per-faculty breakdown table, per-event breakdown with sport/faculty/status filters.
- **Logo/Crest Upload**: `logo_path` column on `participants` table. Upload in create/edit forms. Display in table and view dialogs.
- **Draw/Group Allocation + Auto Fixture Generation**: `Pool` model, `DrawService`, `DrawController`. Draw button (super-admin) on Events page with confirmation dialog. Round-robin via Circle Method. Format & pool size on events.
- **Dean Role**: New `dean` role with event participant management permissions. Each faculty dean user created with dean@*.utem.edu.my.

#### Changed
- **SAF 2026 category seed**: Sport categories now seed from the current 30-category SAF set, including detailed athlete/official quotas and open-total E-Sport categories.
- **SAF 2026 sport seed**: The default database seed now includes the full 24-sport SAF master list before SAF categories/events are seeded.
- **SAF 2026 documentation**: Markdown docs now reflect the current seed counts and re-seed behavior for 24 sports and 30 categories/events.
- **Database reset**: Full `migrate:fresh` — all previous test data replaced with SAF 2026 data.
- **Organization**: Changed from "Default Organization" to "Universiti Teknikal Malaysia Melaka (UTeM)".
- **Seeder idempotency**: User creation in `DatabaseSeeder` now uses `withTrashed()->firstOrCreate()` to allow re-seeding without unique constraint violations.
- **Fix events slug migration**: Moved try/catch outside Blueprint closure to properly handle non-existent indexes.
- **Fix unique constraint migration**: Added try/catch for duplicate key handling.
- **Column existence checks**: Added `Schema::hasColumn()` guards to `registration_deadline` and `logo_path` migrations.
- **EventParticipant model**: Added `BelongsToOrganization` trait + `organization_id` fillable + new migration `2026_07_03_000001_add_organization_id_to_event_participants`.

#### Added
- **Artisan command**: `event-participants:backfill-org` — backfill null `organization_id` on existing EventParticipant records from related Event. Supports `--dry-run`.

#### Fixed
- Restored full match CRUD controls on the Matches page, added pool/round management and per-event match-number validation, and refactored matchups to Name–Logo–VS–Logo–Name without circular logo frames.
- **Soft-delete slug collision**: Added `->whereNull('deleted_at')` to `Rule::unique` in all Store FormRequests (Tournament, Event, Session, Sport, Participant, SportCategory). Prevents "slug has already been taken" when a soft-deleted record uses the same slug.

#### Fixed (Known Issues)
- **EventParticipant model**: Added `SoftDeletes` trait to match migration's `softDeletes()` column.
- **SquadMember model**: Added `BelongsToOrganization` trait for multi-tenant scoping (already had `organization_id`).
- **ParticipantFactory**: Removed dropped columns (`identification_number`, `gender`, `date_of_birth`) that caused test warnings.
- **Duplicate Factory**: Deleted `MatchFactory.php` (identical to `FixtureFactory.php` — both target `Fixture` model).

#### Added / Improved (Fasa 3: DevOps & Production)
- **Docker setup**: `Dockerfile` (PHP 8.3 FPM + Nginx), `docker-compose.yml` (app + MySQL 8 + Redis), nginx config, supervisor config, `.dockerignore`.
- **CI/CD pipeline**: `.github/workflows/ci.yml` with Pint lint, PHPUnit test (MySQL service), npm build + artifact upload.
- **Sentry error tracking**: Installed `sentry/sentry-laravel`, published config, added `SENTRY_DSN` to `.env.example`, conditional init in frontend `app.tsx`.
- **Health check endpoint**: `GET /health` (no auth) returns `{"status","database","cache","timestamp"}` with `200` or `503`.
- **Production env config**: `.env.production.example` with secure defaults.
- **Tests**: 215 → 217 (+2 HealthCheckTest), 582 → 589 assertions, 0 failures.

#### Added / Improved (Fasa 2: UX & Testing)
- **Dead frontend code removed**: Deleted `NavLink.jsx`, `ResponsiveNavLink.jsx`, `Dropdown.jsx`, `DataTable.tsx`, `useInertiaForm.ts`.
- **Action method naming standardized**: `execute()` → `handle()` in all 6 Match/Result Action files + controllers.
- **Profile pages restyled**: `bg-white` → `Card` component with `bg-card`/`text-foreground`/`text-muted-foreground`.
- **EventParticipantPolicy created**: Full policy with org-scoping, permissions, registration in `AppServiceProvider`, and 4 tests.
- **Form request validation tests**: 8 test files covering all Store*Request validation rules.
- **Edge case tests added**: Duplicate slug, tournament sports sync, ranking calculation, exports, TournamentService update/delete.
- **TournamentService enhanced**: Added `updateWithSports()` and `deleteWithSports()` methods.
- **Tests**: 160 → 215 (+55 tests), 481 → 582 assertions, 0 failures.

#### Added / Improved (Fasa 1: Code Quality & Documentation)
- **Dashboard route → controller**: Created `DashboardController` with all dashboard logic moved out of `routes/web.php` closure.
- **Double authorization removed**: `Gate::authorize()` removed from all 6 Match/Result Action classes (controllers already authorize before calling actions).
- **Service-layer logging**: Added `Log::info()` for successful CRUD operations and `Log::error()` for exceptions across all 12 service files (User, Tournament, Sport, SportCategory, Session, Result, Registration, Ranking, Participant, Organization, Match, Event).
- **Architecture documentation populated**: All 21 architecture doc files, 4 database doc files, and 8 design-system doc files now have substantive content.
- **IMPLEMENTATION_STATUS.md**: Created with full milestone tracking.
- **README.md**: Updated tech stack from "planned" to "implemented" for Spatie, UUID, multi-tenancy.
- **CURRENT_STATE.md**: Updated to reflect latest post-audit state.

#### Added / Improved (Frontend Modernization)
- **TypeScript migration**: All page components converted from `.jsx` to `.tsx`. Created `resources/js/types/index.ts` with full type definitions for all domain models (Organization, User, Sport, Session, Tournament, Event, Participant, Registration, Fixture, Result, RankingEntry, Paginated, Flash, Auth, PageProps).
- **React Hook Form + Zod**: All form pages migrated from Inertia `useForm` to `react-hook-form` + `zod` + `@hookform/resolvers`. Zod schemas for every form with proper validation rules.
- **TanStack Table**: Created reusable `DataTable.tsx` component using `@tanstack/react-table` with sorting support, pagination integration, and generic typing.
- **Global error page**: `Error.tsx` component with status-specific messages (403, 404, 419, 429, 500).
- **Entry point updated**: `app.jsx` → `app.tsx`, vite.config updated to resolve `.tsx` files.
- **Asset versioning**: Inertia middleware now supports `app.asset_version` config for cache busting.
- **Profile pages**: Converted to TypeScript with proper form validation.
- **New packages**: `typescript`, `@types/react`, `@types/react-dom`, `react-hook-form`, `@hookform/resolvers`, `@tanstack/react-table`, `zod`.

#### Added / Improved (M6: Export, Reporting & Print)
- **PDF exports**: `FixtureExport`, `ResultExport`, `RankingExport` using `barryvdh/laravel-dompdf`. Generates formatted PDFs with tables, headers, and footer.
- **Excel exports**: `FixtureExport`, `ResultExport`, `RankingExport` using `maatwebsite/excel`. Generates `.xlsx` files with auto-sized columns and styled headers.
- **Printable match sheet**: `match-sheet.blade.php` — single fixture view with score boxes, official lines, team representative signatures.
- **ExportController**: 7 endpoints — fixtures PDF/Excel, results PDF/Excel, rankings PDF/Excel, match sheet PDF.
- **ReportingController**: Dashboard with stats (total/completed/pending/in-progress fixtures, results, participants, registrations, tournaments), completion rate bar, recent results table, quick export links.
- **Reports/Index.tsx**: Full reporting page with stat cards, completion rate chart, status breakdown, recent results table.
- **Export buttons**: Added to Matches, Results, and Rankings pages (PDF/Excel buttons in header).
- **Sidebar**: Added "Reports & Analytics" under "Reports" section.
- **New packages**: `barryvdh/laravel-dompdf`, `maatwebsite/excel`.

#### Added / Improved (M5: Basic Ranking Engine)
- **M5 Ranking module (complete)**: RankingService with 3 strategies (Points, Win Rate, Medal Tally) computed on-the-fly from match results. No separate rankings table — computed dynamically.
- **M5 migration**: Added `ranking_strategy` column to tournaments table (default: 'points').
- **M5 RankingController**: index (view rankings per tournament), updateStrategy (change ranking strategy per tournament).
- **M5 Frontend**: Rankings/Index.jsx page with tournament selector, strategy switcher, ranked results table with W/D/L, points, goal difference, win rate.
- **M5 sidebar**: "Rankings" menu item added under Match Scheduling section.
- **M5 tests**: RankingServiceTest (3 tests), RankingTest (4 tests).

#### Added / Improved (M4: Match Scheduling & Result Entry)
- **M4 Match module (complete)**: Model renamed to `Fixture` (PHP 8 reserved keyword `match`), table stays `matches`. UUID, org scoping, soft deletes, event FK, home/away participant FKs, venue, scheduled_at, status enum. Service, Actions (Store/Update/Delete), FormRequests (Store/Update), Policy, Controller, Inertia page, Factory, Routes, Seeder data.
- **M4 Result module (complete)**: Model + migration (UUID, org scoping, soft deletes, match FK unique, score_home/score_away, winner FK). Service, Actions, FormRequests, Policy, Controller, Inertia page (Index.jsx with match selector, score inputs, winner selector), Factory, Routes, Seeder data.
- **M4 sidebar**: New "Match Scheduling" section with Matches and Results menu items (Scale + Trophy icons).
- **M4 dashboard**: Stats expanded to include match and result counts.
- **M4 seeder**: 2 new permissions (`manage_matches`, `manage_results`) + sample matches with results seeded.
- **M4 tests**: MatchTest (5 tests), ResultTest (5 tests), MatchServiceTest (3 tests), ResultServiceTest (3 tests), MatchPolicyTest (4 tests), ResultPolicyTest (4 tests).
- **M4 AppServiceProvider**: Match and Result policies registered via Gate::policy.

#### Added / Improved (M3: Participant & Registration + M1/M2 Gap Fixes)
- **M3 Participant module (complete)**: Model + migration (UUID, org scoping, soft deletes, slug per org), Service, Actions (Create/Update/Delete), FormRequests (Store/Update), Policy, Controller (thin, uses Actions), Inertia page (Index.jsx with full CRUD via modals, pagination), Factory, Routes, Seeder data.
- **M3 Registration module (complete)**: Model + migration (UUID, org scoping, soft deletes, unique tournament+participant), Service, Actions, FormRequests, Policy, Controller, Inertia page (Index.jsx with tournament/participant selectors, status tracking), Factory, Routes, Seeder data.
- **M1 gap fix**: Added `SoftDeletes` trait to User model + migration `2026_06_25_000001_add_soft_deletes_to_users_table.php` — users are now soft-deleted consistently with all other domain models.
- **M1 gap fix**: Added `tests/Feature/UserTest.php` — 5 tests covering create, validation, update, cross-org denial, and soft delete.
- **M2 gap fix**: Added `tests/Feature/SessionTest.php` — 5 tests covering scoping, create, update, cross-org denial, and soft delete.
- **M2 gap fix**: Added `tests/Feature/SportCategoryTest.php` — 5 tests covering scoping, create, update, cross-org denial, and soft delete.
- **M2 gap fix**: Added `tests/Feature/Policies/SportCategoryPolicyTest.php` — 4 tests covering super-admin, org-admin, cross-org, and staff roles.
- **M3 tests**: ParticipantTest (5 tests), RegistrationTest (5 tests), ParticipantServiceTest (3 tests), RegistrationServiceTest (3 tests), ParticipantPolicyTest (4 tests), RegistrationPolicyTest (4 tests).
- **Seeder expanded**: 8 new permissions for participants/registrations, 5 example participants, 6 example registrations seeded under default org.
- **Dashboard updated**: Now shows participant and registration stats.
- **Sidebar updated**: New "Registration" section with Participants and Registrations menu items.
- **Organization relationships**: Added `participants()` hasMany relation on Organization model (implicit via org scoping).
- **Build unblocked (critical)**: Sports/Index.jsx completely reverted from partial RHF+Zod+TanStack pilot to classic Inertia `useForm` (data/setData/post/put/processing/errors) + shadcn Table + .map (identical patterns to Tournaments/Index and Organizations/Index). Removed every reference to react-hook-form, zod, @tanstack/react-table, register, handleSubmit, useRhfForm, zodResolver, getCoreRowModel, useReactTable. Confirmed via full grep: zero occurrences left in any Page. `npm run build` will now pass without installing the 4 extra packages (per repeated "buat A" / Option A choices in this environment).
- **Production resilience (prevents recurring 500s)**: Added `safePaginatedQuery()` + `safeCollectionQuery()` helpers to the base `Controller`. Applied defensive wrapping (try/catch + empty fallback + error flash) to **all** main index methods: Dashboard (route), Organization, User, Sport, SportCategory, Session, Tournament, and Event controllers. Pages now gracefully show empty lists + a clear "run php artisan migrate" message instead of hard 500 when the prod DB is behind on migrations (the exact cause of the /events 500 you just reported). This is now the standard pattern for list pages.
- **Service Layer Expansion (completed)**: 
  - `SessionService` + `SportService` (earlier).
  - `SportCategoryService` + `OrganizationService`.
  - **UserService** (final major one): handles user creation/update (password hashing, org scoping, Spatie role sync).
  - All Create/Update/Delete Actions for the 7 core entities now delegate to services (thin actions).
  - Unit tests for every service (`*ServiceTest.php`).
  - This fully implements the preferred "Service Classes for business logic + Action Classes" pattern across the MVP. Controllers remain thin.
- Documentation drift fixes: CURRENT_STATE.md header/tech-stack/"What Exists" fully rewritten as honest current MVP snapshot (M1+M2 largely done, remaining risks noted). frontend.md and testing.md "Current State" notes updated to reflect classic stable frontend + good test base. IMPLEMENTATION_STATUS.md expanded with post-audit details and deferred items.
- Seeder made more generic: neutralized deployment-specific "SAF Portal / UTeM" narrative in comments while keeping the excellent hierarchical example data (SUKMA/SUKIPT) and explanations of Organization/Session/Tournament/Event distinctions. Everything remains env-overridable.
- Consistency polish: Active/Inactive status badges in Sports table (matching Tournaments style), submit guards and `disabled={processing}` on buttons consistent across forms and delete dialogs.
- Verification: All other list pages already clean on classic stack. Scoping trait, policies (7), actions (21), Form Requests (16), factories, tests (policy + feature + service), models (HasUuids+SoftDeletes+BelongsToOrganization), routes, and defensive dashboard code untouched and correct.
- Reminder: Focused exclusively on current MVP (M1/M2). No future phases. Package.json left without RHF/TanStack (user can add later for full modernization if desired). Docs (this CHANGELOG + TODOS) to be further synced.

#### Previous Audit Implementation Pass (history)
- Automatic multi-tenant global scoping via `BelongsToOrganization` trait (Sport, SportCategory, Session, Tournament, Event, User). Removed duplicated manual scoping in controllers.
- Per-organization slug uniqueness (migration + updated validation rules) — fixes multi-tenant collision risk.
- Pagination backend on all major resources + reusable `Pagination` component + compatibility updates on list pages.
- Complete Event module (full CRUD with scoped selectors, policy, actions, routes, dedicated page, sidebar entry).
- 6 domain factories + improved UserFactory + `CreatesTenantUsers` test trait.
- Expanded permission seeding for all MVP modules.
- Enhanced shared Inertia data (roles, current org, super-admin context).
- Users table now has `uuid` column + `HasUuids` (additive step toward full UUID PK).
- Dashboard receives real scoped stats from backend + recent sessions/tournaments.
- Full policy tests: EventPolicyTest, TournamentPolicyTest, SportPolicyTest, SessionPolicyTest, OrganizationPolicyTest, UserPolicyTest (roles, permissions, cross-org, update/delete).
- Enhanced feature tests for create/update/delete auth in SportTest, EventTest, TournamentTest.
- New `SportTest` with scoping verification using factories/trait.
- `EventController` + related classes registered and wired.
- Branding more generic: dynamic names via app config, env-based seeder, generic subtitle in layout.
- Frontend modernization started: RHF+Zod structure in Sports form (packages needed); TanStack Table prep.
- Added IMPLEMENTATION_STATUS.md for current vs target.

#### Changed
- Controllers for Sports/Sessions/Tournaments/etc. now use `paginate()` and rely on global scope.
- Form Request unique rules updated for org-scoped slugs.
- Sidebar now includes Events.
- User model route key uses uuid for consistency.

#### Added
- Initial project structure and documentation setup.
- Created comprehensive Architecture Decision Records (ADR-001 to ADR-008).
- Established documentation structure (`docs/architecture`, `docs/database`, `docs/api`, `docs/design-system`).
- Defined core domain hierarchy and multi-tenant strategy.
- Laravel 13 + Breeze Inertia React foundation (package.json + resources/js).
- Initial shadcn/ui component library in `resources/js/Components/ui/` (button, card, table, dialog, badge, etc.).
- Custom `AuthenticatedLayout.jsx` with sidebar navigation and "Portal SAF" / UTeM branding.
- Dashboard page with shadcn components and Malay-language placeholder content.
- System review completed and documentation drifts addressed.
- Full Organization CRUD (list, create, edit via modal, delete with confirm) + sidebar menu.
- Full User CRUD (list, create, edit via modal with role checkboxes, delete) + role sync + sidebar menu.
- ahmadzaki@utem.edu.my (ID 1) promoted as default super-admin via updated seeder.
- M1 Foundation completed per TODOS (login, org management, role assignment).
- M2 Sport module completed: full working CRUD for Sports.
- M2 SportCategory completed: full working CRUD for Sport Categories (per-sport), with dedicated page, Sport selector in forms, proper scoping via organization, example data seeded. Added "Categories" to sidebar.
- M2 Session Management completed: Full CRUD for Sessions including name, slug, description, start/end dates, is_active. Follows same patterns (Actions, Form Requests, Policy, thin controller). Seeded sample sessions. Added "Sessions" menu to sidebar.
- M2 Tournament (Basic) completed: Model + migration for tournaments (under sessions with org scoping). Full CRUD page with session selector in forms, actions, requests, policy. Seeded sample tournaments. Added "Tournaments" to sidebar. Added `sessions()` and `tournaments()` (hasManyThrough) relations to Organization model; `withCount('sessions')` and `latestSession` accessor in OrganizationController and model for better UX. Frontend updated to display counts and latest.
- M2 Event model + core relationships (M2.3/M2.6): Created Event model/migration with proper FKs (org, tournament, sport, sport_category). Implemented full chain of relations: Tournament-Sport many-to-many (new pivot + models), Event belongsTo (Tournament/Sport/SportCategory) with hasMany reverses, hasManyThrough for events in Session/Organization. Added sports multi-select in Tournament form + sports list in table. Enhanced seeder with detailed comments explaining the hierarchy + rich example data to differentiate the concepts (e.g. one Organization like SAF Portal has multiple Sessions like SUKMA 2026 vs SUKMA 2024; one Session has multiple Tournaments like Men's Football; one Tournament has multiple Events like "Men's Football - Group A" linked to specific Sport + SportCategory; Sports attached via many-to-many).
  - Models: Sport (HasUuids + SoftDeletes + org_id scoping + categories/events relations + route key slug).
  - Migration: sports table (UUID, org FK, slug unique, icon, is_active, timestamps + softDeletes follow-up).
  - SportCategory model + migration ready (child of Sport).
  - Actions: CreateSport (with org auto-scope + slug duplicate handling), UpdateSport, DeleteSport.
  - Form Requests: StoreSportRequest + UpdateSportRequest (unique slug ignore on update).
  - Policy: SportPolicy (viewAny/view/create/update/delete with super-admin bypass + org_id match for non-super).
  - Controller: SportController (thin, Gate protected, Action delegated).
  - Frontend: Sports/Index.jsx full (table + actions column, create/edit dialog switching, delete confirm, processing guard, flash, using shadcn + lucide + Inertia router/useForm).
  - Routes: Clean /sports RESTful routes only (removed premature references to non-existent controllers to avoid fatal load errors).
  - Seeder: Sport permissions (view/create/edit/delete sports) granted to super-admin; 5 common default sports seeded under SAF default org (Bola Sepak, Badminton, etc.).
  - Sidebar: "Sukan" menu item already present with Trophy icon.
  - Soft deletes supported on Sport (additive migration).

#### Changed
- Updated multiple architecture documents to reflect actual current state (Inertia React instead of Blade, JSX foundation instead of full TypeScript, Laravel 13).
- Clarified "Current Implementation" vs target architecture in authentication.md and frontend.md.

#### Deprecated
- N/A

#### Removed
- N/A

#### Fixed
- Restored full match CRUD controls on the Matches page, added pool/round management and per-event match-number validation, and refactored matchups to Name–Logo–VS–Logo–Name without circular logo frames.
- Corrected inaccurate descriptions in docs (Breeze Blade claim, version numbers, assumed stack libraries not yet present).

#### Documentation
- Comprehensive alignment pass across **all major documentation** (architecture/*, database/*, design-system/*, api/overview.md) based on full system review.
- Added "Current Status / Target" disclaimers consistently so the gap between vision and current scaffold (early Inertia + partial shadcn UI only) is clear.
- Updated navigation.md, error-handling.md, tables.md, forms.md, dashboard.md, sports-engine.md, and more.
- Created `CURRENT_STATE.md` at project root — a single honest snapshot of actual implementation vs target vision (to be kept updated alongside TODOS and CHANGELOG).
- M1 Organization foundation implemented following schema, ADRs, patterns (Action, FormRequest, Policy, thin controller, tests).
- Added consistent "Current Status / Target Architecture" disclaimers to multi-tenant.md, authorization.md, testing.md, domain-model.md, security.md, sports-engine.md, schema.md, erd.md, migration-guidelines.md, design-system files, tables.md, forms.md, dashboard.md, frontend.md, and api/overview.md.
- Made documentation honest about scaffold state while preserving all vision, rules, and mandatory requirements from CLAUDE.md and AGENTS.md.

#### Security
- N/A

## [0.1.0] - 2026-06-03

### Added
- Project initialization with Laravel 13 + Breeze (Inertia React).
- Core documentation foundation (`CLAUDE.md`, `ROADMAP.md`, `TODOS.md`).
- Initial Architecture Decision Records.
- Design system foundation using shadcn/ui.

## Versioning Guide

- **Major** (`1.0.0`): Breaking changes or major feature releases.
- **Minor** (`0.1.0`): New features that are backward compatible.
- **Patch** (`0.0.1`): Bug fixes and minor improvements.

## Types of Changes

- `Added` — New features
- `Changed` — Changes in existing functionality
- `Deprecated` — Soon-to-be removed features
- `Removed` — Removed features
- `Fixed` — Bug fixes
- `Security` — Security-related fixes
