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
- Setiap bank (lewat package `core-bank/master` yang sudah terpasang di semua bank) mengirim exception/error terstruktur ke endpoint DSN yang bisa dikonfigurasi (kompatibel Sentry), memakai SDK resmi `sentry/sentry-laravel` (open-source, MIT) — bukan server Sentry itu sendiri, yang tetap infrastruktur milik user.
- Setiap bank menjalankan backup database tenant terjadwal (mengikuti pola `report-status`: self-registered ke Scheduler lewat `MasterServiceProvider::booted()`), dengan retensi (hapus backup lebih tua dari N hari) dan command restore yang bisa diuji mekanismenya (bukan hanya dump tanpa verifikasi).
- Portal sendiri (databasenya sendiri) juga di-backup terjadwal lewat command sejenis di sisi `portal-provisioning`.

## Non-Goals

- Memasang/menguji phpBolt atau Sentry server sungguhan — keduanya infrastruktur eksternal yang disediakan user sendiri; plan ini hanya membangun titik integrasi dan default aman.
- Dashboard observability di Portal (menampilkan error dari Sentry di UI Portal) — di luar scope; Sentry (atau DSN manapun yang dipasang) sudah menyediakan dashboardnya sendiri.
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

1. **Dipilih — SDK resmi `sentry/sentry-laravel` dengan DSN opsional (kosong = nonaktif, tanpa error); command backup baru di kedua repo mengikuti pola `report-status` (self-registered scheduler, package command untuk bank, Portal punya command sendiri untuk databasenya sendiri).**
   Konsisten dengan pola yang sudah terbukti di Plan 3; SDK-nya sendiri gratis dan open-source (bukan Sentry SaaS berbayar) — hanya server/endpoint tujuannya yang infrastruktur user.
2. **Ditolak — Bangun sistem log-shipping/monitoring sendiri dari nol.**
   Menduplikasi pekerjaan yang sudah diselesaikan dengan baik oleh tool matang gratis; di luar scope dan anti-tujuan ("penerapan yang 'jalan' tapi sebenarnya reinventing the wheel" bertentangan dengan semangat "jangan pakai tools berbayar, TAPI boleh pakai tools gratis/open-source yang sudah matang" seperti disebutkan eksplisit di spec arsitektur sendiri untuk Sentry self-hosted).

## Keputusan Desain

**Di `webcore-style` (`core-bank/master`):**
- `src/Support/CodeEncoder/CodeEncoderContract.php`: method `encode(string $sourcePath, string $destPath): void` — menyalin/mengubah isi `$sourcePath` (direktori) ke `$destPath`.
- `src/Support/CodeEncoder/IdentityCodeEncoder.php`: implementasi default, menyalin direktori apa adanya (tanpa transformasi), dipakai lewat container binding default di `MasterServiceProvider::register()`.
- Command baru `master:backup-database` (mengikuti pola `ReportFeatureStatus`/`SetFeatureFlag`: self-registered di `MasterServiceProvider::booted()` via `Schedule::command(...)->daily()`), men-dump koneksi `tenant` (lewat `mysqldump` dipanggil via `Symfony\Component\Process\Process`, path binary dari config baru `master.backup.mysqldump_path` default `'mysqldump'`) ke direktori lokal (config `master.backup.path`, default `storage_path('app/backups')` — path ini ada di aplikasi HOST yang meng-install package, bukan di package itu sendiri), nama file `{bank_code}-{timestamp}.sql.gz` (gzip langsung lewat pipe), retensi: hapus file lebih tua dari `master.backup.retention_days` (default 30).
- Command `master:backup-restore {file}` — menjalankan proses restore (decompress + pipe ke `mysql` client) terhadap koneksi `tenant`; untuk 1 test, dipakai terhadap skema sementara/koneksi test (sqlite in-memory tidak cocok untuk `mysqldump`/`mysql` CLI nyata — strategi test: mock `Process` facade/class, assert command yang dibentuk benar beserta argumennya, bukan eksekusi proses sungguhan; dicatat eksplisit di plan sebagai keterbatasan test, bukan celah tersembunyi).
- Dependency baru: `sentry/sentry-laravel` ditambahkan ke `composer.json` (`require`), `config/sentry.php`-nya di-publish seperti biasa; `SENTRY_LARAVEL_DSN` kosong secara default (SDK sendiri sudah no-op kalau DSN kosong — tidak perlu kode tambahan untuk itu, perilaku bawaan SDK).

**Di `portal-provisioning`:**
- Migrasi aditif: `banks.bundle_encoded_master` (boolean, default `false`).
- `PackageBuilderService::build()` mendapat langkah baru, HANYA dijalankan kalau `$bank->bundle_encoded_master === true`: salin `base_path('vendor/core-bank/master/src')` (MASTER yang terpasang di Portal sendiri — Portal sudah require `core-bank/master` sebagai dependency) ke `{$buildPath}/vendor-master/src`, panggil `app(CodeEncoderContract::class)->encode(...)` pada direktori itu, lalu `composer.json` yang dihasilkan diganti dari `"require": {"core-bank/master": "^1.0"}` + `repositories: [vcs]` menjadi `"repositories": [{"type": "path", "url": "./vendor-master"}]` + `"require": {"core-bank/master": "*"}` (composer path-repository, tidak perlu jaringan sama sekali saat instal di VM bank). **Keterbatasan yang dicatat eksplisit, bukan disembunyikan:** versi MASTER yang dibundel selalu versi yang SEDANG terpasang di Portal saat build dijalankan, bukan versi arbitrer sesuai `master_version` constraint bank — membangun dari versi MASTER historis arbitrer di luar scope plan ini (butuh checkout git terpisah per versi, pekerjaan signifikan tersendiri).
- Command baru `backup:portal-database` (Portal sendiri, bukan lewat package) — pola sama (mysqldump + gzip + retensi) untuk database Portal sendiri, dijadwalkan lewat `routes/console.php` atau `bootstrap/app.php` scheduling (ikut konvensi Laravel 13 yang dipakai Portal, bukan `MasterServiceProvider` karena ini bukan package).
- `sentry/sentry-laravel` juga ditambahkan ke Portal (DSN env terpisah dari bank — `SENTRY_LARAVEL_DSN` tetap, tapi nilainya beda per deployment, tidak ada kode yang perlu tahu bedanya).

## Review Focus

- Backup yang "berhasil" padahal dump kosong/corrupt (proses `mysqldump` exit 0 tapi file 0 byte) — command harus memeriksa ukuran file hasil sebelum menganggap backup sukses.
- Encoder yang dipanggil untuk bank dengan `bundle_encoded_master=false` secara tidak sengaja (regresi ke semua bank existing) — test eksplisit: bank default tidak memanggil `CodeEncoderContract` sama sekali.
- Retensi backup yang menghapus SEMUA file (termasuk yang baru) kalau config `retention_days` salah diisi 0 atau negatif — harus divalidasi/dibatasi minimum masuk akal.
- DSN Sentry yang ikut ke file package/log dalam bentuk readable (DSN mengandung semacam token akses) — pastikan `.env.example` yang dihasilkan `PackageBuilderService` hanya berisi nama key `SENTRY_LARAVEL_DSN=` kosong, bukan nilai yang pernah di-set user di Portal.
- Command restore yang menerima nama file dari argumen CLI tanpa validasi path (path traversal ke file di luar direktori backup) — harus divalidasi hanya menerima nama file di dalam direktori backup yang dikonfigurasi.
