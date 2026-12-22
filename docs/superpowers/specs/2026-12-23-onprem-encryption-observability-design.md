# On-Prem Encryption & Observability — Desain

**Status:** Draft, dieksekusi otomatis atas instruksi eksplisit pemilik produk ("lanjutkan semua fitur sampai selesai") — tidak ada jeda review manusia sebelum eksekusi; keputusan desain di bawah adalah ruling pelaksana, dicatat supaya bisa dikoreksi belakangan.
**Repo yang disentuh:** `portal-provisioning` (build pipeline, backup Portal, observability Portal), `webcore-style` (command backup bank, observability bank, kontrak encoder)
**Berangkat dari:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md`, bagian "Keamanan Kode: Enkripsi untuk Paket On-Prem" dan "Syarat Wajib Sejak Hari Pertama" (poin observability + backup; audit trail, enkripsi data sensitif, dan permission menu **sudah selesai di Plan 1** — `AuditService`, `SensitiveDataService`, `MenuPermissionService` sudah ada di `webcore-style/src/Services/`, tidak disentuh ulang di plan ini).

## Ruling Urutan Eksekusi (dicatat di sini karena mengubah urutan yang diminta user)

User meminta Plan 4 (Patch & Deployment) lalu Plan 5 (plan ini). **Saya membalik urutan: Plan 5 dieksekusi lebih dulu.** Alasan: pengecekan langsung ke `PackageBuilderService::build()` (portal-provisioning) menunjukkan paket yang dibangun hari ini hanya berisi 4 file konfigurasi (`bank.config.php`, `composer.json`, `.env.example`, `starter-features.json`) — **bukan kode MASTER sungguhan**. `composer.json` yang dihasilkan menyuruh `composer install` menarik source `core-bank/master` mentah-mentah dari GitHub (VCS repository) saat instalasi di VM bank, bukan membundel salinan kode yang sudah di-encode. Ini bertentangan langsung dengan syarat wajib arsitektur: "Paket yang dikirim ke bank on-prem tidak boleh berisi kode MASTER yang terbaca." Plan 4 (patch) bekerja dengan men-diff dua versi "paket yang sudah dibangun" — kalau Plan 4 dikerjakan dulu di atas format paket yang masih mentah ini, logika diffing itu harus ditulis ulang begitu Plan 5 mengubah bentuk paket. **Biaya kalau ruling ini salah:** tidak ada pekerjaan hilang — Plan 4 tetap bisa jalan di atas format lama kalau pada akhirnya saya keliru menilai keterkaitannya; biaya salahnya hanya satu plan dikerjakan "lebih dulu dari yang diminta", bukan pekerjaan yang harus dibongkar ulang. Biaya kalau TIDAK dibalik dan ternyata memang saling bergantung: Plan 4 harus ditulis ulang setelah Plan 5 selesai — jauh lebih mahal. Maka saya pilih membalik urutan.

## Intent & Kenapa

Dua celah terpisah yang sama-sama termasuk "wajib sejak hari pertama" tapi belum ada kodenya sama sekali (dicek langsung: tidak ada baris `phpBolt`, `Sentry`, `backup`, atau `observability` di kedua repo):

1. **Kode MASTER di paket on-prem masih terbaca mentah** (lihat ruling di atas) — bank mana pun yang menjalankan `composer install` dari package hasil Portal hari ini mendapat source PHP MASTER yang sepenuhnya bisa dibaca.
2. **Tidak ada observability maupun backup terjadwal** — kalau satu bank crash atau databasenya rusak, tidak ada mekanisme otomatis yang memberi tahu tim inti atau yang memulihkan data, selain restore manual ad-hoc.

## Goals

- Build pipeline Portal punya titik encode yang jelas (`CodeEncoderContract`), dipakai untuk bank yang ditandai butuh enkripsi on-prem; paket yang dihasilkan untuk bank itu membawa salinan source MASTER sungguhan (bukan rujukan VCS), sudah lewat encoder, tanpa composer perlu menghubungi GitHub saat instal di VM bank.
- Encoder nyata (phpBolt) **tidak diintegrasikan** di plan ini — lisensinya belum terkonfirmasi cocok untuk skala pemakaian (sudah ditandai sebagai risiko terbuka di spec arsitektur sendiri), dan constraint "jangan pernah pakai tools berbayar" berlaku mutlak. Yang dibangun: kontrak + implementasi `IdentityCodeEncoder` (salin apa adanya, tanpa encoding) sebagai default aman, supaya paket tetap berfungsi persis seperti hari ini sampai encoder nyata dipasang oleh user sendiri di infrastrukturnya.
- Setiap bank (lewat package `core-bank/master` yang sudah terpasang di semua bank) mencatat exception/error dalam bentuk terstruktur (JSON: kelas exception, pesan, stack trace, kode bank, versi master, waktu) lewat satu titik ekstensi (`CrashReporterContract`), siap disambungkan ke tool monitoring apa pun (Sentry self-hosted atau lainnya) oleh user sendiri.
- Setiap bank menjalankan backup database tenant terjadwal (mengikuti pola `report-status`: self-registered ke Scheduler lewat `MasterServiceProvider::booted()`), dengan retensi (hapus backup lebih tua dari N hari) dan command restore yang bisa diuji mekanismenya (bukan hanya dump tanpa verifikasi).
- Portal sendiri (databasenya sendiri) juga di-backup terjadwal lewat command sejenis di sisi `portal-provisioning`.

## Non-Goals

- Memasang/menguji phpBolt atau Sentry (atau tool monitoring lain) sungguhan — keduanya infrastruktur eksternal yang disediakan user sendiri; plan ini hanya membangun titik integrasi dan default aman.
- Mengintegrasikan SDK pihak ketiga (`sentry/sentry-laravel` atau sejenisnya) sebagai dependency package — cara kerja auto-wiring SDK semacam itu ke `bootstrap/app.php` APLIKASI HOST (bukan package) tidak bisa diverifikasi dari dalam package tanpa akses ke app nyata, jadi plan ini membangun kontrak sendiri (`CrashReporterContract`, lihat Keputusan Desain) ditambah dokumentasi langkah manual untuk menyambungkannya ke Sentry nyata — bukan dependency Composer baru yang perilaku integrasinya belum terverifikasi.
- Dashboard observability di Portal (menampilkan error dari tool monitoring di UI Portal) — di luar scope; tool monitoring yang dipasang user sudah menyediakan dashboardnya sendiri.
- Disaster recovery otomatis / failover — sudah eksplisit bukan tujuan di level arsitektur.
- Migrasi `banks.deploy_mode` yang sudah ada ('internal'/'external', soal siapa menulis kode override) — kolom baru di plan ini (`bundle_encoded_master`) adalah sumbu terpisah (apakah paket dienkode), tidak menggantikan `deploy_mode`.

## Anti-Goals

- Paket yang katanya "ter-enkripsi" tapi sebenarnya `IdentityCodeEncoder` dipanggil diam-diam tanpa ada yang tahu — nama kelas dan log build harus eksplisit menyebut encoder mana yang dipakai, supaya tidak ada yang keliru percaya kode sudah aman padahal belum.
- Command backup yang gagal diam-diam (exit 0 walau dump sebenarnya kosong/gagal) — harus exit non-zero dan log jelas kalau proses dump gagal.
- Observability yang mengirim data bisnis/nasabah ke pihak ketiga — hanya exception/stack trace/metadata teknis, sama seperti yang sudah jadi prinsip `status:report` di Plan 3 (tidak ada data nasabah ikut terkirim).

## Batasan Global (berlaku ke semua task di plan implementasi nanti)

- Jangan pernah pakai tools berbayar. phpBolt tidak diintegrasikan sebagai encoder nyata di plan ini.
- Jangan tempel apapun ke project existing milik user (`core-bank/core-bank` lama).
- Alur pengiriman kode yang sudah berjalan sepanjang Plan 2-3 tetap berlaku: edit di sandbox → lint `php8.3 -l` → push ke GitHub → user menjalankan PHPUnit asli di mesinnya sendiri → hasil ditempel balik untuk diagnosis.
- `webcore-style` diuji terisolasi lewat Orchestra Testbench (scratch-copy downgrade PHP 8.3 untuk eksekusi nyata, pola yang sudah terbukti sepanjang Plan 3).
- `portal-provisioning` butuh PHP `^8.5`; tidak bisa dieksekusi langsung di sandbox PHP 8.3 — review lewat lint + penelusuran manual.
- Tidak boleh ada secret (token, password, DSN sungguhan, kredensial database) yang ikut ke file hasil `PackageBuilderService::build()` atau ke repo manapun — hanya placeholder/nama key, pola yang sudah berlaku untuk `tenant_db_pass`/`PORTAL_API_TOKEN`.
- Migrasi baru harus aditif saja (kolom/tabel baru, tidak mengubah bentuk tabel yang sudah ada) — risiko rollback yang sudah ditandai eksplisit di spec arsitektur.
- Paket untuk bank dengan `bundle_encoded_master = false` (default) harus tetap identik formatnya dengan output `PackageBuilderService::build()` hari ini — regresi ke test Plan 2/3 yang sudah ada tidak boleh terjadi.

## Pendekatan (Approaches) — Encoding

1. **Dipilih — Kontrak `CodeEncoderContract` + `IdentityCodeEncoder` default, dipanggil dari `PackageBuilderService` hanya saat `bank->bundle_encoded_master === true`.**
   Build tetap jalan sama untuk semua bank existing (flag default `false`); bank yang butuh paket on-prem tersembunyi tinggal di-toggle, dan ganti `IdentityCodeEncoder` ke encoder nyata (binding di `AppServiceProvider`) begitu user sudah pasang phpBolt (atau alternatif lain) di infrastrukturnya sendiri — tidak perlu mengubah kode manapun selain satu binding container.
2. **Ditolak — Integrasikan phpBolt langsung sebagai dependency wajib.**
   Melanggar "jangan pernah pakai tools berbayar" (lisensi belum terkonfirmasi cocok), dan phpBolt tidak terpasang/tidak bisa diverifikasi di sandbox manapun yang saya akses.
3. **Ditolak — Tunda seluruh fitur encoding, tidak bangun kontraknya sama sekali.**
   Tidak menutup gap nyata yang spec arsitektur sendiri tandai wajib; kontrak + default aman tetap memberi nilai (titik ekstensi siap pakai) tanpa melanggar constraint apa pun.

## Pendekatan (Approaches) — Observability & Backup

1. **Dipilih — Kontrak sendiri `CrashReporterContract` + implementasi default `LogCrashReporter` (tulis JSON terstruktur ke channel log khusus), dengan dokumentasi langkah manual menyambungkan ke Sentry self-hosted (atau tool lain) belakangan; command backup baru di kedua repo mengikuti pola `report-status` (self-registered scheduler, package command untuk bank, Portal punya command sendiri untuk databasenya sendiri).**
   Konsisten dengan pola yang sudah terbukti di Plan 3 (titik ekstensi + default aman, bukan dependency pihak ketiga yang perilakunya di luar package tidak bisa diverifikasi dari sandbox ini). `LogCrashReporter` tetap memberi nilai nyata hari ini (log terstruktur, bisa di-ingest log-shipping tool apa pun) tanpa menjanjikan integrasi SDK yang belum teruji.
2. **Ditolak — SDK resmi `sentry/sentry-laravel` sebagai dependency langsung.**
   Auto-wiring SDK itu ke exception handler APLIKASI HOST (bukan package) umumnya butuh baris tambahan di `bootstrap/app.php` milik app yang meng-install package — sesuatu yang tidak bisa saya verifikasi bekerja benar dari dalam package tanpa app nyata untuk diuji, dan penambahan dependency yang perilakunya tidak terverifikasi berisiko memberi rasa aman palsu.
3. **Ditolak — Bangun sistem log-shipping/monitoring sendiri dari nol (server, dashboard, dsb).**
   Jauh di luar scope; cukup titik ekstensi + log terstruktur, biar user pasang tool monitoring matang (gratis/self-hosted) sendiri di atasnya.

## Keputusan Desain

**Ruling tambahan (ditemukan saat menulis plan, bukan saat desain):** `CodeEncoderContract` dipindah seluruhnya ke `portal-provisioning` (bukan `webcore-style`) — ini murni operasi build-time milik Portal (mengenkode salinan MASTER sebelum dizip), tidak pernah dipanggil dari kode yang berjalan di VM bank. Menaruhnya di `webcore-style` akan memaksa `portal-provisioning` menyinkronkan `vendor/core-bank/master`-nya tiap kali interface ini berubah (rantai dependency cross-repo yang tidak perlu), padahal tidak ada kode di bank yang pernah memanggilnya. **Biaya kalau ruling ini salah:** interface harus dipindah lagi — satu PR kecil, bukan pekerjaan besar. Lihat bagian "Di `portal-provisioning`" di bawah untuk lokasi barunya.

**Di `webcore-style` (`core-bank/master`):**
- Command baru `master:backup-database` (mengikuti pola `ReportFeatureStatus`/`SetFeatureFlag`: self-registered di `MasterServiceProvider::booted()` via `Schedule::command(...)->daily()`), men-dump koneksi `tenant` (lewat `mysqldump` dipanggil via `Symfony\Component\Process\Process`, path binary dari config baru `master.backup.mysqldump_path` default `'mysqldump'`) ke direktori lokal (config `master.backup.path`, default `storage_path('app/backups')` — path ini ada di aplikasi HOST yang meng-install package, bukan di package itu sendiri), nama file `{bank_code}-{timestamp}.sql.gz` (gzip langsung lewat pipe), retensi: hapus file lebih tua dari `master.backup.retention_days` (default 30).
- Command `master:backup-restore {file}` — menjalankan proses restore (decompress + pipe ke `mysql` client) terhadap koneksi `tenant`; untuk 1 test, dipakai terhadap skema sementara/koneksi test (sqlite in-memory tidak cocok untuk `mysqldump`/`mysql` CLI nyata — strategi test: mock `Process` facade/class, assert command yang dibentuk benar beserta argumennya, bukan eksekusi proses sungguhan; dicatat eksplisit di plan sebagai keterbatasan test, bukan celah tersembunyi).
- `src/Support/CrashReporter/CrashReporterContract.php`: method `report(\Throwable $e, array $context = []): void`.
- `src/Support/CrashReporter/LogCrashReporter.php`: implementasi default, menulis `Log::channel('crash')->error(...)` dengan payload JSON (kelas exception, pesan, trace sebagai string, `$context` — isinya kode bank + versi master, diisi pemanggil, BUKAN data nasabah), dipakai lewat container binding default di `MasterServiceProvider::register()`. Channel `crash` didaftarkan lewat `config('logging.channels.crash')` kalau host belum mendefinisikannya sendiri (host boleh override penuh — misalnya mengarahkan channel itu ke driver yang sudah terhubung ke Sentry via `bootstrap/app.php` mereka sendiri; package tidak memaksa satu driver tertentu).
- README MASTER mendapat bagian baru (pola sama seperti bagian WAJIB cron dari Plan 3): cara opsional menyambungkan channel `crash` ke Sentry self-hosted sungguhan (tambah `sentry/sentry-laravel` di `composer.json` APLIKASI BANK — bukan di package MASTER — lalu set driver channel `crash` ke `'sentry'` di `config/logging.php` bank itu). Ini langkah manual milik tim yang mengoperasikan bank, didokumentasikan bukan diotomasi, karena package tidak bisa mengedit `bootstrap/app.php`/`config/logging.php` milik app host.

**Di `portal-provisioning`:**
- `app/Support/CodeEncoder/CodeEncoderContract.php`: method `encode(string $sourcePath, string $destPath): void` — menyalin/mengubah isi `$sourcePath` (direktori) ke `$destPath`.
- `app/Support/CodeEncoder/IdentityCodeEncoder.php`: implementasi default, menyalin direktori apa adanya (tanpa transformasi), dipakai lewat container binding default di `AppServiceProvider::register()`. Ganti binding ini ke encoder nyata (mis. `PhpBoltCodeEncoder`, belum dibangun — lihat Goals) begitu user sudah pasang phpBolt sendiri di infrastrukturnya.
- Migrasi aditif: `banks.bundle_encoded_master` (boolean, default `false`).
- `PackageBuilderService::build()` mendapat langkah baru, HANYA dijalankan kalau `$bank->bundle_encoded_master === true`: salin seluruh paket MASTER yang terpasang di Portal sendiri (bukan hanya `src/` — juga `composer.json`-nya sendiri, `resources/views`, dan `database/migrations`, karena `MasterServiceProvider` memuat ketiganya saat runtime; Portal sudah require `core-bank/master` sebagai dependency) ke `{$buildPath}/vendor-master/`, panggil `app(CodeEncoderContract::class)->encode(...)` pada direktori itu, lalu `composer.json` yang dihasilkan diganti dari `"require": {"core-bank/master": "^1.0"}` + `repositories: [vcs]` menjadi `"repositories": [{"type": "path", "url": "./vendor-master"}, {"packagist.org": false}]` + `"require": {"core-bank/master": "*"}` (composer path-repository; `packagist.org: false` wajib ada supaya composer TIDAK jatuh ke Packagist publik mencari nama `core-bank/master` kalau path-repo-nya kosong/rusak — tanpa ini ada celah supply-chain: siapa pun bisa daftarkan nama paket itu di Packagist publik dan kode mereka akan terpasang di VM bank). Versi yang di-stamp ke `vendor-master/composer.json` adalah versi MASTER yang SEDANG terpasang di Portal saat build dijalankan (dibaca dari `composer.lock`/runtime Portal sendiri), bukan `dev-main` tanpa versi — tanpa version tag yang valid, composer menolak dengan error minimum-stability. **Keterbatasan yang dicatat eksplisit, bukan disembunyikan (dua hal, bukan satu):**
  1. Versi MASTER yang dibundel selalu versi yang SEDANG terpasang di Portal saat build dijalankan, bukan versi arbitrer sesuai `master_version` constraint bank — membangun dari versi MASTER historis arbitrer di luar scope plan ini (butuh checkout git terpisah per versi, pekerjaan signifikan tersendiri).
  2. **Koreksi klaim sebelumnya:** paket bundel ini menghilangkan kebutuhan jaringan ke GitHub khusus untuk source MASTER sendiri (tujuan keamanan utama plan ini — mencegah kode PHP proprietary MASTER terbaca mentah lewat VCS). Ini BUKAN klaim "instalasi 100% tanpa jaringan sama sekali" — dependency transitif MASTER (`illuminate/support`, `livewire/livewire`, dkk., puluhan paket) tetap perlu di-resolve lewat Packagist publik seperti aplikasi Laravel/Composer pada umumnya; ini normal dan sama sekali bukan risiko keamanan baru (paket-paket itu sudah open-source publik). Membundel seluruh `vendor/` (termasuk dependency transitif) untuk instalasi benar-benar air-gapped di luar scope plan ini — itu perubahan jauh lebih besar (perlu strategi vendoring/artifact-repository composer tersendiri) dan tidak diperlukan untuk menutup celah keamanan utama yang jadi alasan plan ini (kode MASTER yang terbaca via VCS mentah). Kalau tim produk nantinya butuh instalasi 100% air-gapped (tanpa Packagist sama sekali), itu permintaan terpisah yang jauh lebih besar scope-nya dari plan ini.
- Command baru `backup:portal-database` (Portal sendiri, bukan lewat package) — pola sama (mysqldump + gzip + retensi) untuk database Portal sendiri, dijadwalkan lewat `routes/console.php` atau `bootstrap/app.php` scheduling (ikut konvensi Laravel 13 yang dipakai Portal, bukan `MasterServiceProvider` karena ini bukan package).
- Exception/error di Portal sendiri memakai channel log Laravel bawaan (`config('logging.channels.stack')` sudah ada) — tidak perlu `CrashReporterContract` terpisah di Portal karena Portal bukan package yang didistribusikan ke banyak instalasi; penyambungan ke Sentry (kalau user mau) didokumentasikan dengan cara yang sama persis seperti di MASTER (tambah dependency + arahkan channel, langkah manual).

## Review Focus

- Backup yang "berhasil" padahal dump kosong/corrupt (proses `mysqldump` exit 0 tapi file 0 byte) — command harus memeriksa ukuran file hasil sebelum menganggap backup sukses.
- Encoder yang dipanggil untuk bank dengan `bundle_encoded_master=false` secara tidak sengaja (regresi ke semua bank existing) — test eksplisit: bank default tidak memanggil `CodeEncoderContract` sama sekali.
- Retensi backup yang menghapus SEMUA file (termasuk yang baru) kalau config `retention_days` salah diisi 0 atau negatif — harus divalidasi/dibatasi minimum masuk akal.
- Context yang dikirim ke `CrashReporterContract::report()` tidak boleh pernah memuat data nasabah/bisnis (konsisten dengan prinsip `status:report` di Plan 3) — hanya metadata teknis (kode bank, versi master, nama exception).
- Command restore yang menerima nama file dari argumen CLI tanpa validasi path (path traversal ke file di luar direktori backup) — harus divalidasi hanya menerima nama file di dalam direktori backup yang dikonfigurasi.
