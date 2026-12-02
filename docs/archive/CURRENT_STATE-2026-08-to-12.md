# CURRENT STATE — Arkib (Ogos–Disember 2026)

> **Sejarah — jangan guna sebagai status semasa.** Salinan penuh `CURRENT_STATE.md` sebelum diringkaskan pada 2 Disember 2026 (kandungan asal tidak diubah). Status semasa: [`CURRENT_STATE.md`](../../CURRENT_STATE.md).

---

# CURRENT STATE

## Pengukuhan Keselamatan — 1 Disember 2026

- Pembaikan audit keselamatan dideploy ke production (lihat CHANGELOG "Security"). Disahkan live: halaman awam/aset 200, kod perlawanan awam tidak berubah, `/storage/*` 200 tanpa cookie session, fail repo dalam root (cth. `*.md`, `node_modules/*`) 404.
- Log production kini harian (`LOG_STACK=daily`, `LOG_LEVEL=warning`, 30 hari).
- Nota operasi keselamatan terperinci dan tindakan susulan disimpan di luar repo awam ini; rujuk penyelenggara.
- Deploy dari mesin pembangun: `composer` gagal pada laluan UNC (cmd.exe); bina `vendor/` `--no-dev` dalam folder lokal dan `robocopy /MIR` ke server, kemudian `php artisan package:discover` dan `php artisan route:cache` (production menggunakan route cache).

## Kemas Kini — 1 Disember 2026

- Kod rasmi perlawanan mempunyai medan override `match_code` yang unik dalam event; kod lalai dijana daripada sport + kategori (cth. Badminton + Campuran → `BC9`). Penganjur boleh mengubah kod serta menetapkan waktu dan venue/gelanggang melalui pengurusan perlawanan. Migration ditandakan selesai pada production 1 Disember 2026; semakan staging/browser masih diperlukan.
- Susunan fixture boleh diubah terus dari jadual Draw Result melalui seret-lepas atau anak panah; nombor turutan dikemas kini semula bersama-sama dan kod tersuai dikekalkan. Perubahan hanya dibenarkan sebelum perlawanan bermula.
- Dialog tambah/sunting Event kini boleh discroll apabila senarai venue memanjangkan borang melebihi tinggi skrin.
- Halaman sukan awam memaparkan satu senarai fixture mengikut nombor susunan tanpa tajuk pusingan; penapis kumpulan kekal.

- Tarikh pertandingan SAF 2026 yang disahkan product owner: **Fasa 1: 4–6 Disember 2026** dan **Fasa 2: 12–13 Disember 2026**. Tarikh fasa ini kini di-hardcode dalam `resources/js/Pages/Public/Index.tsx` (penyimpangan diketahui; akan dipindahkan ke data Session selepas SAF).
- Wakil fakulti kini mempunyai page sebenar `/faculty/registrations` (`Faculty/Registrations.tsx`, menu “Managers & Athletes”) untuk mengurus pengurus dan pemain bagi setiap penyertaan yang disahkan; sebelum ini route ini hanya redirect.
- `docker/supervisord.conf` mempunyai program `data-transfer-worker` khusus (`queue:work data-transfers --queue=data-transfers --timeout=900`) untuk job `ProcessDataTransfer`, berasingan daripada `queue-worker` biasa.

## Perubahan Homepage — 3 November 2026

- Kad notifikasi di bawah tarikh pertandingan dan kiraan detik memaparkan tetingkap pendaftaran pengurus serta pemain/pegawai daripada sesi aktif. Tarikh dan status buka/tutup dijana daripada medan sesi, mengikut waktu `Asia/Kuala_Lumpur`, dan diterjemahkan dalam BM/English.

## Perubahan Dashboard — 3 November 2026

- Dashboard admin mempunyai kad kemajuan roster mengikut fakulti dan sukan. Kad menunjukkan bilangan penyertaan acara yang sudah mempunyai pengurus dan pemain aktif; data mengikut skop organisasi serta filter sesi/kejohanan dan cache dashboard dinaikkan ke v8.
- Paparan dashboard kini mendahulukan ringkasan, status dan roster yang memerlukan perhatian. Analitik super-admin serta maklumat sekunder boleh dibuka apabila diperlukan; senarai roster menunjukkan enam item paling perlu tindakan dahulu.

## Perubahan Dashboard — 5 Oktober 2026

- Dashboard super-admin kini mempunyai carta trend berasaskan snapshot sebenar yang dikumpulkan setiap hari, serta penapis sesi dan kejohanan untuk metrik event/perlawanan. Pengumpulan bermula selepas migration dan scheduler `stms:dashboard-snapshot` aktif; sejarah sebelum itu tidak direka.

## Perubahan Homepage — 28 September 2026

- Homepage mendahulukan tajuk acara, tindakan Jadual/Program Sukan, tarikh dan maskot sebelum poster rasmi; poster masih dikekalkan selepas kandungan pengenalan. Saiz tajuk seksyen shared lebih terkawal.
- Hero Jadual dipendekkan; waktu, kumpulan tarikh dan tarikh acara menggunakan `Asia/Kuala_Lumpur`, dan kiraan hasil penapis diumumkan kepada pembaca skrin.
- Halaman Muat Turun memaparkan enam PDF rasmi SAF 20 yang sama seperti Maklumat Am; FAQ memberi pautan terus ke Jadual & Keputusan dan Hubungi Kami.
- Kesemua 11 template React awam kini menggunakan layout, navigasi, footer, token tema, `PublicPageHero` dan breadcrumb shared. Homepage mengekalkan CTA, maskot dan poster di dalam komposisi hero; logo serta kandungan dokumen jawatankuasa kekal pada kad kandungan.
- Container utama halaman public kini seragam kepada `max-w-7xl`, sejajar dengan header/menu; teks panjang di Maklumat Am dan About kekal dihadkan lebarnya untuk kebolehbacaan.
- Palet tema public kini lebih dekat dengan banner SAF 20: navy `#10091F`, ungu/biru `#3515B8`, merah `#F21D32` dan jingga `#FF8614`; latar kandungan kekal cerah untuk kebolehbacaan.
- Aksen jingga mendatar di puncak hero homepage dibuang kerana ia kelihatan seperti garisan bawah menu dan tidak membawa maklumat tambahan.
- Jalur latar di sekeliling navigasi public kini menggunakan warna gelap tema yang sama dengan header, supaya latar global cerah tidak kelihatan sebagai jalur putih pada halaman berhero gelap.

- Hero homepage kini memaparkan maskot pose sambutan di sebelah tajuk dari `public/images/mascots/pose-welcome.webp`, manakala kad kemajuan dan perlawanan seterusnya berada pada panel tepat di bawah hero.
- Pose bendera turut dipaparkan di sisi tajuk seksyen “Competition overview” pada homepage.
- Semua imej pose dan maskot sukan awam menggunakan `object-contain` agar tidak terpotong, dengan bayang lembut dan saiz besar yang responsif.
- Pose thumbs-up, juara, larian dan bendera turut digunakan masing-masing pada `/contact-us`, seksyen pingat homepage, `/schedule` dan `/general-information`; semua fail disediakan sebagai asset statik dalam `public/images/mascots`.
- Pose maskot terkini disalin ke `public/images/mascots`: trofi di Medal standings, semangat di `/athletes`, arah di CTA `/venues`, tunjuk di `/downloads` dan rehat/hidrasi di `/general-information`.
- Maskot larian pada hero `/schedule` dibesarkan secara responsif dan mengekalkan nisbah imej penuh.
- Shared public UI kini menggunakan hero lebih ringkas, kad dengan sempadan/elevasi terkawal, latar homepage statik tanpa animasi dekoratif, footer dengan pautan berkelompok, serta active state pautan Competition dan Information yang sepadan. Jadual sekretariat Contact beralih kepada senarai bertindan pada skrin kecil. Inventori dan dapatan audit: [`docs/design-system/public-page-inventory.md`](docs/design-system/public-page-inventory.md).
- Header public kini berada dalam aliran dokumen supaya tidak menindih kandungan; padding hero tekaan dikurangkan dan breadcrumb ditambah pada halaman dalaman.
- Direktori fakulti dan venue mempunyai carian, kiraan hasil, tindakan kosongkan serta empty state; Tarikh Penting memaparkan senarai bertindan pada tablet/telefon.

## Public UI/UX follow-up — 28 September 2026

- Halaman `/schedule` kini menerangkan dengan jelas bahawa fixture belum diterbitkan, menunjukkan tarikh pertandingan yang diketahui dan memaut ke Tarikh Penting serta Program Sukan.
- HTML awal bagi setiap public route kini mengandungi title, description dan Open Graph/Twitter metadata khusus route dan locale; metadata canonical kekal khusus URL.
- Direktori sukan tidak lagi memaparkan tahun bercanggah antara tajuk dokumen dengan nama fail; venue yang belum ditetapkan memaut ke direktori venue.
- Pemeriksaan perubahan kod dibuat, tetapi browser visual/keyboard dan production deployment evidence masih perlu dijalankan sebelum release.
- Poster hero, semua maskot public dan peta venue kini mempunyai aset WebP yang lebih ringan; rujukan public menggunakan WebP dan fail asal dikekalkan sebagai sumber.
- Dialog peta venue menggunakan primitive Radix/shadcn untuk focus trap, fokus awal/pulangan dan Escape; butang dialog memenuhi target 44px.
- Status jadual kosong kini memaut terus ke jadual umum rasmi, tarikh penting dan program sukan. Jadual PDF rasmi pada masa itu menyatakan acara utama berlangsung 22–25 Oktober; tarikh penerbitan fixture tidak dinyatakan. Tarikh tersebut telah digantikan — lihat tarikh pertandingan semasa di bahagian atas.
- Semakan read-only portal mendapati 7 daripada 30 event mempunyai venue tersimpan. Event tanpa lokasi kekal dilabel Venue TBD dan memaut ke peta; lokasi tidak direka atau diisi secara pukal.
- Semua 23 pautan peraturan sukan awam memberi HTTP 200. Tajuk PDF sepadan dengan sukan; dokumen Sofbol tidak mencetak tahun edisi pada halaman tajuk walaupun nama fail mengandungi 2025.
- Poster utama dikurangkan daripada kira-kira 4.8 MB kepada 283 KB; maskot hero daripada 1.6 MB kepada 103 KB; peta venue daripada 1.6 MB kepada 226 KB.

## Perubahan Public Portal — 24 September 2026

- Homepage section “Explore the sports” kini memaparkan semua sukan dalam grid kad responsif dengan maskot daripada katalog sukan dan fallback ikon sedia ada.
- Direktori `/sports` kini menggunakan ikon yang disimpan pada katalog sukan; ikon nama sukan sedia ada menjadi fallback apabila imej tersimpan tiada atau gagal dimuatkan. Cache portal dibersihkan selepas perubahan sukan.
- Halaman `/venues` kini memaparkan dua peta venue SAF 20 daripada aset WebP `/images/venues/venue-saf20-1.webp` dan `venue-saf20-2.webp`; fail PNG asal dikekalkan.
- Asset venue production disalin ke `public/images/venues` supaya boleh dilayan terus oleh web server tanpa bergantung pada symlink `public/storage`; salinan asal kekal dalam `storage/app/public/venues`.
- Halaman `/general-information` kini mempunyai seksyen “Borang & Dokumen Pelajar” dengan pautan keenam-enam PDF rasmi SAF 20 melalui route `/public-files` daripada `storage/app/public/documents/forms`; route ini menggunakan fallback Laravel yang serasi dengan IIS.

> Snapshot jujur STMS/SAF pada **22 September 2026** selepas public accessibility/SEO hardening dan repository quality-gate verification. Bukti audit asal dan addendum: [`docs/audits/2026-08-17-full-project-and-production-audit.md`](docs/audits/2026-08-17-full-project-and-production-audit.md).

## Status Keseluruhan

**Produk:** MVP web beroperasi.

**Repository:** baseline master `dd559c56e` disahkan sepadan dengan remote pada permulaan semakan; connected CI run `35575999380` lulus pada commit itu. Calon perubahan public portal, concurrency dan asynchronous transfer telah melalui verifikasi lokal. Connected CI mesti dinilai pada SHA calon yang sama. **Production deployment kekal NO-GO** sehingga runtime, mail, DB grants dan final cutover evidence lengkap.

**Production awam:** <https://saf.utem.edu.my/> tersedia, tetapi belum dianggap telah menerima release candidate yang telah dikomit ini.

**Homepage hotfix — 3 November 2026:** IIS kini menyajikan `app-BNtaag30.js` daripada `public/build/manifest.json`; pemeriksaan tanpa cache mengesahkan `GET /` HTTP 200 serta props tetingkap pendaftaran pengurus dan pemain/pegawai. Ini ialah bukti hotfix portal yang aktif, bukan pelepasan release candidate penuh; `stms:release-preflight --json` masih berstatus `error`.

**Production preflight — 23 September 2026:** `php artisan stms:release-preflight --json` berjalan pada `APP_ENV=production`; database MySQL dan public portal `utem` / `saf-20-2026` lulus, tetapi status keseluruhan masih `error` kerana production config enforcement, email verification, Redis session/cache/queue, non-log mailer, scheduled backup dan health monitoring token/alert belum aktif. `stms:health-check` pada masa yang sama lulus untuk database/cache/queue/disk dengan pending queue 0 dan failed queue 0; `schedule:list` mendaftarkan `stms:health-check` setiap lima minit. Ini ialah evidence asas host sihat, bukan bukti release `GO`.

**Production HTTP smoke — 23 September 2026:** unauthenticated `Invoke-WebRequest` ke `https://saf.utem.edu.my/` dan `https://saf.utem.edu.my/up` return HTTP 200. Repository kini mempunyai `stms:production-smoke` untuk mengulang HTTP smoke dan tokened `/health` sebagai JSON evidence. Authenticated smoke, cross-tenant negative test, Playwright dan axe pada deployment sebenar masih diperlukan sebelum cutover release boleh ditutup.

Aliran utama tersedia: Organization/User/RBAC → Session/Tournament/Sport/Category/Event → Participant/Registration/Squad → Dean Verification → Draw/Match/Result → Rankings/Exports/Reports → Notifications/Settings/Activity Logs.

**Repository verification — 22 September 2026:** dependency development dipasang daripada lockfile pada runner lokal terasing. SQLite PHPUnit **563/563 (2,791 assertions)**, Pint, TypeScript, inventory, tenant-bypass, Vite build/budget dan Composer/npm audits lulus. Cache config/routes runtime dikecualikan daripada runner. PHPunit/Pint dalam vendor network workspace tidak dipulihkan kerana ia berkongsi runtime; runner lokal digunakan. PCOV belum diukur semula secara lokal. Playwright/axe: 22/24 cases lulus dalam full run; dua assertion navigasi lama dibetulkan dan rerun terfokus lulus 2/2, maka semua 24 cases telah lulus merentas dua run.

## Inventori Repository

| Item | Nilai |
|---|---:|
| Laravel routes | 179 application routes |
| Migrations | 82 migration files |
| Controllers | 42 controller files |
| Form Requests | 37 |
| Policies | 22 fail |
| Actions | 38 |
| Services/concerns | 46 fail |
| Models | 23 (tidak termasuk trait) |
| Inertia `.tsx` pages | 52 |
| PHP tests | 117 PHP test files |
| Playwright journeys | 12 dalam 1 spec, desktop + mobile (24 cases) |

## Tech Stack

| Layer | Keadaan semasa |
|---|---|
| Backend | PHP `^8.4`, Laravel 13 |
| Frontend | React 18, Inertia React 2, TypeScript 5.9 |
| UI | Tailwind 3, komponen shadcn/Radix tempatan, Lucide |
| Auth/RBAC | Laravel auth controllers + Spatie Permission |
| Audit | Spatie Activity Log + application logs |
| Database | MySQL production; SQLite untuk ujian terasing |
| API | Tiada REST API; web/Inertia sahaja |

## Remediation Yang Telah Siap

- Semua index sensitif memanggil policy/gate `viewAny` atau gate khusus; Organizations hanya boleh diurus oleh super-admin.
- Manual URL matrix menguji enam role, dan index tests membuat HTTP/Inertia payload assertions sebenar.
- Admin-sport dibatasi kepada sukan yang ditugaskan pada Events, Matches dan Results.
- Draw pool movement menjana semula fixture berstatus scheduled secara atomik tetapi menyekat fixture yang sudah bermula/selesai.
- Ranking menggunakan `RankingStrategy` contract, registry, tiga strategy class dan validated session/tournament JSON rules.
- Favicon guest memilih tenant public secara eksplisit; font adalah self-hosted.
- Public SEO metadata kini diseragamkan melalui layout shared: title, description, canonical, Open Graph/Twitter, serta `robots` index policy; `/sitemap.xml` meliputi semua public routes dan `/robots.txt` mengecualikan route authenticated.
- Initial global Vite prefetch dibuang untuk mengecilkan HTML/request awal.
- Production configuration validator kini mewajibkan Redis session/cache/queue, Asia/Kuala_Lumpur, email verification, secure cookie, CSP enforcing dan mail bukan `log`.
- Vendor dependencies diselaraskan kepada lockfile selamat (Guzzle 7.15.2, PSR-7 2.13.0) untuk menutup advisory semasa.
- Axe/keyboard smoke tests meliputi login, dashboard, homepage dan Contact pada desktop/mobile; contrast dan ARIA findings semasa telah dibaiki.
- Butiran hubungan awam kini tenant-scoped dan boleh diedit melalui Settings: alamat, e-mel, telefon serta pautan Facebook, Instagram, TikTok dan YouTube divalidasi sebelum dipaparkan. Halaman Contact turut memaparkan seksyen Sekretariat dengan 23 penyelaras dan pengerusi permainan.
- Query/payload assembly bagi Dashboard, Events dan Event Participants telah dipindahkan daripada controller kepada tiga service khusus; controller masing-masing kini fokus pada authorization, input, response dan mutation.
- Artifact PCOV CI run `35560044122` pada master commit `0c1d05e7f` merekod **76.76% statement coverage (6,062/7,897)**; workflow mempunyai ratchet minimum 74.5% yang lulus.
- Predis 3.6 menyediakan Redis client portable untuk Windows/IIS dan Docker; Dockerfile/Compose production serta isolated staging path telah dibaiki dan divalidasi.
- Backup terenkripsi production-labelled workspace telah disalin off-host dan dipulihkan dalam MySQL 8 terasing: SHA-256 sah, 54 uploads serta row counts utama sepadan, health hijau dan RTO 7.699 saat.
- Authenticated multi-worker staging k6 lulus 1,150/1,150 checks, 0% HTTP failures dan p95 81.543 ms pada 10 VU/30 saat.
- GitHub Actions memantau `/up` setiap lima minit. Forced-failure evidence membuka serta assign issue #75; recovery probe menutup issue selepas endpoint kembali sihat.
- Public athlete/team directory tersedia di `/athletes` dengan profile performance berasaskan match rasmi.
- Navigasi awam desktop dan mobile/tablet kini memaparkan susunan yang sama: Home, Information, Competition, Schedule & Results, Athletes & Teams dan Contact sebagai menu terakhir; submenu Information hanya memaparkan General Information, Jawatankuasa Induk, Jawatankuasa Pelaksana, Pengerusi Permainan dan Tarikh Penting.
- Halaman awam `/venues` kini mempunyai directory venue yang actionable, empty state dan pautan terus ke `/schedule?venue=...`; schedule membaca filter venue daripada URL.
- Public homepage, directories, contact, information dan athlete profile kini memaparkan stale-data notice yang konsisten; `/faculties` mempunyai empty state khusus apabila tiada rekod diterbitkan. Halaman `/general-information` memaparkan syarat kelayakan dan pendaftaran SAF, `/jawatankuasa-induk` memaparkan jawatankuasa induk, pegawai universiti dan ahli jawatankuasa, `/jawatankuasa-pelaksana` memaparkan jawatankuasa pelaksana pelajar, `/pengerusi-permainan` memaparkan pengerusi setiap permainan, manakala `/tarikh-penting` memaparkan jadual tarikh penting.
- Public accessibility smoke production lulus **6/6**: axe serious/critical, keyboard focus target, mobile Escape/focus wrapping, navigation parity, locale switch dan CSP console checks.
- Public image resilience kini menggunakan `SafeImage` untuk fallback banner, branding dan sport icon; `ParticipantLogo` kembali kepada initials apabila asset logo gagal, manakala external links menggunakan `noopener noreferrer` dan E2E memeriksa alt attribute serta tiada broken image yang kekal.
- Public route state coverage kini lengkap: `PublicLayout` mengumumkan loading Inertia melalui `aria-busy`, halaman public mempunyai empty/error/stale/loading state dan retry yang konsisten, manakala permission kekal pada backend 403/404 kerana route public adalah anonymous.
- Public controls kini distandardkan dengan primitive shared shadcn/Radix untuk tabs, pagination, accordion, alert, filter, input, select dan action buttons tanpa UI framework baharu.
- Semua card public kini menggunakan bahasa visual bersama berasaskan kad Venue: radius 3xl, border highlight, shadow lembut, hover lift dan aksen bulatan dekoratif melalui utility `public-card`.
- Public portal menyokong EN/MS melalui locale switcher; halaman Maklumat Am, Jawatankuasa, Pengerusi Permainan, Tarikh Penting dan seksyen Sekretariat kini mempunyai kandungan serta label English/Bahasa Malaysia. Menu public turut dilokalkan sebagai Home → Utama, Schedule & Results → Jadual & Keputusan dan Contact → Hubungi dalam Bahasa Malaysia.
- P1 reliability contract kini mendokumenkan metric/threshold/owner/escalation serta matriks cache invalidation; regression query budgets ditambah untuk dashboard, public homepage, public schedule dan Events index. Runtime alert delivery, Redis activation dan query profiling tambahan masih bergantung pada production/staging evidence.
- P1 concurrency regression coverage kini melindungi duplicate draw fixture generation, result entry/approval/correction, bulk registration import dan schedule conflict validation melalui row locks, unique indexes dan write-transaction rechecks. Ujian multi-worker pada MySQL/Redis staging masih diperlukan untuk menutup bukti runtime.
- P1 asynchronous data-transfer backend kini menyediakan tenant-scoped `DataTransfer`, retryable queue job, progress, idempotency key, failure report serta status/download endpoints untuk Excel export dan participant/event-participant import. Reports Quick Exports, participant import dan event registration import sudah menggunakan queued UI dengan polling/progress/failure handling, dengan regression coverage untuk JSON queue status payloads; production worker/Redis evidence masih belum ditutup.
- P1 performance baseline kini mempunyai query-budget regression untuk dashboard, public homepage/schedule, Events, Results, Registrations dan Reports. MySQL `stms:query-profile` pada 23 September 2026 untuk organisasi `utem` merekod representative paths dengan `rows=1` dan join `ref`/`eq_ref`; beberapa query masih menunjukkan `Using filesort`, tetapi tiada high-cardinality scan semasa yang mewajarkan index baharu tanpa bukti beban tambahan.
- Production operations runbook kini mendokumenkan incident triage, minimum evidence commands, rollback go/no-go, worker/scheduler supervision, restore-drill record dan release evidence pack. Named owner, alert destination, supervised processes dan restore evidence sebenar masih production P0 yang perlu diaktifkan sebelum `GO`.
- Tipografi public menggunakan Geist untuk body, navigasi dan heading supaya teks kekal jelas, serta Barlow Condensed 700/800 secara terhad untuk nombor paparan dan aksen display.
- Responsive public shell smoke lulus **1/1** untuk viewport mobile 390px, tablet 768px dan desktop 1440px, reduced motion serta touch target minimum 44px; browser zoom 200% sebenar masih belum diaudit.
- Homepage public kini mempunyai pre-fixture state yang jelas: CTA utama membawa pengguna ke program sukan apabila jadual belum diterbitkan, dan panel hero menyediakan pautan pantas ke sukan, venue serta atlet.
- Poster rasmi SAF 20, 2026 kini memenuhi lebar kandungan hero, tepat di atas tajuk “Sukan Antara Fakulti”; banner tidak lagi diulang dalam seksyen berasingan selepas hero.
- Default visual public theme kini mengikut identiti banner SAF 20 2026: midnight navy, biru elektrik/ungu, merah, oren dan latar neutral yang lebih lembut; tetapan tenant masih boleh override palet ini.
- Session branding kini menyokong logo standard dan inverse; /sessions boleh upload kedua-dua variant, manakala public header/footer menggunakan logo session aktif sebelum fallback kepada logo organisasi.
- Public header kini memaparkan logo UTeM dan logo SAF session aktif secara bersebelahan pada shell public.
- Public header menggunakan hierarchy dua tingkat: logo UTeM/SAF di atas dan nama “Sukan Antara Fakulti” di bawah tanpa label tambahan “Official portal”.
- Halaman public General Information kini memaparkan seksyen Hadiah: 30 emas, 30 perak dan 30 gangsa.
- Halaman Jawatankuasa Induk kini menggunakan susun atur dokumen berpusat dengan logo UTeM/SAF dan pembahagian jawatan, wakil universiti serta ahli jawatankuasa yang lebih jelas.
- Halaman Jawatankuasa Pelaksana kini menggunakan susun atur dokumen berpusat yang sama dengan logo UTeM/SAF dan jadual jawatan dua kolum.
- Sidebar authenticated dashboard kini memaparkan semua seksyen menu secara terus tanpa dropdown; visibility masih ditapis mengikut role dan pautan aktif kekal ditanda.
- Sidebar authenticated kini menggunakan gap, padding dan tinggi item yang sama pada Dashboard, Matches dan semua page lain; tiada lagi spacing khas untuk route Dashboard.
- Sidebar authenticated menggunakan spacing compact yang seragam untuk mengekalkan lebih banyak menu dalam ruang menegak tanpa mengubah struktur atau role visibility.
- Whitespace sidebar dipadatkan lagi; menu/logout kekal `min-h-11` untuk target interaksi minimum 44px.
- Dashboard authenticated kini membezakan workspace Super/Org Admin, Admin Sport dan Staff; CTA analytics/registration tidak lagi dipaparkan kepada role yang tiada akses, manakala faculty representative dan dean kekal pada dashboard khusus masing-masing.
- P2 product improvements kini menambah Calendar view dan print action pada public schedule, monitor operasi dalam Reports, tenant-scoped data quality checks serta correction reason wajib untuk approved result update/unlock dengan rekod activity log. Bulk action contract semasa kini meliputi Events batch delete, Event Participants batch approve/reject, batch register events, participant import dan event registration import melalui preview/report, reason/notes apabila relevan, sekatan campur organisasi, eligible/skip handling dan audit summary. Ranking configurability kini mempunyai UI pilihan/susunan tie-breaker untuk strategi points, win-rate dan medal tally dengan validation duplicate. Event draw configurability expose format, pool size dan qualifiers per pool dengan validation. Sport scoring profile expose score unit, max score, draw policy dan allowed scoring event types yang dikuatkuasakan semasa result recording. Reports governance kini memaparkan comparison 7 hari, export governance 30 hari, retention/archive policy dan data ownership matrix. Post-MVP capability matrix untuk REST API/mobile/offline/realtime/accreditation/analytics sudah didokumenkan sebagai non-goal MVP sehingga trigger sebenar wujud. Formula/rules engine penuh kekal future enhancement; bukti runtime production untuk worker/alert/monitoring/retention automation kekal P0 berasingan.
- Match cards homepage/schedule menggunakan layout shared responsive; completed results menyokong scorer mengikut participant.
- `Sport.scoring_mode=individual` serta `match_scoring_events` menyokong nama atlet, minit jaringan dan validasi roster/score untuk Hockey dan Football/Soccer.
- User accounts now have the explicit `is_active` lifecycle flag; inactive accounts are excluded from login and can be managed from the Users form.
- Tenant-owned mutation services now re-derive `organization_id` server-side and reject parent foreign keys from another organization, including super-admin mixed-tenant payloads.

## Runtime Workspace

Semakan baca-sahaja mendapati 17 pengguna aktif, 17 role assignments, satu super-admin, tiada pengguna tanpa role, tiada orphan role assignment, dan tiada participant/sport assignment silang organisasi. Credential tidak diputar kerana tiada anomali ditemui.

Backlog 32 database-notification jobs telah diproses dengan `queue:work --stop-when-empty`. Selepas pemprosesan: **0 pending, 0 failed**; `stms:health-check` lulus.

Tujuh tetapan hubungan rasmi Pusat Sukan telah disimpan untuk organisasi `utem` dalam runtime workspace dan cache portal dibersihkan. Nilai ini boleh disunting kemudian melalui Settings tanpa perubahan kod. Paparan penuh pada production awam masih bergantung pada deployment release candidate.

`stms:release-preflight --json` telah dijalankan secara tidak merosakkan pada 18 Ogos. DB `SELECT 1` dan public organization/session selectors lulus. Overall result kekal `error` kerana enforcement, CSP, verification, Malaysia timezone, secure/Redis session, Redis queue/cache, real mailer, scheduled off-repository backup dan internal health monitoring belum dikonfigurasi. Ini mengesahkan NO-GO tanpa mengubah runtime.

Walaupun backup off-host point-in-time dan external uptime monitor kini mempunyai bukti, `.env` live belum mengaktifkan jadual backup/internal token atau Redis/runtime baseline; preflight 18 Ogos 12:02 MYT masih melaporkan kedua-duanya sebagai belum dikonfigurasi.

Snapshot runtime lama (18 Ogos; bukan semakan runtime baharu) menggunakan nilai berikut. Rekod lebih baharu dalam `TODOS.md` mengesahkan timezone Malaysia dan CSP enforcing pada 20 September:

- database cache dan queue;
- file session;
- timezone UTC pada snapshot lama; `TODOS.md` kemudian merekod Asia/Kuala_Lumpur;
- email verification disabled;
- mail `log`;
- CSP report-only pada snapshot lama; `TODOS.md` kemudian merekod enforcing;
- `PRODUCTION_CONFIG_ENFORCE=false`.

Redis tempatan dikesan tersedia, tetapi menukar session/mail/verification pada sistem hidup boleh melog keluar pengguna atau menutup akses tanpa mail transport yang sah. Perubahan runtime mesti dibuat melalui release runbook, bukan suntingan ad hoc.

## Quality Gates Semasa

**Certification run — 21 September 2026:** required quality gate post-merge pada master commit `0c1d05e7f` lulus semua job: secret scan, dependency audits, Pint, PHPUnit, PCOV coverage, TypeScript/build/budget dan browser E2E. Artifact PCOV merekod **76.76% statement coverage (6,062/7,897)** dan lulus ratchet minimum 74.5%. Bukti ini ialah baseline connected CI terdahulu; ia tidak mengesahkan kod selepas commit itu dan tidak membuka P0 production yang masih di-hold.

| Gate | Keputusan connected CI 21 September 2026 |
|---|---|
| PHPUnit | Lulus |
| Pint | Lulus (`--test` seluruh repo) |
| TypeScript | Lulus |
| Tenant bypass allowlist | Lulus |
| Vite production build | Lulus |
| Bundle budget | Lulus |
| Composer audit | **Lulus — 0 advisory** |
| npm audit | **Lulus — 0 vulnerability** |
| PCOV statement coverage | **Lulus — 76.76% (6,062/7,897), minimum 74.5%** |
| Playwright/axe | Lulus — browser E2E |
| Inventory | Lulus |
| Connected CI | **Lulus — [run `35560044122`](https://github.com/ahmadzakiabdullah/stms/actions/runs/35560044122)** pada `0c1d05e7f`; semua job termasuk required quality gate hijau |

## Capability Tambahan 9 September 2026 — Remediasi Dependensi & Pint Cleanup

- Composer audit memaparkan 5 advisory baharu: `league/commonmark` 2.9.0 (4 advisory DoS/XSS dalam extension Attributes/SmartPunct, dirujuk laravel/framework) dan `maatwebsite/excel` 3.1.69 (CVE-2026-84374: penulisan export luar disk, <3.1.70). Dikemas kini ke `league/commonmark` **2.10.1** dan `maatwebsite/excel` **3.1.70**; audit kini 0 advisory dan suite PHPUnit penuh kekal 506/506.
- npm audit memaparkan 7 vulnerability (1 low/3 moderate/3 high) dalam toolchain build transitif (`browserslist`, `fast-uri`, `js-yaml`, `qs`, `postcss-selector-parser`, `hono`, `baseline-browser-mapping`). `npm install` di persekitaran npm 10.9.8 Windows/network-drive gagal dengan bug arborist `Tracker "idealTree" already exists` (npm/cli#4273, npm/cli#7596); workaround: regenerasi lockfile + node_modules di drive tempatan (npm 12.0.2) dan salin balik — audited **0 vulnerability**, typecheck/build/budget kekal hijau. `vite` dan `@vitejs/plugin-react` di-pin kepada `8.0.16`/`6.0.2` dalam `package.json` (menggantikan `"latest"`).
- Pint `--test` mendedahkan gaya tertunda dalam fail Fasa A (`EventParticipants` actions/requests, `EventParticipantImport`, request/settings/services, config dan 3 fail test); `vendor/bin/pint` digunakan dan difailkan sebagai commit `7a43b37e`. Fail yang dikecualikan (UTeM normalize seeders, deployment/runbook docs) dibiarkan unstaged.

## Capability Tambahan 17 September 2026 — Public Athlete Directory Pagination

- `/athletes` kini menapis (carian, sport, kategori) dan menyediakan A–Z serta pagination (24 atlet/12 pasukan) di server, dengan state kekal dalam URL; hanya satu halaman kad berada dalam DOM supaya senarai tidak memanjang apabila peserta bertambah.
- `PublicPortalService::athleteDirectory()` memulangkan paginator `rosters`/`athletes` berserta `counts`; cache direktori kini `public-athletes:v3` dengan pilihan sukan/kategori sebagai nama string.
- Pilihan `sports` dan `categories` dalam props direktori `/athletes` ialah nama string (bukan objek translasi), sejajar dengan filter React dan elak React error #31.
- Kemasan UX P0: segmented Teams/Athletes dengan kiraan, chip sukan berikon, penapis fakulti + susunan, skeleton/loading dengan `aria-busy`, dan empty state boleh tindak.
- Suite penuh **508/508** (2,478 assertions); ujian pagination/filter/fakulti/susunan dalam `PublicPortalTest`.

## Capability Tambahan 21 September 2026 — Public Sports Programme Quota & Venue

- `/sports` kini memaparkan quota maksimum atlet lelaki, atlet perempuan dan pegawai bagi setiap acara berdasarkan konfigurasi `SportCategory`.
- Venue acara daripada `Event.venues` turut dipaparkan pada kad sukan; nilai `—` atau `Venue Belum Ditetapkan` digunakan apabila konfigurasi belum lengkap.
- Regression test ditambah untuk memastikan quota dan venue dihantar dalam payload public portal.

## Capability Tambahan 9 September 2026 — Bulk Import Peserta/Kontinjen (Session-level)

- Import pukal peserta/kontinjen aras session melalui dua langkah preview→confirm: `POST /participants/import/preview` mem-parse CSV/XLSX, menjalankan per-row validation (name wajib, participant_type/status/is_active enum, email format, duplicate name/slug dalam organisasi), menyimpan baris sah dalam Cache 30 min dengan token UUID, dan memaparkan validation report.
- `POST /participants/import/confirm` mencipta semua peserta dalam satu DB transaction (all-or-nothing); sebarang kegagalan di-rollback dan token dibuang. Token yang tamat/kaput memberi mesej jelas tanpa menjejaskan data.
- Template import tersedia di `/participants/import/template` (`participants.import.template`); UI Import button + dialog preview dengan senarai baris sah/error ditambah pada halaman Participants.
- Suite penuh kini **506/506** hijau (routes 153, testFiles 99); 8 ujian feature baharu dalam `ParticipantImportTest`.

## Capability Tambahan 8 September 2026 — Print-Friendly Result Sheet

- PDF resmi `exports.resultSheet` dengan skor akhir, pemenang, status kelulusan, metadata submitted/approved-by dan garis tandatangan; tenant-scoped dan digabungkan sebagai butang print pada setiap baris Result dalam Results workspace.
- Suite penuh kini **498/498** hijau (routes 150, testFiles 98).

## Capability Tambahan 8 September 2026 — Match Schedule Conflict Validation

- `MatchScheduleConflictValidator` menyekat penciptaan/kemaskini match yang bertindih masa (venue sama dalam tetingkap 120 minit, atau participant bermain serentak dalam dua match) sebelum jadual diterbitkan; digabungkan ke `MatchController::store`/`update` dengan mesej ralat jelas.
- 6 ujian feature baharu; suite penuh kini **496/496** hijau (testFiles 98).

## Capability Tambahan 8 September 2026 — Export Medal Tally & Suite Cleanup

- Per-session medal tally PDF/XLSX export (`MedalTallyExport`, `exports.medals.{pdf,excel}`) dengan tenant scoping dan authorization `export-data`; butang ditambah pada halaman admin Rankings.
- Matriks inventori dikemas kini kepada `149 routes / 66 migrations / 97 testFiles`; suite penuh **490/490** lulus (tiga ujian export baharu ditambah).
- `ExampleTest::test_public_shell_is_self_hosted_and_has_basic_search_metadata` dibetulkan: assertion lapuk `assertDontSee('activity-logs.index')` dibuang kerana full Ziggy map sengaja di-embed untuk peralihan login Inertia (dijaga oleh authorization server-side); ini menutup kegagalan pre-existing terakhir.

## Capability Tambahan 8 September 2026 — Fasa A Event Participant Workflows

- State machine status pendaftaran dengan `canTransitionTo()` validated; `notes` wajib untuk reject; batch approve/reject pada `event-participants.batch-status`.
- Import pukal CSV/XLSX (Maatwebsite) ke `/event-participants/import` dengan template muat turun, per-row validation report, skip duplicate/unknown-event serta pentadbiran error tanpa rollback separa.
- Conflict detection per peserta melalui `ParticipantScheduleConflictService`; badge + tooltip dalam workshop Index.
- Withdraw dan restore registrations yang di-soft-delete; `EventParticipantPolicy` di-hardening supaya same-org non-admin tanpa permission row tidak lagi menerima 500.
- Halaman workshop Event Participants ditulis semula: bulk-select toolbar, import/withdraw actions dan dialogs.
- SUITE: 11/11 `EventParticipantBatchTest`, 486/487 PHPUnit penuh (satu kegagalan `ExampleTest` pre-existing di luar skop), semua CI gates tempatan hijau.

## Capability Tambahan 21 Ogos 2026

- `/athletes` dan `/athletes/{squadMember}` mendedahkan directory roster confirmed tanpa data sensitif serta performance rasmi pasukan.
- `/results/manage` merekod scorer individu untuk sport dengan `scoring_mode=individual`; hanya roster athlete aktif/confirmed boleh dipilih.
- `/schedule` dan homepage mengumpulkan scorer di bawah participant masing-masing; score 0 tidak memaparkan section scorer.
- Migration `2026_08_21_120000` dan `2026_08_21_120001` telah dijalankan pada runtime workspace.

## Production Awam Yang Disahkan Semasa Audit Asal

Portal production terdiri daripada homepage berseksyen di `/` plus halaman awam `/matches`, `/sports`, `/schedule`, `/results`, `/faculties`, `/venues`, `/live`, `/news`, `/downloads`, `/faq`, `/about`, `/general-information`, `/jawatankuasa-induk`, `/jawatankuasa-pelaksana`, `/pengerusi-permainan`, `/tarikh-penting` dan `/contact-us`. Product owner mengesahkan SAF 2026 mempunyai satu tournament, 30 acara dan 8 kontinjen. Tarikh 13–25 Oktober 2026 yang direkod pada audit asal telah digantikan; tarikh semasa ialah Fasa 1: 4–6 Disember 2026 dan Fasa 2: 12–13 Disember 2026. Kini `/matches`, `/results` dan `/live` ialah redirect 301 ke `/schedule`. Rekod pertandingan boleh dikemas kini melalui pentadbiran jika maklumat rasmi berubah; pengesahan ini tidak membuktikan deployment release candidate semasa.

## Baki Sebelum Release Production

1. Operator menyediakan mail transport sebenar, secret storage dan approved cutover window; kemudian runtime ditukar kepada baseline production selamat.
2. DBA menghadkan principal kepada schema STMS dan merekod grants.
3. Jadual backup/internal health token diaktifkan pada runtime dan release preflight mesti hijau.
4. Deployment disahkan melalui worker/scheduler restart, authenticated smoke/Playwright dan release tag.
5. Reset-password mail delivery direkod sebelum email verification diaktifkan.

**Last updated:** 12 November 2026.
