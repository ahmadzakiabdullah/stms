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
- Kedudukan bagi satu kejohanan di `/rankings` tidak lagi kosong: senarai kejohanan dimuat tanpa `organization_id`/`session_id`, jadi `RankingService` tidak dapat menentukan organisasi dan menulis amaran "Unable to calculate tournament rankings without an organization".
- Page awam (`/`, `/schedule`) tidak lagi tertunggak sehingga ~30 saat apabila Open-Meteo lambat: had masa permintaan cuaca kini 2 s sambung / 3 s jumlah tanpa cubaan semula; selepas gagal, tiada permintaan baharu selama 10 minit (penanda `null` lama diabaikan oleh `Cache::has`, jadi setiap pelawat mencuba semula); hanya satu permintaan menyegar pada satu masa; bacaan baik disimpan 15 minit dan bacaan terakhir 24 jam.
- Rekod Keputusan tidak lagi ranap (React #31) apabila sukan/hari mengandungi perlawanan kalah mati yang pasukannya belum diketahui: label tempat kosong (`{name, name_ms}`, cth. "Pemenang SF1") kini dipaparkan ikut bahasa.
- Semakan clash jadual tidak lagi menyekat fakulti yang sama bermain dalam sukan/event berbeza pada masa yang sama. Peserta ialah kontinjen fakulti, jadi clash peserta kini hanya dalam event yang sama; merentas event, clash hanya jika atlet aktif yang sama (padanan no. matrik, atau no. KP jika tiada) berada dalam kedua-dua skuad. Mesej ralat kini menyatakan sebab clash (venue/gelanggang, pasukan sama dalam event, atau nama atlet).
- Susun semula/resequence/rollback fixture tidak lagi gagal apabila event mempunyai perlawanan yang dipadam (`Fixture::parkTrashed()`); kod perlawanan yang dipadam boleh digunakan semula; ralat indeks unik dipaparkan sebagai ralat borang.
- Kod lalai perlawanan dijana di server (`App\Support\MatchCode`, cermin `matchNumber.ts`, vektor bersama `tests/fixtures/match-code-vectors.json`) dan kod tersuai yang bertembung dengan kod lalai perlawanan lain ditolak. Kod dipaparkan secara konsisten pada eksport, helaian perlawanan dan panel keputusan; cache awam dikosongkan selepas susunan berubah.
- Import skuad fakulti menyimpan fail dahulu sebelum diimport (ralat "Path must not be empty") dan tidak lagi memaparkan mesej exception kepada pengguna; padam ahli skuad mematuhi tetingkap pendaftaran.

### Added
- **Sijil Fasa 2**: setiap sijil PDF kini mempunyai kod QR (SVG, pakej `chillerlan/php-qrcode`) yang membuka halaman pengesahan `/sijil/sahkan/{kod}`. Kad baharu "Sijil mengikut fakulti" di `/certificates` memuat turun semua sijil sah sesebuah fakulti dalam sesi, merentas sukan, sebagai satu PDF (dipecah setiap 100 sijil). Admin organisasi dan teknikal sukan boleh memuat turun bagi mana-mana fakulti; wakil fakulti hanya fakulti sendiri.
- **Sijil digital** (`/certificates`, `/sijil`): sijil penyertaan dan pencapaian dikeluarkan bagi setiap acara selepas keputusannya muktamad (ADR-013).
  - Satu templat bagi setiap sesi: awalan nombor siri, kedudukan yang menerima sijil pencapaian (lalai 1–3), nama/jawatan penandatangan, imej latar dan tandatangan (disimpan secara peribadi). Tanpa imej latar, PDF menggunakan bingkai ringkas sementara.
  - Butang "Keluarkan" aktif apabila semua keputusan diluluskan/dikunci dan juara diketahui. Setiap ahli skuad aktif menerima sijil penyertaan; ahli pasukan di tempat yang layak menerima sijil pencapaian. Menekan semula hanya menambah yang belum ada.
  - Kandungan sijil disalin semasa dikeluarkan. Sijil yang salah dibatalkan (dengan sebab) dan dikeluarkan semula.
  - Wakil fakulti memuat turun sijil fakulti sendiri sahaja. Atlet boleh mencari sijil sendiri di `/sijil` dengan no. matrik dan no. KP (had kadar, pautan muat turun bertandatangan 30 minit; dibuka oleh admin). Sesiapa boleh menyemak kesahihan di `/sijil/sahkan/{kod}`.
- Status Portal di Settings: penganjur boleh memilih **Normal**, **Tutup portal awam** (pelawat melihat halaman penyelenggaraan, staf yang log masuk bekerja seperti biasa) atau **Tutup seluruh sistem** (hanya pengguna yang mengurus tetapan boleh masuk), dengan mesej BM/English dan waktu dijangka dibuka semula. Halaman penyelenggaraan memberi HTTP 503 dengan `Retry-After`; log masuk, log keluar, tetapan dan fail sentiasa dibuka; banner merah dipaparkan selagi mod aktif; setiap perubahan direkod dalam Activity Log. Tidak menggunakan `php artisan down`, jadi portal boleh dibuka semula dari UI.
- **Penjaring di Rekod Keputusan**: untuk sukan yang menjejak penjaring individu, setiap gol dipilih daripada senarai atlet pasukan yang disahkan terus pada kad perlawanan (pilihan, tetapi semua atau tiada). Penjaring yang sudah direkod dipaparkan pada kad.
- **Status Live** (`POST /results/record/{match}/live`, `results.live`): butang "Mula perlawanan (Live)" di Rekod Keputusan menandakan perlawanan `in_progress` supaya ia dipaparkan sebagai Live di jadual awam; boleh dibatalkan sebelum keputusan disimpan. Hanya untuk sukan yang diurus, dan hanya sebelum keputusan wujud.
- **Rekod Keputusan** (`/results/record`, `Results/Record`): page kemasukan keputusan di tepi gelanggang untuk admin-sport dan technical-sport, direka untuk telefon.
  - Pilih sukan (bilangan perlawanan tertunggak ditunjukkan), kemudian hari ("Belum ada keputusan" atau tarikh). Page dibuka terus pada perlawanan hari ini.
  - Setiap perlawanan ada butang −/+ besar dan kotak skor. Pemenang ditetapkan daripada skor; jika skor sama dalam perlawanan kalah mati, atau seri tidak dibenarkan bagi sukan itu, pemenang mesti dipilih.
  - Keputusan yang masih menunggu kelulusan boleh disunting terus di situ; yang sudah rasmi dibetulkan melalui borang penuh (dengan sebab pembetulan); yang dikunci dipaparkan sahaja.
  - Simpanan kembali ke page yang sama (`return_to=record`); page Keputusan tetap menerima simpanannya sendiri seperti biasa.
- Menu admin-sport/technical-sport diringkaskan: "Meja Kerja Sukan" menggantikan "Papan Pemuka", "Rekod Keputusan" diletak paling atas dalam Operasi Pertandingan, dan "Acara" (tiada tindakan untuk role ini) disembunyikan. Butang "Rekod keputusan" di Meja Kerja Sukan kini membuka page ini pada sukan dan hari perlawanan tersebut.
- **Meja Kerja Sukan** (`SportDesk/Index`): dashboard baharu untuk admin-sport dan technical-sport. Ia memaparkan perlawanan hari ini, perlawanan yang belum ada keputusan, keputusan dan masa timed yang menunggu kelulusan, serta kemajuan setiap sukan. Butang "Rekod keputusan" membuka borang keputusan terus untuk perlawanan itu (`/results/manage?record=<id>`; `?edit=<id>` untuk pembetulan).
- Technical-sport boleh meluluskan keputusan terus dari dashboard, satu-satu atau beberapa sekaligus (`POST /results/approve-batch`). Keputusan yang tidak lagi berstatus *submitted* dilangkau.
- Notifikasi kerja (`SportDeskNotification`, dihantar terus tanpa queue, dengan mesej BM/EN dan pautan tindakan):
  - keputusan perlawanan atau masa timed baharu → technical-sport;
  - keputusan diluluskan/dikunci/dibuka semula → admin-sport sukan berkenaan (satu notis bagi setiap sukan untuk kelulusan berkumpulan);
  - perlawanan baharu, perubahan masa/venue, perlawanan dijana → admin-sport;
  - peringatan harian bagi perlawanan yang belum ada keputusan → admin-sport (`stms:remind-overdue-results` jam 08:00, dan juga dihantar semasa pengguna membuka sistem jika scheduler tidak berjalan; sekali sehari).
- Klik notifikasi di loceng membawa terus ke page tindakan.
- Technical-sport kini boleh meluluskan dan menarik balik kelulusan keputusan acara catatan masa (sebelum ini hanya org-admin/super-admin), selaras dengan keputusan perlawanan. Teks borang keputusan kini menyebut kelulusan oleh pengarah teknikal, bukan pentadbir organisasi.
- Menu **Timed Results** (`/timed-results`) untuk super-admin, org-admin, technical-sport dan admin-sport: senarai acara catatan masa yang boleh diisi (admin-sport hanya sukan sendiri), dengan bilangan masa direkod dan status. Sebelum ini pautan ke halaman isi masa hanya kelihatan kepada super-admin.
- Halaman awam Jadual (`/schedule`) kini memaparkan acara catatan masa (cth. Berbasikal) pada setiap hari acara berlangsung, dengan venue, bilangan fakulti dan pautan ke keputusan rasmi. Sebelum ini jadual hanya menyenaraikan perlawanan, jadi acara tanpa perlawanan tidak muncul.
- Satu kad perlawanan untuk halaman Jadual dan halaman sukan (`PublicFixtureCard`): pasukan tuan rumah di kiri, skor atau masa di tengah, pasukan lawan di kanan.
  - Kad memaparkan singkatan fakulti dan logo lebar 96×48px (80×40px di telefon).
  - Halaman sukan guna mod `compact`, iaitu pengepala satu baris (kod perlawanan dan tempat) tanpa footer, kerana senarai sudah dikumpul ikut hari.
  - Tab Jadual memaparkan 2 lajur kad di desktop.
- Logo fakulti di halaman awam dipaparkan dalam kotak lebar 2:1 (`ParticipantLogo` `shape="wide"`), kerana kebanyakan logo fakulti ialah wordmark dengan nisbah 1.4–2.9:1 yang mengecil dalam kotak segi empat:
  - Baris perlawanan dan carta kalah mati: 72×36px.
  - Jadual kedudukan dan keputusan catatan masa: 96×48px (80×40px di telefon).
- Halaman awam memaparkan singkatan fakulti (cth. **FTKIP**) dan bukan nama penuh dalam baris perlawanan, jadual kedudukan, carta kalah mati dan keputusan catatan masa.
  - Singkatan diambil daripada slug peserta apabila slug itu kod ringkas, iaitu 2–8 huruf atau nombor tanpa sempang (`Participant::publicShortName()`); slug lain (cth. atlet individu) terus memaparkan nama penuh.
  - Nama penuh kekal sebagai tooltip dan untuk pembaca skrin.
  - Logo dibesarkan: 36px dalam baris perlawanan dan carta, 48px dalam jadual kedudukan.
- Reka bentuk baharu halaman sukan awam (`/sports/{sport}`):
  - Jalur "Sedang berlangsung / Seterusnya / Keputusan terkini" di bahagian atas.
  - Tab **Ringkasan** (kedudukan kumpulan bersama perlawanan akan datang dan carta kalah mati) menjadi tab lalai.
  - Tab **Jadual** menyusun semua perlawanan ikut hari, dengan penapis Akan datang/Selesai/Semua dan penapis kumpulan.
  - Peringkat kalah mati dipaparkan sebagai carta bracket (standard dan double elimination).
  - Jadual kedudukan menanda pasukan yang layak dan menunjukkan prestasi 5 perlawanan terakhir.
  - Hero menggantikan kotak statistik dengan pemilih acara dan kemajuan acara.
  - Kuota skuad dipindahkan ke bahagian "Untuk pengurus pasukan".
  - Halaman dimuat semula setiap 60 saat semasa ada perlawanan langsung.
  - Payload acara kini membawa `qualifiers`: tetapan `qualifiers_per_pool` untuk bracket merentas kumpulan, 4 untuk playoff double elimination, dan `null` untuk liga yang tamat di jadual.
- Playoff **double elimination** 4 teratas selepas liga satu kumpulan (cth. e-sukan): peringkat `upper_r1` (Kedudukan 1 vs 4, 2 vs 3), `lower_r1`, `upper_final`, `lower_final` dan `final`. Pasukan diisi automatik daripada jadual liga apabila semua perlawanan kumpulan selesai, dan pemenang/kalah bergerak sendiri ke perlawanan seterusnya apabila keputusan direkod. Pasukan yang belum diketahui dipaparkan sebagai "Kedudukan 1", "Pemenang ML29", "Kalah ML32". Pingat: pemenang akhir emas, kalah akhir perak, kalah `lower_final` gangsa (kalah `lower_r1` tempat ke-4). Logik dalam `DoubleEliminationService`.
- Format acara baharu **Catatan masa** (`timed`) untuk acara yang disusun mengikut catatan, bukan perlawanan (cth. berbasikal). Penganjur merekod masa setiap fakulti di `/events/{event}/performances` (format `j:mm:ss.000`, `m:ss.000` atau saat; boleh tampal satu lajur dari Excel) dengan status DNF/DNS/DQ; kedudukan dikira automatik (masa sama berkongsi kedudukan). Susunan boleh ditetapkan per acara (terpantas atau nilai tertinggi dahulu). Org-admin meluluskan keputusan sebagai rasmi; hanya keputusan rasmi dipaparkan di halaman sukan awam (tab "Keputusan" dengan masa dan beza masa) dan dikira dalam pingat. Menarik balik kelulusan memerlukan sebab dan direkod dalam log aktiviti. Jadual baharu `event_performances`; lajur `events.performance_order`, `performances_approved_by/at`.
- Pingat kini dikira daripada `EventPodiumService` untuk semua format: kalah mati (akhir dan tempat ke-3), **liga** (jadual rasmi kumpulan tunggal selepas semua perlawanan diluluskan) dan catatan masa (selepas diluluskan). Sebelum ini acara liga tidak menghasilkan pingat. Fakulti yang mendapat pingat tanpa sebarang keputusan perlawanan kini turut disenaraikan dalam jadual pingat.
- Jadual peringkat kalah mati (separuh akhir 1 dan 2, tempat ke-3/4, akhir) boleh dijana sebelum peringkat kumpulan tamat, selepas fixture kumpulan wujud, supaya kod, masa dan venue diterbitkan awal. Pasukan yang belum diketahui dipaparkan mengikut cara layak (cth. "Johan Kumpulan A", "Naib Johan Kumpulan B", "Pemenang BC13", "Kalah BC13") di laman awam dan pengurusan perlawanan. Apabila liga tamat, pasukan separuh akhir diisi ke dalam perlawanan sedia ada tanpa mengubah kod, masa atau venue; memindah pasukan antara kumpulan tidak lagi memadam jadual kalah mati.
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

### Entri lebih awal

Entri bertarikh 23 September 2026 dan sebelumnya diarkibkan di [`docs/archive/CHANGELOG-2026-06-to-09.md`](docs/archive/CHANGELOG-2026-06-to-09.md).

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
