# Feature Activation & Status Reporting — Desain

**Status:** Draft untuk review (belum disetujui)
**Repo yang disentuh:** `portal-provisioning` (mayoritas), `webcore-style` (package `core-bank/master`, dua command baru)
**Berangkat dari:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md` (konsep Feature Gate dua-syarat), `docs/superpowers/plans/2026-12-14-master-core-kontrak-modul.md` Task 9 (catatan eksplisit: "Registry hanya membaca; plan Feature Activation & Status Reporting nanti yang mengisi tabel ini")

## Intent & Kenapa

MASTER Core (selesai) punya Feature Gate dua-syarat: modul aktif untuk sebuah bank hanya jika versi yang diadopsi menyediakannya DAN ada baris `tenant_feature_flags.active = true` di database bank itu. Tapi tidak ada satu pun mekanisme yang **mengisi** tabel itu setelah bank live, dan Portal (yang jadi pusat kendali operasional seluruh bank) **tidak tahu** fitur apa yang sedang aktif di bank mana. Subsystem ini menutup kedua celah itu: Portal jadi satu sumber kebenaran untuk "fitur apa yang SEHARUSNYA aktif" per bank, ops menerapkannya secara manual ke VM bank lewat command yang di-generate Portal, dan bank melaporkan balik **state sebenarnya** secara otomatis dan berkala.

Konteks operasional yang mendasari seluruh desain ini: bank jalan di VM on-prem terpisah, kerap di balik firewall yang hanya mengizinkan koneksi keluar (outbound), dan proses approval internal bank untuk perubahan apa pun bisa lambat (sudah dicatat sebagai risiko umum di spec arsitektur). Model konektivitas yang dipilih — manual untuk penerapan, otomatis untuk pelaporan via outbound call — sudah dikonfirmasi langsung oleh pemilik produk sebagai yang paling realistis.

## Goals

- Portal menyimpan, per bank per modul: status yang diinginkan (desired), status terakhir yang dilaporkan bank (actual), dan kapan laporan terakhir diterima.
- Ops bisa mengubah desired state lewat UI Portal, lalu mendapat command artisan siap-pakai (nilai sudah terisi, tinggal copy-paste) untuk dijalankan di VM bank.
- Bank VM melaporkan state `tenant_feature_flags`-nya ke Portal secara berkala dan otomatis, tanpa perlu ops login ke VM untuk memicunya.
- Portal menampilkan drift secara eksplisit: desired ≠ actual, atau laporan terakhir sudah terlalu lama (bank kemungkinan offline/berhenti melapor).
- Modul baru yang ditambahkan ke MASTER setelah bank sudah live tetap muncul di daftar fitur yang bisa diaktifkan Portal untuk bank itu (tidak terkunci ke starter pack awal saat provisioning).

## Non-Goals

- Observability umum (CPU, disk, log aplikasi, uptime infrastruktur) — itu milik plan terpisah "On-Prem Encryption & Observability".
- Penerapan real-time / instan — tidak ada requirement fitur harus aktif dalam hitungan detik; ini control-plane operasional berkala, bukan feature-flag service real-time ala LaunchDarkly.
- Manajemen role/permission (`menu_permissions`) — sudah ada di MASTER Core, di luar scope ini.
- Eksekusi otomatis command di VM bank oleh Portal — manusia yang menjalankan, sesuai model yang dipilih.

## Anti-Goals

- Portal tidak boleh butuh akses jaringan masuk (inbound) ke VM bank mana pun.
- VM bank tidak boleh menyimpan kredensial Portal baru di luar yang sudah ada; token akses yang baru dibuat mengikuti pola penyimpanan sensitif yang sudah dipakai (`tenant_db_pass`/`SensitiveCast`, hidden dari serialisasi, tidak pernah ditulis ke package/config yang ikut tercommit).
- Tidak boleh ada perubahan yang diterapkan ke bank secara diam-diam tanpa tindakan eksplisit seorang manusia di VM itu — konsisten dengan model manual yang dipilih, supaya tidak ada bank produksi yang berubah tanpa review manusia.

## Batasan Global (berlaku ke semua task di plan implementasi nanti)

- Jangan pernah pakai tools berbayar.
- Jangan tempel apapun ke project existing milik user (`core-bank/core-bank` lama) — semua kerja ini terjadi di `portal-provisioning` dan `webcore-style` yang sudah dimiliki user sendiri di GitHub.
- Alur pengiriman kode yang sudah berjalan sepanjang Plan 2 tetap berlaku: edit di sandbox → lint `php8.3 -l` → push ke GitHub → user menjalankan PHPUnit asli di mesinnya sendiri (Laravel Herd, PHP 8.5.13) → hasil ditempel balik ke sesi ini untuk diagnosis.
- `webcore-style` (package `core-bank/master`) diuji terisolasi lewat Orchestra Testbench — bukan aplikasi Laravel penuh. Command baru apa pun di sana harus bisa diuji lewat Testbench, bukan lewat `php artisan` sungguhan.
- `portal-provisioning` butuh PHP `^8.5`; `php8.3 artisan` di sandbox ini **tidak bisa jalan sama sekali** (parse error di dependency `symfony/http-foundation`). Review tetap lewat pembacaan source vendor asli, bukan eksekusi — persis seperti sepanjang Plan 2.
- Tidak boleh ada secret (token, password) yang pernah ditulis ke file yang ikut dalam package hasil `PackageBuilderService::build()` — pola yang sudah berlaku untuk `tenant_db_pass` (selalu lewat `.env`, tidak pernah lewat `bank.config.php` atau `composer.json`) berlaku juga untuk token Portal baru di plan ini.
- Skema `tenant_feature_flags` yang sudah ada di MASTER (`module_key` unique, `active` boolean, `activated_at` nullable timestamp) **tidak diubah** — command baru di MASTER harus menulis ke skema itu apa adanya, bukan memigrasikan ulang.

## Pendekatan (Approaches)

**Konteks:** pemilik produk sudah memilih model "manual/semi-otomatis" di antara 3 opsi (pull dari VM, push dari Portal, manual+pelaporan-otomatis) — bagian ini mendesain BAGAIMANA model itu dibangun, bukan memilih ulang model konektivitasnya.

1. **Dipilih — Dua mekanisme terpisah: apply manual lokal + report otomatis via scheduler package.**
   Ops menentukan desired state di UI Portal → Portal men-generate command `master:set-feature {module} --active=1|0` dengan nilai literal sudah terisi → ops copy-paste jalankan di VM bank → command menulis langsung ke `tenant_feature_flags` lokal (tidak ada panggilan jaringan sama sekali saat apply) lalu langsung memicu satu kali laporan status supaya ops dapat konfirmasi instan di Portal. Terpisah dari itu, `master:report-status` didaftarkan sendiri oleh `MasterServiceProvider::boot()` ke Laravel Scheduler milik aplikasi host (lewat `Schedule::command(...)->everyFifteenMinutes()`) — ini jalan otomatis asalkan VM punya satu baris cron standar `php artisan schedule:run` setiap menit, yang merupakan syarat setup produksi standar untuk SEMUA aplikasi Laravel, bukan sesuatu yang perlu dibangun subsystem ini.
2. **Ditolak — Command tunggal yang live-call ke Portal saat dijalankan untuk mengambil desired state.**
   Mengaburkan batas "manual vs otomatis" yang sudah jelas dipilih, dan mengharuskan VM online + Portal reachable persis saat ops menjalankan command (titik kegagalan tambahan yang tidak perlu untuk operasi yang seharusnya sesederhana mungkin).
3. **Ditolak — Manual penuh dua arah (ops juga menyalin status aktual secara manual ke Portal).**
   Menghilangkan nilai "pelaporan otomatis" yang eksplisit dipilih pemilik produk, dan membuat data di Portal cepat basi karena bergantung penuh pada kedisiplinan ops.

## Keputusan Desain (bagian "bagaimana" yang sudah diputuskan)

**Di `portal-provisioning`:**
- Tabel baru `bank_feature_states`: `bank_id` (FK, cascade delete), `module_key`, `desired_active` (boolean), `last_reported_active` (boolean nullable), timestamps. Unique `(bank_id, module_key)` — pola identik dengan `bank_starter_features` yang sudah ada. **(Catatan atas temuan builder-check #3, keputusan saya:)** `master_version`/waktu laporan sengaja TIDAK disimpan per-baris di sini (akan redundan — satu bank satu versi terpasang, bukan per-modul); keduanya pindah ke kolom baru di `banks` (lihat di bawah).
- Kolom baru di `banks`: `reported_master_version` (string nullable) dan `last_status_report_at` (timestamp nullable) — diisi oleh endpoint laporan status, terpisah total dari `banks.master_version` yang sudah ada (itu tetap murni **constraint build** yang ops atur untuk `PackageBuilderService`, misal `^1.0`; `reported_master_version` adalah versi **yang benar-benar terpasang** menurut laporan bank, misal `1.2.3` — dua hal ini tidak pernah saling menimpa).
- Baris `bank_feature_states` disinkronkan secara lazy (saat halaman fitur bank dibuka, bukan hanya saat provisioning): untuk setiap module key yang BELUM punya baris untuk bank itu (ModuleCatalog MASTER diakses lewat package yang sudah menjadi dependency Portal), buat baris baru dengan `desired_active` default dari `bank_starter_features` (true jika modul itu dulunya starter feature) atau false kalau bukan. Ini memastikan modul yang ditambahkan ke MASTER sesudah bank live tetap muncul tanpa perlu re-provisioning.
- **Token Portal — keputusan atas temuan builder-check #1 (dokumen draft sebelumnya kontradiktif):** ini token bearer satu-arah seperti Sanctum personal access token, BUKAN pola `SensitiveCast`/`tenant_db_pass` (yang reversible by design karena Portal memang perlu membaca-ulang password DB saat generate package — kebutuhan yang berbeda). Kolom baru di `banks`: `portal_token_hash` (string nullable, hidden dari serialisasi) menyimpan **hash satu-arah** (`hash('sha256', $token)`, dicocokkan lewat `hash_equals()` saat verifikasi — pola yang sama dipakai Sanctum sendiri). Plaintext token betul-betul tidak pernah disimpan di mana pun setelah ditampilkan sekali.
  **Keputusan atas temuan builder-check #2 (alur penerbitan token belum ditentukan):** tombol "Generate/Regenerate Portal Token" ditambahkan ke halaman `banks.show` (route POST baru `banks.{bank}.regenerate-token`), menampilkan token plaintext sekali di halaman berikutnya via flash session (pola yang lazim untuk one-time-reveal token, bukan ditampilkan permanen). Ops menyalinnya ke `.env` VM bank (`PORTAL_API_TOKEN`), persis seperti `tenant_db_pass` sudah bekerja hari ini untuk `DB_PASSWORD`.
- Endpoint API baru `POST /api/banks/{code}/feature-status`, otentikasi via header `Authorization: Bearer <token>` dicocokkan ke `portal_token_hash` (middleware baru, bukan Sanctum — tidak perlu dependency baru untuk satu endpoint). Body: `{ "master_version": "...", "features": { "merchant": true, ... } }`. Meng-upsert `reported_master_version`/`last_status_report_at` di `banks`, dan `last_reported_active` per module_key yang dikirim di `bank_feature_states`. **Keputusan atas temuan builder-check #5:** endpoint ini TIDAK memvalidasi module_key terhadap `ModuleCatalog::registered()` versi Portal saat ini — upsert apa adanya untuk semua module_key yang bank kirim (termasuk modul yang sudah retired atau versi master bank berbeda dari yang Portal kenal), supaya laporan tetap tercatat untuk visibilitas historis alih-alih diam-diam didrop karena Portal kebetulan belum tahu soal modul itu.
- `routes/api.php` baru didaftarkan di `bootstrap/app.php` (`withRouting(..., api: __DIR__.'/../routes/api.php')`) — belum ada sama sekali di aplikasi ini sampai sekarang.
- UI baru di halaman `banks.show`: info bank-level "Terakhir lapor: 5 menit lalu, versi 1.2.3 (`reported_master_version`/`last_status_report_at`)". Tabel modul dengan kolom Desired (toggle/form), Last Reported (badge aktif/nonaktif atau "belum pernah lapor"), indikator drift per baris. Tombol "Generate command" per baris menampilkan command `master:set-feature` siap-salin dengan nilai literal.
  **Keputusan atas temuan builder-check #4 (definisi drift tidak jelas untuk modul yang memang belum pernah diaktifkan):** drift HANYA dihitung untuk kombinasi berikut, supaya modul opsional yang memang belum pernah dinyalakan tidak ikut ditandai "stale" selamanya:
  - `desired_active = true` DAN (`last_reported_active` masih `null`/`false` ATAU `last_status_report_at` bank itu lebih tua dari ambang kesegaran, disarankan 2× interval scheduler = 30 menit) → ditandai "belum diterapkan" atau "laporan kedaluwarsa".
  - `desired_active = false` DAN `last_reported_active = true` → ditandai "masih aktif di bank, seharusnya sudah dimatikan".
  - `desired_active = false` DAN `last_reported_active` masih `null` (belum pernah dinyalakan, memang tidak diminta) → **bukan drift**, baris normal.
- Service baru `FeatureEnablementService`: membaca/menulis desired state, membangun string command, memvalidasi module key terhadap daftar yang diketahui (lihat di bawah — Portal perlu cara mengetahui module key yang valid tanpa menduplikasi `ModuleCatalog` MASTER; karena `core-bank/master` sudah jadi dependency Composer Portal, Portal cukup memanggil `CoreBank\Master\Modules\ModuleCatalog::registered()` langsung, sama seperti yang sudah dilakukan `PackageBuilderService::assertStarterFeaturesAreKnown()` hari ini).

**Di `webcore-style` (package `core-bank/master`):**
- Command baru `master:set-feature {module} {--active=1}`: validasi `module` ada di `ModuleCatalog::registered()` (lempar error jelas kalau tidak), upsert ke `tenant_feature_flags` (`active`, `activated_at` diisi `now()` kalau `active` berubah jadi true, dibiarkan apa adanya kalau dimatikan — konsisten dengan skema yang sudah ada, tidak mengubah strukturnya), lalu langsung memanggil command report-status satu kali (`Artisan::call('master:report-status')`) supaya ops dapat konfirmasi instan.
- Command baru `master:report-status`: baca seluruh baris `tenant_feature_flags`, kirim payload `{ "master_version": "<versi core-bank/master yang benar-benar terpasang, dibaca dari composer runtime>", "features": { "<module_key>": <bool>, ... } }` via HTTP POST ke `PORTAL_BASE_URL` (dari `config('services.portal.base_url')`, didaftarkan lewat `config/services.php` milik aplikasi host — bukan `bank.config.php`, karena ini bukan konfigurasi domain bank melainkan kredensial layanan pihak ketiga) dengan bearer token dari `config('services.portal.token')`. Gagal kirim (network error, VM sedang offline) ditangkap dan di-log, TIDAK melempar exception yang bisa mengganggu scheduler lain.
- `MasterServiceProvider::boot()` mendaftarkan `master:report-status` ke Laravel Scheduler lewat `$this->app->booted(fn () => $this->app->make(Schedule::class)->command('master:report-status')->everyFifteenMinutes())` — pola resmi Laravel untuk package yang mendaftarkan scheduled task sendiri, aplikasi host tidak perlu mengedit `routes/console.php`-nya.
- `BankConfig` TIDAK diubah — token/base-url Portal bukan bagian dari identitas bank, sengaja dipisah ke `config/services.php` + `.env` host, konsisten dengan prinsip "jangan taruh secret di file yang ikut ter-generate/ter-commit".

## Risiko & Trade-off yang Disadari

- **Interval 15 menit berarti drift bisa tidak terdeteksi selama itu** — diterima sebagai trade-off operasional (sama seperti pola graduated-rollout di project lama yang sudah dicatat di spec arsitektur), bukan celah yang terlewat.
- **Command report-status gagal diam-diam kalau VM benar-benar tidak pernah disetup cron-nya** — Portal akan menunjukkan "belum pernah lapor" selamanya; ini bagian dari fungsi drift-indicator itu sendiri (sinyal yang benar, bukan bug), tapi berarti dokumentasi instalasi bank baru WAJIB mencantumkan baris cron `schedule:run` sebagai syarat, bukan opsional.
- **Token Portal yang bocor** memberi penyerang kemampuan mengirim laporan status palsu (bukan mengubah fitur — command `set-feature` tidak pernah menerima input jaringan), jadi dampaknya terbatas pada integritas data status, bukan kontrol atas bank.

## Yang Diserahkan ke Tim Pembangun (plan implementasi nanti)

- Nama file migration persis dan urutan-nya.
- Desain detail view/komponen UI halaman fitur bank (apakah pakai komponen Blade biasa seperti `banks.index`/`banks.show` yang sudah ada, bentuk form per-baris vs bulk-save).
- Format persis pesan error validasi di `master:set-feature` dan `FeatureEnablementService`.
- Test case detail per task (unit test command MASTER via Testbench, feature test endpoint Portal, test drift-indicator di view).
- Apakah `master:report-status` perlu retry/backoff sendiri atau cukup mengandalkan jadwal 15-menit berikutnya sebagai retry alami (rekomendasi: yang kedua, lebih sederhana dan cukup mengingat non-goal "bukan real-time").
