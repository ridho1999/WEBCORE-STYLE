# MASTER Core — Kontrak Modul & Fondasi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bangun package privat `master` (langkah pertama dari 5 subsystem plan: MASTER Core, Portal-Provisioning, Feature Activation & Status Reporting, Patch & Deployment, On-Prem Encryption & Observability) — fondasi kontrak modul (kolom/query/slot/field-form/filter/aksi), registry, paginasi cursor global, katalog field & filter global, aksi CRUD standar (dengan whitelist field & validasi) + export/import + aksi custom yang satu implementasi untuk semua modul, override kolom-query, escape hatch override penuh, tampilan list berbasis Livewire tanpa form submit tradisional, dan empat syarat wajib hari pertama yang bersifat kode (audit trail, keamanan data sensitif/masking termasuk di tampilan list, permission menu, satu sesi aktif per akun) — tanpa menyentuh Portal, patch/deploy, atau enkripsi on-prem, yang masing-masing jadi plan terpisah.

**Architecture:** `master` adalah package Composer privat berdiri sendiri (bukan aplikasi Laravel penuh), diuji dalam isolasi memakai Orchestra Testbench. Satu modul contoh (`merchant`) dibangun sebagai implementasi nyata pertama untuk membuktikan kontrak modul (kolom, query, slot, field form, filter, aksi — semua deklaratif) bisa di-resolve tiga cara berbeda — Base murni, Base + override kolom/query dari lapisan bank, atau override penuh — dan ketiganya tetap memakai komponen global yang sama (paginasi cursor, katalog field/filter, aksi CRUD standar dengan whitelist & validasi, export/import, aksi custom, feature gate, permission, audit, masking data sensitif) tanpa modul menulis ulang tombol, filter, form, atau paginasinya sendiri. Semua interaksi modul (list, filter, CRUD, aksi custom) tampil lewat komponen Livewire, bukan `<form>` HTML tradisional maupun API JSON terpisah — Livewire memanggil Eloquent/service MASTER langsung di server dan AJAX-nya otomatis lewat `wire:click`/`wire:submit.prevent`.

**Tech Stack:** PHP 8.5 (minimal 8.5.13), Laravel 13 (`illuminate/*` ^13 sebagai dependency, bukan full app), `livewire/livewire` ^3 untuk interaksi tanpa form submit/reload, Tailwind CSS v4 untuk styling view (config CSS-murni lewat `@theme`, warna tema per bank lewat CSS custom property — lihat spec), `orchestra/testbench` untuk menjalankan package ini di dalam konteks aplikasi Laravel saat test, PHPUnit, SQLite in-memory untuk database test. Semua tool pengembangan gratis/open-source, sesuai batasan "tidak pakai aplikasi berbayar". PHP 8.6 TIDAK dipakai untuk saat ini: baru rilis 19 November 2026, dan phpBolt (Keamanan Kode: Enkripsi untuk Paket On-Prem) belum punya build terkonfirmasi untuknya — memakainya sekarang berisiko merusak jalur enkripsi on-prem yang sudah diputuskan.

**Spec:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md`

## Global Constraints

- PHP 8.5 (minimal 8.5.13) dan Laravel 13 sebagai basis teknologi (Batasan). BUKAN PHP 8.6 — baru rilis 19 November 2026, ekosistem Composer (termasuk phpBolt yang dipakai paket on-prem) belum tentu kompatibel. Project acuan (core-bank lama) masih di PHP 8.4/Laravel 12, tapi itu tidak mengikat MASTER: MASTER adalah package Composer terpisah dengan VM sendiri per bank, tidak berbagi runtime dengan core-bank lama. Laravel 12 sendiri sudah lewat masa bug-fix (berhenti 13 Agustus 2026, EOL total 24 Februari 2027), jadi project baru langsung mulai di Laravel 13 (PHP 8.3–8.5, upgrade dari 12 tergolong ringan).
- Tailwind CSS v4 untuk semua view yang dibangun (list, dan form/filter/aksi di plan berikutnya); warna tema per bank lewat CSS custom property yang diisi dari `BankConfig::theme()`, bukan compile Tailwind terpisah per bank.
- **PHP Attributes Laravel 13** dipakai menggantikan properti class HANYA kalau dua syarat terpenuhi: (1) argumennya bisa berupa ekspresi konstan compile-time (scalar/array/`::class`) — TIDAK bisa kalau butuh `\Closure` atau nilai yang di-resolve saat runtime; (2) tidak menduplikasi sumber kebenaran yang sudah ada di tempat lain (mis. `formFields()`). Konkretnya di Plan 1: `#[Table('merchants')]` dan `#[Guarded([])]` dipakai di model `Merchant` (Task 4) — `Guarded([])` dipilih, BUKAN `#[Fillable([...])]`, karena `CrudActionService` (Task 6) sudah jadi satu-satunya sumber kebenaran untuk field yang boleh ditulis (lewat `formFields()`); kalau model juga mendeklarasikan `$fillable`/`#[Fillable]` sendiri, itu daftar kedua yang harus disinkronkan manual — persis pola "daftar pengecualian terduplikasi" yang ditemukan bermasalah di project lama (lihat spec, bagian Migrasi dari Project Lama). Konsekuensinya: model TIDAK boleh dipanggil `::create()`/`fill()` dari luar `CrudActionService` — satu-satunya jalur tulis yang sah. `#[Cast(...)]` dipakai di model fixture Task 11 (argumen `SensitiveCast::class` tetap konstan). `#[Fillable]`, `#[Unguarded]`, `#[Hidden]`/`#[Visible]` TIDAK dipakai di Plan 1 — tidak ada field sensitif di modul Merchant yang perlu disembunyikan dari serialisasi, dan `#[Unguarded]` bertentangan langsung dengan prinsip whitelist proyek ini. Atribut queue job (`#[Tries]`, `#[Queue]`, dst.) dan command (`#[Signature]`) TIDAK dipakai di Plan 1 karena tidak ada queued job atau Artisan command sama sekali di 16 task ini — baru relevan nanti di rencana Feature Activation & Status Reporting (`status:report`) dan Patch & Deployment. Atribut controller (`#[Middleware]`, `#[Authorize]`) TIDAK dipakai karena MASTER tidak punya controller tradisional — route menunjuk langsung ke komponen Livewire full-page, dan gate-nya memang sengaja ditaruh di `mount()` (Task 12), bukan di middleware controller.
- Package `master` adalah package privat berversi semver (Pendekatan B) — bukan satu repo gabungan dengan lapisan bank.
- Skema database tenant yang sudah ada (mis. tabel `merchants`) pada dasarnya tidak diubah; plan ini terutama menambah tabel baru yang aditif untuk infrastruktur baru (feature flag, audit log, menu permission) — tidak ada migrasi skema besar (Batasan, Bukan Tujuan). **Satu pengecualian eksplisit, by design:** delete di seluruh sistem ini WAJIB soft-delete, bukan hard-delete (keputusan final, menggantikan opsi "tetap hard-delete" yang sempat dipertimbangkan) — ini mengharuskan kolom `deleted_at` ada di `merchants`, walau belum diketahui pasti apakah skema lama sudah punya kolom ini. Ditangani lewat SATU migration aditif-defensif (`Schema::hasColumn()`-guarded, Task 4) yang hanya menambah kolom itu kalau belum ada — bukan migrasi skema besar, dan tidak pernah mengubah/menghapus kolom yang sudah ada.
- **Soft delete wajib di seluruh sistem (Keputusan Final).** Model dasar (`Merchant`, Task 4) memakai trait `SoftDeletes` Eloquent; `CrudActionService::delete()` (Task 6) tidak perlu kode tambahan apa pun karena perilakunya transparan lewat trait itu. Konsekuensi yang diterima sadar: baris yang "dihapus" tetap ada secara fisik di database (hanya `deleted_at` terisi) dan ikut serta dalam `withTrashed()` kalau suatu saat dibutuhkan, tapi tidak pernah muncul lagi di query normal manapun (listing, export, `findOrFail()` untuk update lanjutan) — audit trail tetap mencatat aksi `delete` seperti biasa (Task 10), jadi riwayatnya tetap lengkap di dua tempat (baris itu sendiri dan `audit_logs`), bukan cuma satu.
- **Migration package HARUS didaftarkan lewat `MasterServiceProvider::boot()` (`loadMigrationsFrom()`), bukan dibiarkan sebagai file di disk saja (Retrofit Task 9).** Sampai Task 9, tidak ada mekanisme apa pun di plan ini yang membuat migration package (`tenant_feature_flags`, `audit_logs`, `menu_permissions`, dan tambahan `deleted_at` di `merchants`) benar-benar dieksekusi — baik oleh Testbench saat test maupun oleh aplikasi bank nyata. Satu panggilan `loadMigrationsFrom()` di Task 9 (task pertama yang punya migration) otomatis mencakup seluruh isi folder `database/migrations/` untuk SEMUA migration yang ditambahkan sesudahnya, termasuk yang dibuat lebih awal di dokumen (Task 4) tapi baru aktif dimuat mulai sini.
- Tidak memakai aplikasi/tools berbayar di mana pun dalam plan ini (Batasan) — `livewire/livewire` gratis/open-source, sesuai batasan ini.
- Tidak ada `<form method="POST">` tradisional yang reload halaman penuh di mana pun — setiap interaksi modul (list, filter, CRUD, aksi custom, paginasi) lewat komponen Livewire (AJAX otomatis lewat `wire:click`/`wire:submit.prevent`), bukan API JSON terpisah yang ditulis manual. CSRF tetap berjalan seperti biasa lewat sesi Laravel yang dipakai Livewire (Front-end: Livewire, Paginasi Cursor, dan Pengerasan Keamanan Input). Karena endpoint internal Livewire untuk interaksi setelah page load pertama tidak dibungkus middleware route yang sama, tiap komponen Livewire modul wajib memeriksa ulang feature gate dan permission sendiri di `mount()` (Task 12 Step 6) — middleware route saja tidak cukup.
- Paginasi list memakai cursor/keyset (`CursorPaginator`, `WHERE id > :cursor ORDER BY id LIMIT :n`), bukan offset, untuk semua tampilan yang diakses user secara langsung — offset melambat seiring halaman makin dalam. Chunking (`chunkById`) tetap dipakai, tapi khusus proses batch di belakang layar (export) dan tidak pernah untuk list yang diakses user langsung (Front-end: Livewire, Paginasi Cursor, dan Pengerasan Keamanan Input). Di level komponen Livewire (`ModuleTable`, Task 4), tiap pindah halaman GANTI (`$rows` ditimpa), BUKAN menumpuk/menambah — tabel sumbernya bisa bertambah 800rb–1 juta baris per hari, dan Livewire mengirim-ulang SELURUH state komponen publik di setiap request; `$rows` yang terus menumpuk tanpa batas akan membengkakkan payload itu seiring user menjelajah makin dalam, terlepas dari cepatnya query cursor itu sendiri. Navigasi "halaman berikutnya/sebelumnya" dipilih di atas pola "muat lebih banyak" supaya state Livewire tetap konstan (~25 baris) berapa pun dalamnya user menjelajah.
- `ExportService::streamCsv()`/`ImportService::importFromStream()` (Task 13) bekerja lewat stream PHP, bukan string CSV utuh di memori — alasan sama dengan constraint di atas: di tabel 800rb–1 juta baris/hari, satu string berisi jutaan baris akan membebani memori proses app server, terlepas dari `chunkById` yang sudah membatasi sisi baca DB-nya.
- Pengecekan feature gate + permission di `ModuleTable::mount()` (Task 12 Step 6) terjadi SEKALI saat komponen pertama kali dimuat, TIDAK diulang lagi di tiap `nextPage()`/`previousPage()` — kedua tabel yang dicek (`tenant_feature_flags`, `menu_permissions`) kecil dan statis dibanding tabel data modul, tapi mengulang query ke keduanya di SETIAP pindah halaman tetap menambah round-trip DB yang tidak perlu kalau tidak ada yang berubah sejak halaman dimuat. Konsekuensi yang diterima: pencabutan fitur/izin akses baru berlaku setelah user me-reload komponen (reload halaman penuh), bukan instan di tengah sesi yang sudah terbuka — trade-off ini sengaja dipilih demi meminimalkan traffic DB per interaksi, bukan celah yang terlewat.
- Tombol aksi standar (create/update/delete/export/import) adalah SATU implementasi global di MASTER (`CrudActionService`, `ExportService`, `ImportService`); modul tidak menulis ulang tombol atau handler-nya sendiri, cukup menyatakan aksi mana yang aktif lewat `actions()`. Aksi di luar CRUD standar (aksi custom) boleh punya logika khas modul, tapi jalur tombol/permission-check/audit-nya tetap satu mekanisme global yang sama (`CustomActionService`), bukan jalur pintas terpisah.
- Filter (rentang tanggal, dropdown dari tabel seperti kota/merchant, teks bebas, dst.) dan field form adalah katalog tipe yang dibangun sekali di MASTER (`FieldTypeRegistry`, `FilterTypeRegistry`); modul hanya mendeklarasikan filter/field mana yang dipakai dan dari sumber data mana (`filters()`, `formFields()`), bukan membangun UI atau logika query filter dari nol tiap modul.
- `CrudActionService` hanya boleh menulis field yang eksplisit dideklarasikan di `formFields()` modul itu (whitelist) — field lain di input, apa pun isinya, tidak pernah ditulis (mencegah mass-assignment) — dan memvalidasi input terhadap `rules` yang dideklarasikan tiap field di `formFields()` sebelum menulis, menolak yang gagal validasi dengan error jelas, bukan menulis data yang tidak valid.
- Override bank hanya berisi: override kolom (tambah/hapus/urutan/label), override query, dan konfigurasi fitur aktif/tema — tidak pernah menyalin halaman MASTER (Arsitektur MASTER). Override granular untuk filter/field/aksi belum dibangun di plan ini — kalau satu bank butuh filter/field/aksi yang benar-benar berbeda, jalurnya tetap override penuh per modul, bukan jalur override baru.
- Override (kolom/query biasa maupun override penuh) tidak perlu didaftarkan di tempat terpisah — cukup dengan meletakkan file override-nya di bawah `overrides/` milik bank itu, MASTER mendeteksinya otomatis; bank bebas override modul apa pun sesuai kebutuhannya sendiri. Satu-satunya syarat yang tetap berlaku untuk override penuh bukan izin/registrasi, melainkan syarat teknis supaya kodenya bisa jalan: kelasnya wajib tetap mengikuti kontrak modul yang sama supaya komponen global (aksi, audit trail, permission menu, export) tetap bisa memakainya (Override Penuh untuk Kasus Ekstrem). Risiko dari kode override bank (closure query/override penuh berjalan sebagai kode PHP tepercaya di proses MASTER) adalah risiko yang diterima, dimitigasi lewat kebijakan "hanya developer internal yang menulis kode override" (Struktur Repo & Hak Akses) — bukan sesuatu yang dijamin oleh kode di plan ini.
- Dua syarat harus terpenuhi bersama sebelum menu/fitur terlihat dan bisa dipakai: (1) kode fitur sudah ada di versi MASTER yang terpasang, (2) fitur+menu+permission terdaftar aktif di database tenant bank itu. Kalau belum terpenuhi: menu tidak terlihat DAN akses URL langsung ditolak, tidak dibiarkan terbuka (Fitur yang Belum Aktif untuk Satu Bank).
- Permission menu diperiksa per bank DAN per role sebelum modul dimuat, bukan hanya disembunyikan di UI (Syarat Wajib Sejak Hari Pertama).
- Audit trail mencatat pelaku, waktu, dan data sebelum/sesudah untuk setiap create/update/delete pada data penting — termasuk lewat aksi CRUD standar, export, dan aksi custom, bukan hanya penulisan langsung ke model (Syarat Wajib Sejak Hari Pertama).
- Tabel `audit_logs` tidak pernah dijadikan modul yang bisa diedit/dihapus lewat `CrudActionService` (tidak ada `ModuleContract` yang `baseQuery()`-nya menunjuk ke `audit_logs`) — baik di plan ini maupun plan berikutnya. Jejak audit yang bisa diubah/dihapus lewat UI yang sama yang ia awasi membuat seluruh jejaknya tidak bisa dipercaya; `AuditService` hanya pernah INSERT, tidak pernah UPDATE/DELETE.
- Data sensitif terenkripsi di database dan disamarkan di log/export — termasuk di dalam snapshot audit trail dan di file hasil export (Syarat Wajib Sejak Hari Pertama).
- Karena satu VM melayani satu bank, konfigurasi bank (`bank.config.php`) dibaca sekali saat boot, bukan di-resolve ulang per request (Arsitektur MASTER) — plan ini tidak membangun tenant-switch-per-request.
- Di luar scope plan ini (ditangani plan lain): Portal/provisioning, build & patch package, enkripsi on-prem (phpBolt), observability/Sentry, backup terjadwal, penulisan status aktivasi fitur dari Portal (`FeatureEnablementService`) — plan ini hanya membangun sisi baca (Registry membaca tabel feature flag tenant yang sudah terisi) — dan rate limiting login maupun flag cookie sesi (HttpOnly/Secure/SameSite), yang jadi bagian alur login di Portal-Provisioning.
- Sengaja di luar scope plan ini: komponen Livewire untuk form create/edit, filter bar, dan tombol export/import/aksi custom. `CrudActionService`, `ExportService`/`ImportService`, dan `CustomActionService` (Task 6/13/14) sudah lengkap dan teruji langsung lewat PHPUnit, tapi belum disambungkan ke komponen Livewire — hanya `ModuleTable` (list + muat lebih banyak, Task 4) yang jadi bukti UI di plan ini. Keputusan sadar: menyambungkan form/filter/aksi ke Livewire sekarang berisiko menebak pola generik dari satu modul contoh saja; itu dibangun sekali di plan berikutnya, setelah ada modul bisnis kedua untuk mengecek silang apakah polanya benar-benar generik.
- **Ringkasan pass audit keamanan (user: XSS, UI Injection, SQL Injection, DDoS, payload encryption, sessions/local storage, auto-kick sesi ganda, masking PDP, arsitektur, data besar tanpa Redis):**
  - XSS: view `ModuleTable` (Task 4) sekarang wajib `{{ }}` untuk semua nilai sel, `{!! !!}` dilarang — satu-satunya garis pertahanan karena data ditulis tanpa sanitasi (sengaja, sanitasi terjadi di titik output).
  - SQL Injection: `CursorPaginator` (Task 3) dan `CrudActionService` (Task 6) terkonfirmasi aman (parameter binding Eloquent, tidak ada SQL mentah). `QueryOverrideResolver` (Task 7) sendiri juga aman; risiko hanya ada kalau closure override BUATAN BANK memakai `whereRaw()` tanpa binding — dicatat sebagai syarat penulisan override, bukan celah kode package (lihat Task 7).
  - PDP/masking: `SensitiveDataService::mask()` sekarang tersambung ke TIGA tempat (audit snapshot, export Task 13, DAN tampilan list `ModuleTable` — celah baru ditemukan & ditutup, Task 11), bukan cuma dua seperti sebelumnya.
  - Auto-kick sesi ganda: ditangani Task 16 baru (`SessionGuardService`+`EnforceSingleSession`), murni sisi enforcement; sisi origination (set token saat login) menumpang di event `Login` bawaan Laravel yang sudah didengarkan Task 10, tidak perlu menyentuh alur login Portal-Provisioning sama sekali.
  - DDoS/rate limiting: TETAP di luar scope plan ini, sama seperti rate limiting login — `master` tidak mendaftarkan route produksi apa pun (`/modules/{key}` di plan ini murni route TEST, lihat retrofit Task 9), jadi throttle per-route adalah keputusan app-shell/Portal-Provisioning yang memilih route production, bukan sesuatu yang bisa dipasang di package ini sekarang. Satu-satunya hal yang sudah dibangun di sisi `master` yang relevan: `ExportService`/`ImportService` (Task 13) sudah membatasi diri lewat `chunkById()`+stream (tidak bisa dipakai untuk membebani memori sekali panggil), bukan proteksi rate-limit, tapi membatasi dampak-per-panggilan.
  - Payload encryption/sessions/local storage: `SensitiveDataService`/`SensitiveCast` (Task 11) sudah menangani enkripsi at-rest (reuse `APP_KEY`, bukan dependency baru); payload Livewire sendiri sudah dilindungi checksum bawaan framework; transport HTTPS dan flag cookie sesi (HttpOnly/Secure/SameSite) tetap di Portal-Provisioning (sudah dinyatakan sejak awal); `master` di Plan 1 tidak memakai `localStorage` sama sekali (semua state lewat Livewire server-side), jadi tidak ada risiko local-storage yang perlu ditutup di plan ini.
  - Data besar tanpa Redis/cache: paginasi cursor (Task 3)+chunking khusus export (Task 13) sudah menangani 800rb–1 juta baris/hari tanpa Redis — sesuai arahan "paging dulu aja", TIDAK ditambahkan cache layer apa pun di plan ini (lihat Review Focus untuk detail trade-off-nya).

## Review Focus

- Akses URL langsung ke modul yang fitur-nya belum aktif untuk bank itu harus ditolak (403/404), bukan sekadar hilang dari menu — "mengakses URL-nya langsung pun ditolak, bukan dibiarkan terbuka" (Task 9).
- Kelas override penuh yang ditemukan lewat file `overrides/modules/{key}.php` tapi tidak mengimplementasikan kontrak modul (`ModuleContract`) harus ditolak saat di-resolve dengan error jelas, bukan dibiarkan jalan tanpa dibungkus komponen global (Task 8).
- Kolom sensitif harus tetap tersamar di manapun ia sampai ke log atau export, termasuk di dalam snapshot before/after yang disimpan audit trail dan di baris file CSV hasil export — bukan hanya saat dibaca langsung dari model (Task 11 & Task 13).
- Override kolom milik bank (tambah/hapus/ubah urutan) tidak boleh diam-diam memengaruhi apa yang dicatat audit trail; audit trail mencatat atribut asli model, bukan hasil resolusi tampilan kolom, supaya menghapus sebuah kolom dari tampilan tidak pernah membuat datanya hilang dari jejak audit (Task 7 & Task 10).
- Permission diperiksa per bank DAN per role: role dengan nama sama di dua bank yang berbeda tidak boleh saling mewarisi izin akses hanya karena namanya cocok (Task 12).
- Aksi custom harus lewat jalur permission-check dan audit yang SAMA dengan aksi standar, bukan jalur pintas tanpa pengecekan — supaya menambah satu aksi baru di satu modul tidak diam-diam melewati kontrol akses yang berlaku untuk aksi lain (Task 14).
- Tidak boleh ada elemen `<form>` HTML di tampilan modul mana pun — list, navigasi halaman, filter, CRUD, dan aksi custom semuanya lewat interaksi Livewire (`wire:click`/`wire:submit.prevent`) tanpa reload halaman, bukan form POST tradisional (Task 4).
- `CrudActionService` harus menolak field yang tidak dideklarasikan di `formFields()` modul itu (mass-assignment) dan menolak input yang gagal validasi `rules` — bukan menulis field asing atau data tak valid begitu saja ke database (Task 6).
- Setelah halaman modul pertama kali dimuat, interaksi Livewire berikutnya (`nextPage`/`previousPage`, dan nanti form/filter/aksi) tidak boleh lolos hanya karena request pertama lolos middleware route — komponen Livewire wajib memeriksa ulang feature gate dan permission sendiri di `mount()`, karena endpoint internal Livewire tidak dibungkus middleware yang sama (Task 12).
- Listener event `Failed` (gagal login) tidak boleh menyimpan password percobaan dalam bentuk apa pun ke `audit_logs` — `$event->credentials` bawaan Laravel berisi password mentah, jadi implementasi wajib mengambil HANYA key identifier (mis. `email`), tidak pernah men-serialize/menyimpan seluruh array `$event->credentials` apa adanya (Task 10).
- Kegagalan menulis `audit_logs` (disk penuh, deadlock, dll.) tidak boleh membuat perubahan data bisnisnya tetap tersimpan — `CrudActionService` wajib membungkus penulisan model dalam `DB::transaction()` begitu `Auditable` terpasang, supaya "audit trail wajib" benar-benar atomic dengan data yang diauditnya, bukan best-effort yang bisa diam-diam lolos (Task 6 & Task 10).
- `delete()` harus benar-benar soft-delete (baris tetap ada di tabel, `deleted_at` terisi), bukan hilang dari `DELETE FROM` — dan baris yang sudah soft-deleted harus tidak lagi muncul di query normal (listing, export) tanpa perlu kode exclusion manual di modul manapun, murni lewat global scope bawaan `SoftDeletes` (Task 4 & Task 6).
- Migration package (`tenant_feature_flags`, `audit_logs`, `menu_permissions`, `deleted_at` di `merchants`) harus benar-benar ter-load dan jalan — baik saat test (lewat Testbench) maupun di aplikasi bank nyata (`php artisan migrate`) — bukan sekadar file yang ada di folder `database/migrations/` tapi tidak pernah didaftarkan ke service provider manapun (Task 9).
- Nilai kolom apa pun yang berasal dari input user (mis. hasil `CrudActionService::create()`/`update()`) harus tampil ter-escape di `ModuleTable`, bukan dirender mentah — payload `<script>` yang tersimpan di baris data tidak boleh pernah muncul sebagai tag HTML hidup di HTML yang dikirim ke browser (Task 4).
- Kolom yang dideklarasikan sensitif lewat `sensitiveKeys()` model harus tersamar di SEMUA tempat ia bisa dilihat user — termasuk tampilan list langsung (bukan hanya audit log dan file export) — supaya role dengan izin lihat-list saja tidak pernah melihat data mentah yang semestinya tersamar (Task 11).
- Akun yang login di sesi/perangkat kedua harus membuat sesi pertamanya langsung tertolak (logout paksa) di request berikutnya, bukan dibiarkan tetap aktif berdampingan — dan request dari tamu (belum login) tidak boleh ikut terdampak oleh pengecekan ini (Task 16).

---

### Task 1: Package Skeleton, Service Provider & `bank.config.php` Loader

**Files:**
- Create: `composer.json`
- Create: `phpunit.xml` (celah ditemukan di pass audit ini: tanpa file ini, SETIAP instruksi "Run: `vendor/bin/phpunit ...`" di seluruh 16 task akan gagal "Class not found" karena tidak ada yang memberitahu PHPUnit untuk memuat `vendor/autoload.php` — lihat Interfaces)
- Create: `.gitignore` (minor, kebersihan repo: `vendor/`, `.phpunit.cache/`, `.phpunit.result.cache`)
- Create: `CHANGELOG.md`
- Create: `src/Core/MasterServiceProvider.php`
- Create: `src/Core/BankConfig.php`
- Create: `tests/TestCase.php`
- Create: `tests/Fixtures/bank.config.sample.php`
- Test: `tests/Core/BankConfigTest.php`

**Interfaces:**
- Produces: `CoreBank\Master\Core\BankConfig::load(string $path): self`, `code(): string`, `name(): string`, `timezone(): string`, `dbConnection(): array`, `theme(): array`, `overridesPath(): string` (default: direktori `overrides/` bersebelahan dengan file `bank.config.php` yang dimuat, bisa ditimpa lewat key `overrides_path` di config kalau bank perlu lokasi lain).
- Produces: `CoreBank\Master\Core\MasterServiceProvider` (kosong untuk saat ini — `register()`/`boot()` diisi task-task berikutnya), terdaftar di `tests/TestCase::getPackageProviders()` bersama `\Livewire\LivewireServiceProvider` (dipakai mulai Task 4).
- **Celah ditemukan di pass audit "dari segi development" — dua hal yang membuat package ini tidak akan pernah benar-benar jalan walau semua test lolos, karena Testbench membypass keduanya di jalur test:**
  - **`phpunit.xml` tidak ada di mana pun sebelum perbaikan ini.** PHPUnit TIDAK otomatis memuat `vendor/autoload.php` hanya karena `composer.json` punya `autoload-dev` PSR-4 — ia butuh `bootstrap` eksplisit, baik lewat flag CLI (tidak pernah disebutkan sebagai bagian dari perintah run manapun di plan ini) atau file config. Tanpa ini, LITERALLY setiap instruksi "Run: `vendor/bin/phpunit tests/...`" di seluruh plan (Task 1 sampai 15) akan gagal dengan "Class ... not found" — persis gejala yang di plan ini selalu disebut sebagai hasil YANG DIHARAPKAN untuk run PERTAMA (test gagal sebelum implementasi) tapi akan tetap terjadi SETELAH implementasi juga, tanpa file ini. `phpunit.xml`: `<phpunit bootstrap="vendor/autoload.php" colors="true"><testsuites><testsuite name="Master"><directory>tests</directory></testsuite></testsuites></phpunit>`.
  - **`composer.json` tidak punya key `extra.laravel.providers`.** Tanpa ini, mekanisme package auto-discovery Laravel TIDAK akan pernah mendaftarkan `MasterServiceProvider` di aplikasi bank yang sesungguhnya — package ini akan ter-install lewat Composer tapi 100% tidak aktif (tidak ada middleware, route, migration, apa pun) kecuali bank secara manual menambahkan providernya sendiri ke `config/app.php`, sebuah langkah yang tidak pernah didokumentasikan di mana pun sebagai kebutuhan instalasi. Test di seluruh plan TIDAK PERNAH menangkap ini, karena `tests/TestCase::getPackageProviders()` mendaftarkan provider secara manual, terlepas dari apa pun isi `composer.json`. `composer.json` perlu tambahan: `"extra": {"laravel": {"providers": ["CoreBank\\\\Master\\\\Core\\\\MasterServiceProvider"]}}`.

- [ ] **Step 1: Scaffold package**

  `composer.json`: name `core-bank/master`, `require`: `php: ^8.5`, `illuminate/support: ^13`, `livewire/livewire: ^3`; `require-dev`: `orchestra/testbench: ^11` (versi Testbench Core yang dipetakan ke Laravel 13 — bukan ^9, yang untuk Laravel 11), `phpunit/phpunit: ^11` (naikkan ke versi yang diminta Composer saat `composer install` kalau ada konflik); autoload PSR-4 `CoreBank\\Master\\` → `src/`, autoload-dev `CoreBank\\Master\\Tests\\` → `tests/`; `extra.laravel.providers` berisi `CoreBank\\Master\\Core\\MasterServiceProvider` (lihat Interfaces — wajib untuk auto-discovery di aplikasi bank nyata).
  `phpunit.xml`: seperti dijelaskan di Interfaces — tanpa ini semua instruksi "Run: vendor/bin/phpunit" di plan ini tidak akan menemukan class apa pun.
  `.gitignore`: `/vendor/`, `.phpunit.cache/`, `.phpunit.result.cache` (minimal, package library — `composer.lock` sengaja TIDAK di-ignore/di-commit, konvensi umum package: aplikasi bank yang mengatur lock file-nya sendiri).
  `CHANGELOG.md`: header `## [Unreleased]`.
  `tests/TestCase.php`: extends `Orchestra\Testbench\TestCase`, `getPackageProviders($app)` mengembalikan `[MasterServiceProvider::class, \Livewire\LivewireServiceProvider::class]`.
  `src/Core/MasterServiceProvider.php`: kelas kosong extends `Illuminate\Support\ServiceProvider`.

- [ ] **Step 2: Buat fixture `bank.config.php`**

  `tests/Fixtures/bank.config.sample.php` mengembalikan array:
  ```php
  return [
      'code' => 'demo',
      'name' => 'Bank Demo',
      'timezone' => 'Asia/Jakarta',
      'db' => ['connection' => 'tenant', 'database' => 'demo_tenant'],
      'theme' => ['primary_color' => '#0a66c2'],
  ];
  ```
  Juga buat folder kosong `tests/Fixtures/overrides/` di sebelah file itu (dipakai Task 8 sebagai lokasi default `overridesPath()`).

- [ ] **Step 3: Write failing test**

```php
public function test_loads_fields_from_config_file(): void
{
    $config = BankConfig::load(__DIR__.'/../Fixtures/bank.config.sample.php');

    $this->assertSame('demo', $config->code());
    $this->assertSame('Bank Demo', $config->name());
    $this->assertSame('Asia/Jakarta', $config->timezone());
    $this->assertSame(['connection' => 'tenant', 'database' => 'demo_tenant'], $config->dbConnection());
    $this->assertSame(['primary_color' => '#0a66c2'], $config->theme());
    $this->assertSame(__DIR__.'/../Fixtures/overrides', $config->overridesPath());
}
```

- [ ] **Step 4: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Core/BankConfigTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Core\BankConfig\" not found"

- [ ] **Step 5: Implement `BankConfig` in `src/Core/BankConfig.php`**

  Konstruktor privat menyimpan array hasil `require $path` dan `$path` itu sendiri; `load()` adalah named constructor; getter membaca key sesuai nama field di fixture; `overridesPath()` membaca `$data['overrides_path'] ?? dirname($path).'/overrides'`.

- [ ] **Step 6: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Core/BankConfigTest.php`
  Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add composer.json phpunit.xml .gitignore CHANGELOG.md src/Core tests/TestCase.php tests/Fixtures tests/Core/BankConfigTest.php
git commit -m "feat: scaffold master package and bank.config.php loader"
```

---

### Task 2: Module Contracts & Registry (Resolusi Dasar)

Kontrak modul mencakup enam aspek sejak awal — kolom, query, slot, field form, filter, dan aksi — supaya tidak ada modul yang mendefinisikan sebagian lewat kontrak dan sebagian lagi lewat kode bebas ad hoc.

**Files:**
- Create: `src/Modules/Contracts/ColumnDefinitionContract.php`
- Create: `src/Modules/Contracts/ModuleQueryContract.php`
- Create: `src/Modules/Contracts/ModuleSlotContract.php`
- Create: `src/Modules/Contracts/ModuleFormContract.php`
- Create: `src/Modules/Contracts/ModuleFilterContract.php`
- Create: `src/Modules/Contracts/ModuleActionsContract.php`
- Create: `src/Modules/Contracts/ModuleContract.php`
- Create: `src/Modules/Registry.php`
- Create: `src/Modules/Exceptions/ModuleNotFoundException.php`
- Test: `tests/Modules/RegistryTest.php`
- Test fixture: `tests/Fixtures/StubModule.php`

**Interfaces:**
- Consumes: tidak ada (titik awal subsistem Modules).
- Produces:
  - `ColumnDefinitionContract::columns(): array` — tiap elemen `array{key:string,label:string,order:int,format:?string,source:?string}`.
  - `ModuleQueryContract::baseQuery(): \Illuminate\Database\Eloquent\Builder`.
  - `ModuleSlotContract::slots(): array` — `array<string, array>` (nama slot => isi slot).
  - `ModuleFormContract::formFields(): array` — tiap elemen `array{key:string,label:string,type:string,order:int,source?:mixed,rules?:array}`, `type` merujuk katalog di `FieldTypeRegistry` (Task 5), `rules` berisi aturan validasi Laravel (dipakai `CrudActionService`, Task 6).
  - `ModuleFilterContract::filters(): array` — tiap elemen `array{key:string,label:string,type:string,source?:mixed}`, `type` merujuk katalog di `FilterTypeRegistry` (Task 5).
  - `ModuleActionsContract::actions(): array` — `array{create:bool,update:bool,delete:bool,export:bool,import:bool}`.
  - `ModuleActionsContract::customActions(): array` — `array<string, array{label:string,permission:string,handler:callable}>` keyed by key aksi.
  - `ModuleContract extends ColumnDefinitionContract, ModuleQueryContract, ModuleSlotContract, ModuleFormContract, ModuleFilterContract, ModuleActionsContract { public function key(): string; }`.
  - `Registry::register(string $key, string $moduleClass): void`.
  - `Registry::has(string $key): bool`.
  - `Registry::resolveBase(string $key): ModuleContract` (melempar `ModuleNotFoundException` kalau `$key` belum terdaftar).

- [ ] **Step 1: Write failing test**

```php
public function test_registers_and_resolves_a_module(): void
{
    $registry = new Registry();
    $registry->register('stub', StubModule::class);

    $this->assertTrue($registry->has('stub'));
    $resolved = $registry->resolveBase('stub');
    $this->assertInstanceOf(ModuleContract::class, $resolved);
    $this->assertSame('stub', $resolved->key());
    $this->assertSame([], $resolved->formFields());
    $this->assertSame([], $resolved->filters());
    $this->assertSame(
        ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
        $resolved->actions()
    );
    $this->assertSame([], $resolved->customActions());
}

public function test_resolving_unregistered_key_throws(): void
{
    $registry = new Registry();

    $this->expectException(ModuleNotFoundException::class);
    $registry->resolveBase('unknown');
}
```

`tests/Fixtures/StubModule.php` implementasi minimal `ModuleContract`: `key()` → `'stub'`, `columns()` → `[]`, `baseQuery()` → `\Illuminate\Database\Eloquent\Model::query()` stub (bisa pakai anonymous Eloquent model in-memory), `slots()` → `[]`, `formFields()` → `[]`, `filters()` → `[]`, `actions()` → semua `false`, `customActions()` → `[]`.

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/RegistryTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Modules\Registry\" not found"

- [ ] **Step 3: Implement contracts, `Registry`, `ModuleNotFoundException`**

  Ketujuh interface hanya berisi signature di atas. `Registry` menyimpan `array<string,class-string<ModuleContract>>` di properti privat; `register()` mengisi, `has()` mengecek key, `resolveBase()` melempar `ModuleNotFoundException` atau `new $class()`.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/RegistryTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Modules/Contracts src/Modules/Registry.php src/Modules/Exceptions tests/Modules/RegistryTest.php tests/Fixtures/StubModule.php
git commit -m "feat: add module contracts (column, query, slot, form, filter, actions) and base registry resolution"
```

---

### Task 3: Paginasi Cursor Global (`CursorPaginator`)

Dibangun lebih dulu, sebelum ada modul nyata yang memakainya, karena mekanismenya sama untuk SEMUA modul (tidak bervariasi per modul seperti filter/field) — murni beroperasi di atas `\Illuminate\Database\Eloquent\Builder` mana pun. Memakai cursor/keyset (`WHERE id > :cursor ORDER BY id LIMIT :n`), bukan `OFFSET`, supaya list tetap cepat walau tabel bank sudah berisi jutaan baris. Ini BUKAN untuk proses batch (export dipindah ke `chunkById` di Task 13) — murni untuk list yang diakses user secara langsung.

**Files:**
- Create: `src/Pagination/CursorPaginator.php`
- Create: `src/Pagination/CursorPage.php`
- Modify: `tests/TestCase.php` (**celah ditemukan: tidak ada satu task pun sebelumnya yang mengatur koneksi database test** — Testbench TIDAK otomatis menyediakan koneksi apa pun, termasuk sqlite `:memory:`, kecuali diatur eksplisit lewat `getEnvironmentSetUp()`. Task 1/2 lolos tanpa ini karena tidak pernah menyentuh DB sama sekali; Task 3 adalah task PERTAMA yang menjalankan query Eloquent sungguhan — lihat Interfaces)
- Test: `tests/Pagination/CursorPaginatorTest.php`

**Interfaces:**
- Consumes: `\Illuminate\Database\Eloquent\Builder` apa pun (hasil `baseQuery()` dari modul mana pun, Task 2/4/7/8).
- `tests/TestCase.php` dapat `getEnvironmentSetUp($app): void` — `$app['config']->set('database.default', 'testbench')`, `$app['config']->set('database.connections.testbench', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''])`. Ini jadi fondasi SATU-SATUNYA koneksi DB yang dipakai di seluruh sisa plan (Task 4 dst.) — tidak diulang lagi di task manapun setelah ini.
- Produces:
  - `CursorPage` (value object, readonly): `items(): array`, `nextCursor(): ?int`, `hasMore(): bool`.
  - `CursorPaginator::paginate(\Illuminate\Database\Eloquent\Builder $query, ?int $cursor, int $perPage = 25): CursorPage` — menambahkan `where('id', '>', $cursor)` hanya kalau `$cursor !== null`, lalu `orderBy('id')->limit($perPage + 1)->get()`. Kalau hasilnya lebih dari `$perPage` baris, potong ke `$perPage` dan `hasMore=true` dengan `nextCursor` = `id` baris terakhir yang disimpan; kalau tidak, `hasMore=false` dan `nextCursor=null`.

- [ ] **Step 1: Write failing tests**

```php
public function test_first_page_returns_items_ordered_by_id_with_cursor_for_next_page(): void
{
    // seed 3 baris id 1,2,3 di tabel in-memory
    $page = (new CursorPaginator())->paginate(Model::query(), null, 2);

    $this->assertCount(2, $page->items());
    $this->assertTrue($page->hasMore());
    $this->assertSame(2, $page->nextCursor());
}

public function test_next_page_starts_after_cursor_without_offset(): void
{
    // halaman kedua memakai cursor=2 dari halaman pertama
    $page = (new CursorPaginator())->paginate(Model::query(), 2, 2);

    $this->assertSame([3], array_column($page->items(), 'id'));
}

public function test_last_page_has_no_more_and_null_cursor(): void
{
    $page = (new CursorPaginator())->paginate(Model::query(), 2, 2);

    $this->assertFalse($page->hasMore());
    $this->assertNull($page->nextCursor());
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Pagination/CursorPaginatorTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Pagination\CursorPaginator\" not found"

- [ ] **Step 3: Implement `CursorPage`, `CursorPaginator`, DAN retrofit `tests/TestCase.php` dengan `getEnvironmentSetUp()` (celah koneksi DB)**

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Pagination/CursorPaginatorTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Pagination tests/Pagination tests/TestCase.php
git commit -m "feat: add shared cursor-based paginator for module list views, no OFFSET; configure sqlite test db connection"
```

---

### Task 4: Base Merchant Module & Livewire List Component (Tanpa Form Submit)

**Files:**
- Create: `src/Modules/Base/MerchantModule.php`
- Create: `src/Modules/Base/Models/Merchant.php` (sebelumnya hanya disebut di prosa Step 3, sekarang didaftarkan eksplisit — celah dokumentasi kecil yang ditemukan sekaligus diperbaiki saat menambahkan soft delete di bawah)
- Create: `database/migrations/2026_01_01_000003_add_deleted_at_to_merchants_table.php` (lihat catatan soft delete di Interfaces)
- Create: `src/Http/Livewire/ModuleTable.php`
- Create: `resources/views/livewire/module-table.blade.php`
- Modify: `src/Core/MasterServiceProvider.php` (**retrofit — celah ditemukan di pass audit "dari segi development":** daftarkan namespace view package lewat `loadViewsFrom()` di `boot()`; lihat Interfaces)
- Modify: `src/Core/MasterServiceProvider.php` (**celah terpisah ditemukan sekaligus diperbaiki di task ini: `Registry` tidak pernah di-bind sebagai singleton di manapun di seluruh plan, dan 'merchant' tidak pernah didaftarkan ke instance apa pun.** Setiap `app(Registry::class)` di container, tanpa binding eksplisit, mengembalikan instance BARU dengan `$modules` kosong setiap kali dipanggil — `ModuleTable::mount()` [task ini] akan selalu `ModuleNotFoundException` untuk `moduleKey='merchant'`. Lihat Interfaces.)
- Modify: `tests/TestCase.php` (**retrofit:** override `defineDatabaseMigrations()` — bikin skema tabel `merchants` khusus kebutuhan test; lihat catatan di bawah)
- Modify: `tests/TestCase.php` (**celah terpisah ditemukan sekaligus diperbaiki di task ini: `getEnvironmentSetUp()` belum pernah mengatur `app.key`.** Livewire menandatangani/meng-enkripsi checksum setiap komponen di SETIAP request `Livewire::test(...)` — lewat `Illuminate\Encryption\Encrypter` yang di-resolve dari container — walau package `master` sendiri tidak pernah mengenkripsi apa pun secara langsung. Tanpa `app.key` valid, SEMUA test Livewire di task ini DAN semua task Livewire selanjutnya akan gagal `MissingAppKeyException`, bukan assertion apa pun yang sebenarnya diuji. Tambahkan `$app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));` di `getEnvironmentSetUp()` — sekali di sini, berlaku untuk seluruh sisa plan, tidak perlu diulang di task Livewire manapun setelah ini.)
- Test: `tests/Modules/Base/MerchantModuleTest.php`
- Test: `tests/Http/Livewire/ModuleTableTest.php`

**Interfaces:**
- Consumes: `ModuleContract` (Task 2), `Registry::resolveBase()` (Task 2), `CursorPaginator` (Task 3).
- Produces:
  - `CoreBank\Master\Modules\Base\MerchantModule implements ModuleContract` — modul pembuktian konsep pertama yang dipakai task-task berikutnya (katalog field/filter, aksi, override, full-override, feature gate, contract harness). Di task ini `formFields()`/`filters()`/`customActions()` masih `[]` (diisi Task 5/14); `actions()` sudah mengembalikan baseline standar untuk modul normal: `['create' => true, 'update' => true, 'delete' => true, 'export' => true, 'import' => true]`.
  - `CoreBank\Master\Modules\Base\Models\Merchant extends \Illuminate\Database\Eloquent\Model` — `#[Table('merchants')]`, `#[Guarded([])]`, DAN **`use \Illuminate\Database\Eloquent\SoftDeletes;`** (keputusan mandatory, lihat Review Focus: delete di sistem ini WAJIB soft-delete, bukan hard-delete, walau skema lama yang dipakai ulang belum tentu sudah punya kolom `deleted_at`). Karena trait ini dipasang di sini, di model dasar, SEMUA jalur yang lewat `baseQuery()` (listing, export Task 13, `CrudActionService::delete()` Task 6) otomatis mewarisi perilaku soft-delete Eloquent TANPA perlu kode tambahan di task manapun — query model secara default sudah menyisihkan baris yang `deleted_at`-nya terisi (global scope bawaan `SoftDeletes`), dan `$model->delete()` otomatis jadi `UPDATE ... SET deleted_at = now()` bukan `DELETE FROM ...`.
  - Migration `database/migrations/..._add_deleted_at_to_merchants_table.php` — SENGAJA bukan migration `Schema::create('merchants', ...)` (tabel `merchants` bukan milik package `master`, direuse apa adanya dari skema bank yang sudah ada, lihat Global Constraints) melainkan `Schema::table('merchants', function (Blueprint $table) { if (!Schema::hasColumn('merchants', 'deleted_at')) { $table->softDeletes(); } });` — defensif dengan `Schema::hasColumn()` karena tidak diketahui secara pasti apakah skema lama sudah punya kolom ini (lihat ledger SDD). Migration ini baru benar-benar jalan di produksi mulai `loadMigrationsFrom()` terpasang (Task 9 — lihat retrofit di sana); di task ini filenya cukup dibuat dan di-commit, belum perlu "aktif".
  - **Retrofit test-infra yang ditemukan sekaligus diperbaiki saat menambahkan soft delete:** sampai sebelum task ini, TIDAK ADA mekanisme apa pun di plan yang membuat tabel `merchants` untuk kebutuhan test (tabel ini tidak dibuat package-nya sendiri, jadi tidak bisa lewat `database/migrations/` biasa). `tests/TestCase.php` sekarang meng-override `defineDatabaseMigrations(): void` (hook resmi Orchestra Testbench untuk skema test yang BUKAN bagian dari migration package) dan langsung memanggil `Schema::create('merchants', ...)` di dalamnya dengan kolom: `id`, `mid` (string, unique), `name` (string), `status` (string, default `'active'`), `nik` (string, nullable — dipakai Task 11 untuk test masking data sensitif), `timestamps()`, DAN `softDeletes()` — skema lengkap didefinisikan SEKALI di sini (bukan diubah incremental per task) supaya task-task selanjutnya yang memakai tabel yang sama (Task 10, 11, 13, 14) tidak perlu lagi menyentuh definisi skema test ini.
  - `CoreBank\Master\Http\Livewire\ModuleTable extends \Livewire\Component` — komponen generik yang dipakai modul APA PUN (bukan hanya Merchant): `public string $moduleKey`, `public string $bankCode`, `public string $role`, `public ?int $cursor = null` (cursor yang dipakai untuk mengambil halaman yang SEDANG ditampilkan), `public array $rows = []` (SELALU berisi tepat satu halaman — diganti, bukan ditambah, supaya state Livewire tidak membengkak walau user menjelajah jauh di tabel yang tumbuh 800rb–1 juta baris/hari, lihat Global Constraints; **WAJIB array asosiatif murni per baris, lewat `$row->toArray()`, BUKAN objek Eloquent Model mentah** — celah ditemukan saat implementasi: Livewire hanya meng-hydrate/dehydrate PROPERTI PUBLIC di antara setiap request `Livewire::test(...)->call(...)`, jadi properti apa pun yang menyimpan state lewat mekanisme LAIN selain public property milik komponen tidak akan bertahan antar panggilan — menyimpan objek Model mentah berisiko tidak konsisten antara render pertama (`mount()`, objek asli) dan render setelah `call()` (hasil hydrasi ulang); array asosiatif murni aman di kedua kondisi), `public bool $hasMore = false`, `public array $priorCursors = []` (stack NILAI cursor halaman-halaman sebelumnya saja — bukan baris data — dipakai tombol "Sebelumnya"; tetap kecil berapa pun dalamnya user menjelajah karena hanya menyimpan integer, bukan hasil query). `mount(string $moduleKey, string $bankCode, string $role)` menyimpan `$bankCode`/`$role` (dipakai Task 12 untuk pengecekan permission — di task ini belum diperiksa, lihat catatan di Task 12) lalu memuat halaman pertama (`cursor=null`) lewat `Registry::resolveBase($moduleKey)` + `CursorPaginator::paginate()` (25 baris), mengisi `$rows`/`$hasMore` dan mengosongkan `$priorCursors`. `nextPage(): void` — no-op kalau `!$this->hasMore` (atau `$rows` kosong); selain itu push `$this->cursor` saat ini ke `$priorCursors`, AMBIL cursor halaman berikutnya dari `end($this->rows)['id']` (id baris TERAKHIR yang sedang tampil — valid karena `CursorPaginator` selalu `orderBy('id')` dan halaman berikutnya selalu mulai tepat setelah id itu) — **BUKAN dari properti tersembunyi/privat mana pun** (celah yang sempat ditulis & ditemukan rusak saat testing: properti PRIVATE kehilangan nilainya persis di titik ini, karena hanya dibuat sekali saat `mount()` lalu lenyap begitu Livewire meng-hydrate ulang komponen untuk request `nextPage()` — gejalanya `nextPage()` diam-diam memuat ULANG halaman pertama, bukan error yang kentara), set `$this->cursor` ke nilai itu, `paginate()` ulang, GANTI `$rows`/`$hasMore` (bukan `array_merge`). `previousPage(): void` — no-op kalau `$priorCursors` kosong (sudah di halaman pertama); selain itu `$this->cursor = array_pop($this->priorCursors)`, `paginate()` ulang, GANTI `$rows`/`$hasMore`. **`render(): \Illuminate\View\View` — WAJIB `return view('master::livewire.module-table');` (dengan prefix namespace `master::`, BUKAN `view('livewire.module-table')` tanpa prefix — lihat celah di bawah), me-render `$rows` dan dua tombol navigasi — `wire:click="previousPage"` (disembunyikan/disabled kalau `empty($priorCursors)`) dan `wire:click="nextPage"` (disembunyikan/disabled kalau `!$hasMore`) — TIDAK ADA elemen `<form>` di mana pun pada view ini.**
  - **Celah keamanan ditemukan di pass audit keamanan (XSS) — view sebelumnya tidak pernah diwajibkan secara eksplisit untuk escape output:** `resources/views/livewire/module-table.blade.php` WAJIB merender SETIAP nilai sel data (`$rows[*][*]`) lewat `{{ }}` Blade (auto-escape HTML entities), TIDAK PERNAH `{!! !!}` untuk data baris apa pun — data `merchants` berasal dari input user (lewat `CrudActionService::create()`/`update()`, Task 6) yang TIDAK disaring dari HTML/script saat ditulis (dengan sengaja — sanitasi yang benar terjadi di titik OUTPUT, bukan di titik tulis, supaya data asli tidak rusak/terpotong), jadi satu-satunya garis pertahanan terhadap stored XSS adalah auto-escape Blade di titik render ini. Kolom `format`/`source` di `columns()` (Task 2) saat ini belum pernah benar-benar dikonsumsi oleh perender apa pun di Plan 1 (field "decides nothing" — dicatat sebagai temuan minor, bukan blocker, karena form/formatter UI penuh memang di luar scope Plan 1) — begitu nanti ADA formatter per kolom (plan UI berikutnya), formatter itu juga wajib mengembalikan string yang tetap lewat `{{ }}`, BUKAN HTML mentah yang di-trust begitu saja.
  - **Celah ditemukan di pass audit "dari segi development" — tanpa perbaikan ini, test Livewire di task ini sendiri akan gagal "View not found", dan di produksi package ini tidak akan pernah bisa merender apa pun:** Laravel TIDAK secara otomatis mengenali `resources/views/` milik sebuah PACKAGE — itu cuma jalan untuk `resources/views` milik aplikasi utama (host app). Supaya `view('master::livewire.module-table')` bisa ditemukan (dan supaya referensi serupa di Task 5, `master::fields.{type}`, juga benar-benar valid, bukan cuma string kosong), `MasterServiceProvider::boot()` WAJIB memanggil `$this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');` — ini task PERTAMA yang membuat view package, jadi retrofit ini masuk di sini, bukan ditunda. Kalau baris ini terlewat dan `render()` memakai `view('livewire.module-table')` TANPA prefix `master::`, Laravel justru akan mencari view itu di `resources/views/livewire/` milik APLIKASI BANK (host app) — kemungkinan besar tidak ada di sana — dan gagal dengan error yang membingungkan implementer (seolah-olah view-nya memang belum dibuat, padahal filenya ada, cuma tidak terdaftar ke namespace yang benar).

- [ ] **Step 1: Write failing tests**

```php
// MerchantModuleTest
public function test_declares_key_columns_and_slots(): void
{
    $module = new MerchantModule();

    $this->assertSame('merchant', $module->key());
    $this->assertSame(
        ['mid', 'name', 'status', 'created_at'],
        array_column($module->columns(), 'key')
    );
    $this->assertSame(
        ['header_actions', 'extra_columns', 'extra_filters'],
        array_keys($module->slots())
    );
}

public function test_base_query_targets_merchants_table(): void
{
    $module = new MerchantModule();

    $this->assertSame('merchants', $module->baseQuery()->getModel()->getTable());
}

public function test_base_query_excludes_soft_deleted_rows(): void
{
    $module = new MerchantModule();
    // seed dua baris langsung lewat query builder (bukan ->delete(), supaya test ini murni soal exclusion saat baca, terpisah dari test perilaku delete() itu sendiri di Task 6)
    \Illuminate\Support\Facades\DB::table('merchants')->insert([
        ['mid' => 'M1', 'name' => 'Toko Hidup', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
        ['mid' => 'M2', 'name' => 'Toko Terhapus', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
    ]);

    $mids = $module->baseQuery()->pluck('mid')->all();

    $this->assertSame(['M1'], $mids);
}

public function test_declares_standard_actions_enabled_by_default(): void
{
    $module = new MerchantModule();

    $this->assertSame(
        ['create' => true, 'update' => true, 'delete' => true, 'export' => true, 'import' => true],
        $module->actions()
    );
}

// ModuleTableTest (Livewire\Livewire::test)
public function test_mounts_with_first_page_of_rows(): void
{
    // seed 30 merchants
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
        ->assertSet('rows', fn ($rows) => count($rows) === 25)
        ->assertSet('hasMore', true);
}

public function test_next_page_replaces_rows_with_next_batch_instead_of_appending(): void
{
    // seed 30 merchants (25 di halaman pertama, sisa 5 di halaman kedua)
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
        ->call('nextPage')
        ->assertSet('rows', fn ($rows) => count($rows) === 5) // GANTI, bukan 25+5=30
        ->assertSet('hasMore', false);
}

public function test_previous_page_returns_to_prior_batch(): void
{
    // seed 30 merchants
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
        ->call('nextPage')
        ->call('previousPage')
        ->assertSet('rows', fn ($rows) => count($rows) === 25);
}

public function test_rendered_view_contains_no_html_form_element(): void
{
    $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

    $this->assertStringNotContainsString('<form', $html);
}

public function test_rendered_view_escapes_stored_xss_payload_in_row_data(): void
{
    // seed satu merchant dengan nilai kolom yang berisi payload XSS mentah (mensimulasikan input user yang tidak disaring saat ditulis, lihat Interfaces)
    \Illuminate\Support\Facades\DB::table('merchants')->insert([
        'mid' => 'M1', 'name' => '<script>alert(1)</script>', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

    $this->assertStringNotContainsString('<script>alert(1)</script>', $html); // tag mentah TIDAK boleh muncul
    $this->assertStringContainsString('&lt;script&gt;', $html); // harus sudah ter-escape jadi entity
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/Base/MerchantModuleTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: FAIL with "Class ... not found"

- [ ] **Step 3: Implement `Merchant` model (dengan soft delete), migration defensif, skema test `merchants`, `MerchantModule`, `ModuleTable`, dan view-nya**

  `src/Modules/Base/Models/Merchant.php`: class Eloquent dideklarasikan dengan PHP attribute Laravel 13 (bukan properti): `#[Table('merchants')]` dan `#[Guarded([])]` di atas class-nya (lihat Global Constraints untuk alasan `Guarded([])` dibanding `Fillable`), PLUS `use \Illuminate\Database\Eloquent\SoftDeletes;` di dalam body class — WAJIB, ini keputusan "soft delete, bukan hard delete" yang berlaku untuk seluruh sistem (lihat Review Focus), diputuskan di model dasar supaya tidak perlu diulang di task manapun yang menyentuh `Merchant` nanti (Task 6, 10, 11, 13, 14).

  `database/migrations/2026_01_01_000003_add_deleted_at_to_merchants_table.php`: `up()` berisi `if (Schema::hasTable('merchants') && !Schema::hasColumn('merchants', 'deleted_at')) { Schema::table('merchants', fn ($table) => $table->softDeletes()); }` — dibungkus DUA pengecekan: `Schema::hasColumn()` karena skema lama yang dipakai ulang belum tentu sudah punya kolom ini (statusnya memang tidak diketahui, lihat ledger SDD), DAN `Schema::hasTable()` — tambahan penting dari pass audit "dari segi development": di test, tabel `merchants` dibuat lewat hook `defineDatabaseMigrations()` (Task 4), BUKAN lewat migration package ini; kalau urutan eksekusi hook Testbench kebetulan menjalankan migration package ini SEBELUM `defineDatabaseMigrations()` (perilaku ini tidak dijamin/didokumentasikan dengan jelas), `Schema::table('merchants', ...)` akan fatal error ke tabel yang belum ada sama sekali. Guard `Schema::hasTable()` membuat migration ini aman jadi no-op kapan pun dijalankan sebelum tabelnya ada (test maupun produksi), dan tetap benar menambah kolom begitu tabelnya memang ada. `down()` berisi kebalikannya, `if (Schema::hasTable('merchants') && Schema::hasColumn('merchants', 'deleted_at')) { Schema::table('merchants', fn ($table) => $table->dropSoftDeletes()); }` — simetris, supaya rollback juga tidak error ke tabel yang tidak ada atau kolom yang memang sudah ada dari awal.

  `tests/TestCase.php`: tambah method `protected function defineDatabaseMigrations(): void` yang memanggil `Schema::create('merchants', function (Blueprint $table) { $table->id(); $table->string('mid')->unique(); $table->string('name'); $table->string('status')->default('active'); $table->string('nik')->nullable(); $table->timestamps(); $table->softDeletes(); });` — skema test mandiri, TIDAK lewat `database/migrations/` (tabel ini bukan milik package, lihat Interfaces), ditulis lengkap sekali di sini termasuk kolom yang baru dipakai task-task selanjutnya (`nik` untuk Task 11, `deleted_at` untuk task ini) supaya tidak ada lagi perubahan skema test yang tercecer per task.

  `MerchantModule::columns()` mengembalikan 4 definisi (`mid`, `name`, `status`, `created_at`) dengan `label`/`order`/`format`/`source` sesuai konvensi Task 2; `baseQuery()` mengembalikan query Eloquent ke tabel `merchants` lewat `Merchant` di atas; `slots()` mengembalikan 3 key di atas dengan array kosong; `formFields()`/`filters()`/`customActions()` → `[]`; `actions()` → baseline di atas. `ModuleTable::mount(string $moduleKey, string $bankCode, string $role)` menyimpan ketiga parameter ke properti publik lalu memanggil `app(Registry::class)->resolveBase($this->moduleKey)` lalu `app(CursorPaginator::class)->paginate($module->baseQuery(), null, 25)`, mengisi `$rows`/`$hasMore` dari hasilnya dan mengosongkan `$priorCursors`. `nextPage()`/`previousPage()` memanggil `paginate()` ulang dengan cursor yang sesuai (lihat Interfaces) dan SELALU mengganti `$rows`/`$hasMore`, tidak pernah `array_merge` — dipilih di atas pola "muat lebih banyak yang menumpuk" supaya payload state Livewire tidak membengkak di tabel yang tumbuh 800rb–1 juta baris/hari (lihat Global Constraints). `render()` mengembalikan `view('master::livewire.module-table')` (lihat Interfaces soal prefix namespace). View ditulis dengan class utilitas Tailwind v4 (tabel, tombol, spacing) dan memakai `wire:click="previousPage"`/`wire:click="nextPage"` pada dua tombol navigasi, tanpa `<form>` — package ini tidak menjalankan proses build CSS sendiri (bukan full app), jadi class Tailwind di view cukup ditulis apa adanya, dikompilasi nanti oleh aplikasi bank yang memakai package ini. `nextPage()`/`previousPage()` tidak memeriksa ulang `bankCode`/`role` di task ini — pengecekan feature gate dan permission ditambahkan ke `mount()` di Task 12 Step 7, begitu `FeatureGate`/`MenuPermissionService` sudah ada.

  **Retrofit `MasterServiceProvider::boot()` (lihat celah di atas):** tambahkan `$this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');` — satu baris, mendaftarkan seluruh direktori `resources/views/` package di bawah namespace `master`, otomatis mencakup `livewire/module-table.blade.php` (task ini) dan view apa pun yang ditambahkan task-task selanjutnya (termasuk `fields.{type}` yang disebut Task 5) tanpa perlu registrasi berulang.

  **Retrofit `MasterServiceProvider::register()` (celah `Registry` bukan singleton, lihat Interfaces):** `$this->app->singleton(Registry::class, function () { $registry = new Registry(); $registry->register('merchant', MerchantModule::class); return $registry; });` — module bawaan (`'merchant'`) didaftarkan SEKALI di titik ini saat container pertama kali resolve `Registry::class`; task-task selanjutnya yang menambah modul bawaan baru (tidak ada di Plan 1 — hanya `merchant`) cukup menambah baris `->register(...)` lagi di closure yang sama, bukan bikin binding baru. Modul SPESIFIK-BANK (bukan bawaan package) adalah tanggung jawab aplikasi bank yang memakai package ini, didaftarkan dari `AppServiceProvider` bank itu sendiri lewat `app(Registry::class)->register(...)` — di luar scope Plan 1.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/Base/MerchantModuleTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations src/Modules/Base src/Http/Livewire resources/views/livewire src/Core/MasterServiceProvider.php tests/TestCase.php tests/Modules/Base/MerchantModuleTest.php tests/Http/Livewire/ModuleTableTest.php
git commit -m "feat: add base Merchant module (soft-deletable) with Livewire list component, cursor pagination, no form submit; define merchants test schema; register package view namespace"
```

---

### Task 5: Katalog Field Form & Filter yang Global (Dipakai Semua Modul)

Jenis field (`text`, `select`, `date`, `toggle`) dan jenis filter (`text`, `select`, `date_range`) dibangun SEKALI di sini sebagai katalog; modul lain (termasuk `merchant`) tinggal mendeklarasikan field/filter mana yang dipakai lewat `formFields()`/`filters()` tanpa menulis ulang komponen tampilan atau logika query-nya. Filter `select` dengan `source` berupa daftar/lookup (mis. daftar kota, daftar merchant) memakai mekanisme yang sama persis dengan filter status — bukan jenis filter baru per sumber data. Partial field dirender di dalam komponen Livewire (Task 4), jadi memakai `wire:model` untuk binding, bukan atribut `name=` form HTML biasa.

**Files:**
- Create: `src/Modules/Fields/FieldTypeRegistry.php`
- Create: `src/Modules/Fields/Exceptions/UnknownFieldTypeException.php`
- Create: `resources/views/fields/text.blade.php`
- Create: `resources/views/fields/select.blade.php`
- Create: `resources/views/fields/date.blade.php`
- Create: `resources/views/fields/toggle.blade.php`
- Create: `src/Modules/Filters/Contracts/FilterApplierContract.php`
- Create: `src/Modules/Filters/Appliers/TextFilterApplier.php`
- Create: `src/Modules/Filters/Appliers/SelectFilterApplier.php`
- Create: `src/Modules/Filters/Appliers/DateRangeFilterApplier.php`
- Create: `src/Modules/Filters/FilterTypeRegistry.php`
- Create: `src/Modules/Filters/Exceptions/UnknownFilterTypeException.php`
- Modify: `src/Modules/Base/MerchantModule.php` (isi `formFields()` dan `filters()` dengan field/filter nyata, termasuk `rules`)
- Test: `tests/Modules/Fields/FieldTypeRegistryTest.php`
- Test: `tests/Modules/Filters/FilterTypeRegistryTest.php`
- Test: `tests/Modules/Filters/Appliers/TextFilterApplierTest.php`
- Test: `tests/Modules/Filters/Appliers/SelectFilterApplierTest.php`
- Test: `tests/Modules/Filters/Appliers/DateRangeFilterApplierTest.php`
- Test (modify): `tests/Modules/Base/MerchantModuleTest.php` (tambah assertion `formFields()`/`filters()`, termasuk `rules`)

**Interfaces:**
- Consumes: `ModuleFormContract`/`ModuleFilterContract` (Task 2), `MerchantModule` (Task 4).
- Produces:
  - `FieldTypeRegistry::viewFor(string $type): string` — `text|select|date|toggle` → `master::fields.{type}`; melempar `UnknownFieldTypeException` untuk type lain. (Namespace `master::` ini sudah benar-benar terdaftar sejak `loadViewsFrom()` ditambahkan di Task 4 — task ini hanya memetakan NAMA view sebagai string, belum ada file `resources/views/fields/*.blade.php` yang perlu dibuat karena form UI sendiri di luar scope Plan 1, lihat Global Constraints.)
  - `FieldTypeRegistry::resolveSource(mixed $source): array` — identik dengan `FilterTypeRegistry::resolveSource()` di bawah (field `select` dan filter `select` memakai sumber data dengan cara yang sama).
  - `FilterApplierContract::apply(\Illuminate\Database\Eloquent\Builder $query, string $column, mixed $value): \Illuminate\Database\Eloquent\Builder`.
  - `TextFilterApplier` → `where($column, 'like', "%{$value}%")`.
  - `SelectFilterApplier` → `where($column, $value)` (dipakai juga untuk filter kota/merchant: `$column` = kolom lookup-nya, `$value` = id/kode terpilih).
  - `DateRangeFilterApplier` → `whereBetween($column, [$value['from'], $value['to']])`.
  - `FilterTypeRegistry::applierFor(string $type): FilterApplierContract` — melempar `UnknownFilterTypeException` untuk type tak dikenal.
  - `FilterTypeRegistry::resolveSource(mixed $source): array` — `is_callable($source) ? $source() : $source`; dipakai sebelum menampilkan opsi filter `select` (dan field form `select`, lewat `FieldTypeRegistry::resolveSource()` yang sama persis). Modul mendeklarasikan `source` sebagai array statis (mis. `['active','inactive']`) ATAU `\Closure` yang mengembalikan array (mis. lookup dinamis ke tabel kota/merchant: `fn () => City::pluck('name','id')->toArray()`) — keduanya lewat jalur katalog yang sama, bukan jenis filter baru per sumber data.
  - `MerchantModule::formFields()` → `[mid(text, rules=['required','string','max:255','unique:merchants,mid']), name(text, rules=['required','string','max:255']), status(select, source=['active','inactive'], rules=['required','in:active,inactive'])]`. **`mid` ditambah sebagai retrofit di Task 6** (lihat catatan di sana) — tanpanya `CrudActionService::create()` tidak pernah bisa menulis baris apa pun, karena kolom ini NOT NULL tanpa default di skema (Task 4).
  - `MerchantModule::filters()` → `[status(select, source=['active','inactive']), created_at(date_range)]`.

- [ ] **Step 1: Write failing tests**

```php
// FieldTypeRegistryTest
public function test_resolves_view_for_known_type(): void { /* FieldTypeRegistry::viewFor('select') === 'master::fields.select' */ }
public function test_unknown_type_throws(): void {
    $this->expectException(UnknownFieldTypeException::class);
    (new FieldTypeRegistry())->viewFor('does-not-exist');
}

// FilterTypeRegistryTest
public function test_unknown_filter_type_throws(): void {
    $this->expectException(UnknownFilterTypeException::class);
    (new FilterTypeRegistry())->applierFor('does-not-exist');
}
public function test_resolve_source_returns_static_array_unchanged(): void {
    $this->assertSame(['active', 'inactive'], (new FilterTypeRegistry())->resolveSource(['active', 'inactive']));
}
public function test_resolve_source_invokes_closure_for_dynamic_lookup(): void {
    $resolved = (new FilterTypeRegistry())->resolveSource(fn () => ['jakarta' => 'Jakarta', 'bandung' => 'Bandung']);

    $this->assertSame(['jakarta' => 'Jakarta', 'bandung' => 'Bandung'], $resolved);
}

// TextFilterApplierTest / SelectFilterApplierTest / DateRangeFilterApplierTest
public function test_applies_expected_constraint_to_query(): void {
    // masing-masing: assert SQL/bindings query setelah apply() sesuai definisi di atas
}

// MerchantModuleTest (tambahan)
// RETROFIT ditemukan di Task 6: formFields() di bawah sebelumnya HANYA mendeklarasikan
// 'name'/'status', padahal kolom `mid` di skema (lihat Task 4: `$table->string('mid')->unique()`,
// NOT NULL tanpa default) adalah field bisnis WAJIB (Merchant ID) yang juga harus bisa ditulis —
// tanpanya CrudActionService::create() (Task 6) TIDAK PERNAH bisa berhasil insert sama sekali,
// di test maupun produksi (selalu gagal "NOT NULL constraint failed: merchants.mid"). 'mid'
// ditambah ke formFields() di sini (bukan di Task 6) karena ini kesalahan deklarasi MerchantModule
// itu sendiri, bukan kesalahan CrudActionService (yang sudah benar menyaring HANYA key yang
// dideklarasikan modul).
public function test_declares_form_fields_and_filters(): void
{
    $module = new MerchantModule();

    $this->assertSame(['mid', 'name', 'status'], array_column($module->formFields(), 'key'));
    $this->assertSame(['status', 'created_at'], array_column($module->filters(), 'key'));
}

public function test_form_fields_declare_validation_rules(): void
{
    $fields = array_column((new MerchantModule())->formFields(), 'rules', 'key');

    $this->assertSame(['required', 'string', 'max:255', 'unique:merchants,mid'], $fields['mid']);
    $this->assertSame(['required', 'string', 'max:255'], $fields['name']);
    $this->assertSame(['required', 'in:active,inactive'], $fields['status']);
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/Fields tests/Modules/Filters tests/Modules/Base/MerchantModuleTest.php`
  Expected: FAIL with "Class ... not found"

- [ ] **Step 3: Implement `FieldTypeRegistry`, view field, `FilterTypeRegistry`, applier-applier, dan isi `MerchantModule::formFields()`/`filters()`**

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/Fields tests/Modules/Filters tests/Modules/Base/MerchantModuleTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Modules/Fields src/Modules/Filters resources/views/fields src/Modules/Base/MerchantModule.php tests/Modules/Fields tests/Modules/Filters tests/Modules/Base/MerchantModuleTest.php
git commit -m "feat: add global field and filter type catalog, shared by every module"
```

---

### Task 6: Aksi CRUD Standar (Create/Update/Delete) — Whitelist Field & Validasi

**Files:**
- Create: `src/Services/CrudActionService.php`
- Create: `src/Modules/Exceptions/ActionNotEnabledException.php`
- Create: `src/Modules/Exceptions/ModuleValidationException.php`
- Test: `tests/Services/CrudActionServiceTest.php`

**Interfaces:**
- Consumes: `ModuleContract` (Task 2/4) — `CrudActionService` menerima objek `ModuleContract` apa pun (base, override, atau full-override) dan tidak peduli jalur resolusinya; pemanggil nyata (`ModuleTable`/aksi Livewire lain) yang nanti memilih lewat `Registry::resolve()` begitu Task 8 selesai. Memakai `ModuleFormContract::formFields()` (Task 2/5) sebagai satu-satunya sumber field yang boleh ditulis dan aturan validasinya.
- Produces:
  - `CrudActionService::create(ModuleContract $module, array $attributes, string $bankCode, string $role): \Illuminate\Database\Eloquent\Model`.
  - `CrudActionService::update(ModuleContract $module, int|string $id, array $attributes, string $bankCode, string $role): \Illuminate\Database\Eloquent\Model`.
  - `CrudActionService::delete(ModuleContract $module, int|string $id, string $bankCode, string $role): void`.
  - `$bankCode`/`$role` DITERIMA DARI TASK INI, walau belum dipakai untuk apa pun di sini — `Registry::isAccessible()` (Task 9) dan `MenuPermissionService::canAccess()` (Task 12) belum ada saat Task 6 dikerjakan, jadi pengecekan aktualnya baru ditambahkan lewat retrofit di Task 12. Signature-nya diputuskan SEKALI di sini supaya pemanggil (`ImportService` Task 13, `CustomActionService` Task 14) tidak perlu menyesuaikan diri dua kali. Lihat Review Focus & Task 12 untuk alasan kenapa parameter ini perlu ada sama sekali: `CrudActionService` tanpa konteks bank/role berarti siapa pun yang memanggilnya langsung (bukan lewat `ModuleTable`/middleware) melewati pengecekan akses sepenuhnya.
  - Ketiganya melempar `ActionNotEnabledException` kalau `$module->actions()['create'|'update'|'delete']` bernilai `false` — satu guard yang sama dipakai semua modul; modul tidak menulis pengecekan ini sendiri.
  - `create()`/`update()` lebih lanjut: (1) menyaring `$attributes` ke HANYA key yang ada di `array_column($module->formFields(), 'key')` — key lain di `$attributes`, apa pun isinya, dibuang sebelum menyentuh model (mass-assignment guard, bukan `$model->fill($request->all())`); (2) memvalidasi hasil saringan itu lewat `Validator::make()` memakai `array_column($module->formFields(), 'rules', 'key')` sebagai rules, melempar `ModuleValidationException` (membawa `errors(): array` dari `MessageBag`) kalau gagal — tidak pernah menulis data yang gagal validasi.
  - Catatan untuk Task 10 nanti: begitu `Auditable` dipasang ke model (Task 10), penulisan di sini akan otomatis memicu `AuditService::record()` lewat event Eloquent. Task 6 sendiri BELUM membungkus `save()`/`delete()` dengan transaction apa pun (belum ada alasan — belum ada efek samping kedua yang perlu atomic dengan penulisan model), tapi Task 10 WAJIB membungkusnya begitu audit terpasang — lihat retrofit di Task 10.
  - **Soft delete — tidak ada perubahan kode di method `delete()` itu sendiri.** Karena `Merchant` (Task 4) sudah memakai trait `SoftDeletes`, `$model->delete()` yang dipanggil di badan method `delete()` di bawah OTOMATIS menjadi `UPDATE ... SET deleted_at = now()`, bukan `DELETE FROM ...` — murni perilaku Eloquent bawaan, transparan terhadap kode `CrudActionService`. Event Eloquent `deleted` yang dipakai `Auditable` (Task 10) tetap terpicu sama persis untuk soft delete maupun hard delete, jadi retrofit transaction-wrap di Task 10 juga tidak perlu disesuaikan. Baris yang sudah soft-deleted otomatis tidak muncul lagi di `baseQuery()` (global scope bawaan `SoftDeletes`), jadi mencoba `update()`/`delete()` ulang pada `$id` yang sama akan gagal dengan `ModelNotFoundException` kalau implementasinya pakai `findOrFail()` — perilaku yang diharapkan (tidak bisa mengubah baris yang sudah "dihapus").

- [ ] **Step 1: Write failing tests**

Di semua test di bawah, `'demo'`/`'admin'` dipakai sebagai nilai `$bankCode`/`$role` — nilai apa pun valid di sini karena Task 6 belum memeriksa keduanya (lihat Interfaces); hanya perlu ADA karena parameternya wajib.

```php
public function test_create_persists_a_new_row(): void { /* CrudActionService::create($merchantModule, ['name'=>'Toko Baru','status'=>'active'], 'demo', 'admin') → row baru di tabel merchants */ }
public function test_update_persists_changes_to_existing_row(): void { /* ::update($merchantModule, $id, ['name'=>'Nama Baru'], 'demo', 'admin') → kolom berubah */ }

public function test_delete_soft_deletes_instead_of_hard_deleting(): void
{
    $model = (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Dihapus', 'status' => 'active'], 'demo', 'admin');

    (new CrudActionService())->delete(new MerchantModule(), $model->getKey(), 'demo', 'admin');

    $this->assertSoftDeleted('merchants', ['id' => $model->getKey()]); // row masih ADA di tabel, deleted_at terisi
}

public function test_soft_deleted_row_is_excluded_from_normal_queries(): void
{
    $model = (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Dihapus', 'status' => 'active'], 'demo', 'admin');
    (new CrudActionService())->delete(new MerchantModule(), $model->getKey(), 'demo', 'admin');

    $this->assertNull(Merchant::find($model->getKey())); // query normal (tanpa withTrashed()) tidak melihatnya lagi
}

public function test_create_throws_when_action_disabled(): void
{
    $module = new class extends MerchantModule {
        public function actions(): array { return ['create' => false, 'update' => true, 'delete' => true, 'export' => true, 'import' => true]; }
    };

    $this->expectException(ActionNotEnabledException::class);
    (new CrudActionService())->create($module, ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
}

public function test_create_ignores_fields_not_declared_in_form_fields(): void
{
    // MerchantModule::formFields() hanya mendeklarasikan 'name' dan 'status'
    $model = (new CrudActionService())->create(new MerchantModule(), [
        'name' => 'Toko Baru',
        'status' => 'active',
        'is_admin' => true, // tidak dideklarasikan di formFields()
    ], 'demo', 'admin');

    $this->assertArrayNotHasKey('is_admin', $model->getAttributes());
}

public function test_create_throws_module_validation_exception_when_rules_fail(): void
{
    $this->expectException(ModuleValidationException::class);
    (new CrudActionService())->create(new MerchantModule(), ['status' => 'active'], 'demo', 'admin'); // 'name' wajib, tidak dikirim
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/CrudActionServiceTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Services\CrudActionService\" not found"

- [ ] **Step 3: Implement `CrudActionService`, `ActionNotEnabledException`, `ModuleValidationException`**

  Tiap method memeriksa flag `actions()` yang relevan lebih dulu. `create()`/`update()`: bangun `$allowed = array_column($module->formFields(), 'key')`, `$safe = array_intersect_key($attributes, array_flip($allowed))`, validasi `$safe` lewat `Validator::make($safe, $rules)->validate()` (tangkap `ValidationException` bawaan Laravel, lempar ulang sebagai `ModuleValidationException` membawa `$e->errors()`), lalu panggil method Eloquent standar (`$module->baseQuery()->getModel()->newInstance()->fill($safe)->save()`, dst.) pada model di balik `baseQuery()`. Parameter `$bankCode`/`$role` cukup diterima di signature method, TIDAK dipakai di badan method mana pun pada task ini (lihat Interfaces).

  **Bug ditemukan sekaligus diperbaiki saat implementasi: `update()` TIDAK boleh memakai rules SEMUA field seperti `create()`.** Test `test_update_persists_changes_to_existing_row` di atas hanya mengirim `['name' => 'Nama Baru']` (update sebagian/partial — tidak menyertakan `mid`/`status`). Kalau `update()` memvalidasi `$safe` memakai rules LENGKAP dari semua `formFields()` (termasuk `required` pada `mid`/`status` yang tidak dikirim), validasi akan SELALU gagal untuk update parsial apa pun, walau field yang memang dikirim valid. Perbaikan: `validatedAttributes()` menerima parameter `bool $partial` — `create()` memanggil dengan `$partial=false` (rules LENGKAP semua field, baris baru harus valid seutuhnya), `update()` memanggil dengan `$partial=true` (rules disaring HANYA untuk key yang benar-benar ada di `$safe` lewat `array_intersect_key($rules, $safe)`, jadi field yang tidak disentuh tidak ikut diperiksa `required`-nya). **Keterbatasan yang diketahui, belum diuji test manapun di task ini, ditandai untuk pengerasan di masa depan:** rule `unique:merchants,mid` pada `update()` yang tetap menyertakan `mid` (misalnya form edit yang submit ulang seluruh field termasuk yang tidak berubah) akan gagal melawan nilai `mid` milik baris itu sendiri, karena tidak ada mekanisme `->ignore($id)` di sini — perlu Task mendatang (di luar Plan 1) untuk menyelesaikan ini bila form edit penuh benar-benar dibangun.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/CrudActionServiceTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Services/CrudActionService.php src/Modules/Exceptions/ActionNotEnabledException.php src/Modules/Exceptions/ModuleValidationException.php tests/Services/CrudActionServiceTest.php
git commit -m "feat: add shared create/update/delete action service with mass-assignment whitelist and field validation"
```

---

### Task 7: Bank Column & Query Override Resolvers

**Files:**
- Create: `src/Modules/Support/ColumnOverrideResolver.php`
- Create: `src/Modules/Support/QueryOverrideResolver.php`
- Test: `tests/Modules/Support/ColumnOverrideResolverTest.php`
- Test: `tests/Modules/Support/QueryOverrideResolverTest.php`

**Interfaces:**
- Consumes: output `columns()`/`baseQuery()` dari `ModuleContract` (Task 2/4).
- Produces:
  - `ColumnOverrideResolver::resolve(array $baseColumns, array $overrides): array` — `$overrides` berbentuk `['add' => array<columnDef>, 'remove' => array<string>, 'reorder' => array<string>, 'relabel' => array<string,string>]`, semua key opsional.
  - `QueryOverrideResolver::resolve(\Illuminate\Database\Eloquent\Builder $baseQuery, ?\Closure $override): \Illuminate\Database\Eloquent\Builder` — `$override` null berarti query dasar dipakai apa adanya; non-null menerima `$baseQuery` dan wajib mengembalikan `Builder` (baik hasil modifikasi/hook maupun pengganti penuh).
  - **Catatan keamanan (SQL Injection) dari pass audit keamanan — bukan celah kode package, murni panduan untuk penulis override:** `QueryOverrideResolver` sendiri aman (hanya memanggil `$override($baseQuery)` apa adanya, tidak membangun SQL string sama sekali — lihat implementasi di Step 3). TAPI closure `$override` ini kode PHP bank yang dieksekusi penuh percaya di proses MASTER (Global Constraints sudah menyatakan ini risiko yang diterima, dimitigasi lewat "hanya developer internal yang menulis kode override") — kalau closure itu sendiri memakai `whereRaw()`/`DB::raw()` dengan nilai yang diinterpolasi langsung ke string query (bukan parameter binding `?`/named binding bawaan Eloquent), closure itu MEMBUKA SQL injection di dalam deployment bank itu sendiri, terlepas dari seberapa amannya package `master`. Ini bukan sesuatu yang bisa/harus dicegah lewat kode di package (closure sengaja diberi akses penuh ke `Builder` demi fleksibilitas override) — cukup didokumentasikan sebagai syarat buat siapa pun yang menulis file override: closure query WAJIB tetap pakai parameter binding Eloquent (`where()`, `whereRaw('col = ?', [$val])` dengan binding, BUKAN `whereRaw("col = '$val'")` dengan interpolasi string).

- [ ] **Step 1: Write failing tests**

```php
// ColumnOverrideResolverTest
public function test_add_appends_new_column(): void { /* overrides=['add'=>[...]] menambah 1 kolom baru di akhir */ }
public function test_remove_drops_column_by_key(): void { /* overrides=['remove'=>['status']] menghasilkan kolom tanpa 'status' */ }
public function test_relabel_changes_label_keeps_position(): void { /* overrides=['relabel'=>['name'=>'Nama Merchant']] */ }
public function test_reorder_changes_column_sequence(): void { /* overrides=['reorder'=>['created_at','mid','name']] */ }

// QueryOverrideResolverTest
public function test_null_override_returns_base_query_unchanged(): void { /* resolve($base, null) === $base */ }
public function test_override_closure_is_invoked_with_base_query(): void { /* closure menerima $base, hasil returned closure yang dipakai */ }
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/Support/ColumnOverrideResolverTest.php tests/Modules/Support/QueryOverrideResolverTest.php`
  Expected: FAIL with "Class ... not found" untuk kedua file

- [ ] **Step 3: Implement kedua resolver**

  `ColumnOverrideResolver::resolve()`: mulai dari `$baseColumns` (array asosiatif by key untuk olah), terapkan `remove` lalu `add` lalu `relabel`, lalu kalau `reorder` diisi, urutkan ulang berdasar urutan key di situ (key yang tidak disebut tetap ikut di akhir, urutan asal). `QueryOverrideResolver::resolve()`: `return $override === null ? $baseQuery : $override($baseQuery);`.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/Support/ColumnOverrideResolverTest.php tests/Modules/Support/QueryOverrideResolverTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Modules/Support/ColumnOverrideResolver.php src/Modules/Support/QueryOverrideResolver.php tests/Modules/Support
git commit -m "feat: add column and query override resolvers"
```

---

### Task 8: Override Auto-Discovery (Kolom/Query/Penuh, Tanpa Pendaftaran Terpisah) — + Sambungkan ke `ModuleTable` (Retrofit Kritis)

Bank tidak mendaftarkan override di `bank.config.php` sama sekali (lihat Global Constraints): cukup meletakkan file di bawah direktori `overrides/` milik bank itu (dari `BankConfig::overridesPath()`, Task 1), dan `Registry::resolve()` memakainya otomatis. Tiga kemungkinan per modul, dicek dalam urutan ini: (1) `overrides/modules/{key}.php` ada → override penuh; (2) `overrides/columns/{key}.php` dan/atau `overrides/queries/{key}.php` ada → Base + override kolom/query (Task 7); (3) tidak ada file apa pun → Base murni (Task 2/4).

**Temuan penting yang diperbaiki di task ini — override tidak pernah benar-benar "hidup" sebelum ini.** Task 6's Interfaces sejak awal sudah mencatat niat: "pemanggil nyata (`ModuleTable`/aksi Livewire lain) yang nanti memilih lewat `Registry::resolve()` begitu Task 8 selesai" — tapi niat itu tidak pernah benar-benar dieksekusi di task manapun sebelum perbaikan ini ditambahkan. `ModuleTable::mount()` (Task 4), termasuk setelah diretrofit Task 12 Step 6 untuk feature gate/permission, SELALU memanggil `Registry::resolveBase($moduleKey)` — jalur BASE MURNI, bukan `Registry::resolve()` yang sadar override. Konsekuensinya: seluruh sistem override (Task 7, Task 8 sendiri) lolos PHPUnit dengan sempurna saat diuji langsung (`ColumnOverrideResolver`/`FullOverrideResolver`/`Registry::resolve()` dipanggil manual di test), tapi di jalur nyata satu-satunya yang benar-benar dipakai user (halaman list modul lewat `ModuleTable`), file override bank — `overrides/columns/{key}.php`, `overrides/queries/{key}.php`, `overrides/modules/{key}.php` — TIDAK PERNAH DIBACA SAMA SEKALI. Bank yang menaruh file override akan melihat tidak ada efek apa pun, tanpa error, tanpa peringatan — fitur arsitektur inti (override per bank tanpa duplikasi kode) diam-diam tidak aktif. Tidak ada test kontrak di Task 15 yang menangkap ini juga, karena test kontraknya menguji resolver secara langsung, bukan lewat `ModuleTable`. Retrofit di task ini menutup celah itu.

**Files:**
- Create: `src/Modules/Support/OverrideLocator.php`
- Create: `src/Modules/Support/FullOverrideResolver.php`
- Create: `src/Modules/Support/ResolvedModule.php`
- Create: `src/Modules/Exceptions/InvalidFullOverrideException.php`
- Modify: `src/Modules/Registry.php` (tambah `resolve(string $key, OverrideLocator $overrides): ModuleContract`)
- Modify: `src/Core/MasterServiceProvider.php` (**retrofit — dipindah lebih awal dari rencana semula di Task 12, lihat Interfaces:** bind `BankConfig` DAN `OverrideLocator` sebagai singleton di `register()`)
- Modify: `tests/TestCase.php` (**retrofit — dipindah dari rencana semula di Task 12:** tambah `defineEnvironment($app)` mengisi `master.bank_config_path` ke fixture)
- Modify: `src/Http/Livewire/ModuleTable.php` (**retrofit kritis, lihat catatan di atas:** `mount()` ganti dari `Registry::resolveBase()` ke `Registry::resolve()`)
- Test: `tests/Modules/Support/OverrideLocatorTest.php`
- Test: `tests/Modules/Support/FullOverrideResolverTest.php`
- Test: `tests/Modules/RegistryOverrideResolutionTest.php`
- Test (modify): `tests/Http/Livewire/ModuleTableTest.php` (test baru: override benar-benar berefek lewat `ModuleTable`)
- Test fixture: `tests/Fixtures/overrides/modules/merchant.php` (`return \CoreBank\Master\Tests\Fixtures\ValidFullOverrideMerchantModule::class;`)
- Test fixture: `tests/Fixtures/overrides/columns/merchant.php` (`return ['remove' => ['status']];`)
- Test fixture: `tests/Fixtures/ValidFullOverrideMerchantModule.php` (implements `ModuleContract`)
- Test fixture: `tests/Fixtures/InvalidOverrideModule.php` (TIDAK implements `ModuleContract`)

**Interfaces:**
- Consumes: `ModuleContract`, `Registry::resolveBase()` (Task 2), `ColumnOverrideResolver`/`QueryOverrideResolver` (Task 7), `BankConfig::overridesPath()` (Task 1).
- Produces:
  - `OverrideLocator::__construct(string $overridesPath)`.
  - `OverrideLocator::fullOverrideClassFor(string $moduleKey): ?string` — `require "{$overridesPath}/modules/{$moduleKey}.php"` kalau file ada (harus mengembalikan class-string), null kalau tidak ada file.
  - `OverrideLocator::columnOverridesFor(string $moduleKey): array` — `require "{$overridesPath}/columns/{$moduleKey}.php"` kalau ada (harus mengembalikan array bentuk Task 7), `[]` kalau tidak ada file.
  - `OverrideLocator::queryOverrideFor(string $moduleKey): ?\Closure` — `require "{$overridesPath}/queries/{$moduleKey}.php"` kalau ada (harus mengembalikan `\Closure`), `null` kalau tidak ada file.
  - `FullOverrideResolver::resolve(string $moduleKey, string $overrideClass): ModuleContract` — melempar `InvalidFullOverrideException` kalau `$overrideClass` tidak mengimplementasikan `ModuleContract`.
  - `ResolvedModule implements ModuleContract` — value object hasil Base + override kolom/query: konstruktor `(string $key, array $columns, \Illuminate\Database\Eloquent\Builder $query, array $slots, array $formFields, array $filters, array $actions, array $customActions)`, tiap method kontrak mengembalikan nilai yang disimpan (field/filter/actions/customActions diteruskan apa adanya dari base — belum bisa di-override granular di plan ini, lihat Global Constraints).
  - `Registry::resolve(string $key, OverrideLocator $overrides): ModuleContract` — urutan pengecekan: `fullOverrideClassFor($key)` ada → `FullOverrideResolver::resolve()`; selain itu `resolveBase($key)` lalu bungkus jadi `ResolvedModule` dengan `columns()`/`baseQuery()` hasil `ColumnOverrideResolver`/`QueryOverrideResolver` memakai `columnOverridesFor($key)`/`queryOverrideFor($key)`, sisanya diteruskan dari base.
  - **`BankConfig`/`OverrideLocator` singleton binding dipindah ke sini (bukan Task 12 seperti rencana semula)** — alasannya murni teknis: `OverrideLocator` (task ini) adalah konsumen PERTAMA yang benar-benar butuh `BankConfig::overridesPath()` lewat container (untuk dirangkai jadi argumen konstruktor `OverrideLocator`); menunda binding ini sampai Task 12 berarti `Registry::resolve()` di task ini tidak bisa dipakai lewat container sama sekali sampai 4 task kemudian — retrofit `ModuleTable::mount()` di bawah jadi tidak mungkin dikerjakan di sini kalau bindingnya tidak ikut dipindah. `MasterServiceProvider::register()`: `$this->app->singleton(BankConfig::class, fn ($app) => BankConfig::load(config('master.bank_config_path')));` lalu `$this->app->singleton(OverrideLocator::class, fn ($app) => new OverrideLocator($app->make(BankConfig::class)->overridesPath()));`. `tests/TestCase.php` dapat `defineEnvironment($app)` yang mengisi `$app['config']->set('master.bank_config_path', __DIR__.'/Fixtures/bank.config.sample.php');` supaya kedua singleton di atas resolve ke fixture bank `demo` di semua test sejak task ini. **Task 12 TIDAK lagi membuat binding ini sendiri** — cukup menambahkan alias middleware `module.permission` di provider yang sama (lihat Task 12).
  - **`ModuleTable::mount()` (Task 4) diretrofit:** baris `app(Registry::class)->resolveBase($this->moduleKey)` diganti `app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class))`. Ini satu-satunya baris yang berubah — sisa `mount()` (muat halaman pertama lewat `CursorPaginator::paginate($module->baseQuery(), null, 25)`, dst.) tidak berubah, karena `ResolvedModule`/instance override penuh keduanya tetap mengimplementasikan `ModuleContract` yang sama, jadi `baseQuery()` tetap ada apa pun hasil resolusinya.

- [ ] **Step 1: Write failing tests**

```php
// OverrideLocatorTest
public function test_full_override_class_for_returns_null_when_no_file(): void { /* key tanpa file di overrides/modules → null */ }
public function test_full_override_class_for_returns_class_string_when_file_exists(): void { /* 'merchant' → ValidFullOverrideMerchantModule::class */ }
public function test_column_overrides_for_returns_empty_array_when_no_file(): void { /* [] */ }
public function test_column_overrides_for_returns_file_contents_when_exists(): void { /* ['remove' => ['status']] */ }

// FullOverrideResolverTest
public function test_resolves_valid_full_override_class(): void { /* implements ModuleContract → instance dikembalikan */ }
public function test_rejects_class_not_implementing_contract(): void {
    $this->expectException(InvalidFullOverrideException::class);
    (new FullOverrideResolver())->resolve('merchant', InvalidOverrideModule::class);
}

// RegistryOverrideResolutionTest
public function test_resolve_returns_full_override_instance_when_override_file_exists(): void {
    // overridesPath menunjuk tests/Fixtures/overrides (ada overrides/modules/merchant.php) → ValidFullOverrideMerchantModule
}
public function test_resolve_applies_column_override_when_only_column_file_exists(): void {
    // overridesPath lain, hanya overrides/columns/merchant.php berisi ['remove'=>['status']]
    // → ResolvedModule tanpa kolom 'status', bukan full override
}
public function test_resolve_returns_base_when_no_override_files_exist(): void {
    // overridesPath kosong → instance MerchantModule (Task 4) apa adanya
}

// ModuleTableTest (modify) — bukti retrofit, test REGRESI untuk celah yang baru ditemukan
public function test_mount_reflects_query_override_end_to_end(): void
{
    // seed 2 merchants: status='active' dan status='inactive'
    // config('master.bank_config_path') (lewat defineEnvironment) menunjuk fixture yang overridesPath()-nya
    // berisi overrides/queries/merchant.php: `return fn ($q) => $q->where('status', 'active');`
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
        ->assertSet('rows', fn ($rows) => count($rows) === 1); // kalau mount() masih pakai resolveBase(), ini akan GAGAL (count=2)
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/Support/OverrideLocatorTest.php tests/Modules/Support/FullOverrideResolverTest.php tests/Modules/RegistryOverrideResolutionTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: FAIL with "Class ... not found" (tiga file pertama) dan `test_mount_reflects_query_override_end_to_end` FAIL dengan assertion count mismatch (2 bukan 1) — karena `mount()` belum diretrofit

- [ ] **Step 3: Implement `OverrideLocator`, `FullOverrideResolver`, `ResolvedModule`, `InvalidFullOverrideException`, `Registry::resolve()`, binding `BankConfig`/`OverrideLocator` di provider, DAN retrofit `ModuleTable::mount()`**

  `FullOverrideResolver::resolve()`: cek `is_subclass_of($overrideClass, ModuleContract::class) || in_array(ModuleContract::class, class_implements($overrideClass))`, lempar `InvalidFullOverrideException` kalau tidak, selain itu `return new $overrideClass();`. Tiap method `OverrideLocator` cukup `file_exists()` lalu `require`. Retrofit `ModuleTable::mount()`: ganti satu baris pemanggilan `resolveBase()` menjadi `resolve()` seperti dijelaskan di Interfaces — tidak ada perubahan lain di method ini.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/Support/OverrideLocatorTest.php tests/Modules/Support/FullOverrideResolverTest.php tests/Modules/RegistryOverrideResolutionTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: PASS — termasuk `test_mount_reflects_query_override_end_to_end` yang membuktikan override sekarang benar-benar berefek di jalur nyata, bukan cuma lolos di unit test resolver

- [ ] **Step 5: Commit**

```bash
git add src/Modules/Support/OverrideLocator.php src/Modules/Support/FullOverrideResolver.php src/Modules/Support/ResolvedModule.php src/Modules/Exceptions/InvalidFullOverrideException.php src/Modules/Registry.php src/Core/MasterServiceProvider.php tests/TestCase.php src/Http/Livewire/ModuleTable.php tests/Modules/Support/OverrideLocatorTest.php tests/Modules/Support/FullOverrideResolverTest.php tests/Modules/RegistryOverrideResolutionTest.php tests/Http/Livewire/ModuleTableTest.php tests/Fixtures
git commit -m "feat: auto-discover bank overrides from files; wire ModuleTable to use override-aware resolution (was silently stuck on base-only resolution)"
```

---

### Task 9: Feature Gate (Dua Syarat) & Route/Menu Guard — + Migration Loading (Retrofit)

**Files:**
- Create: `database/migrations/2026_01_01_000000_create_tenant_feature_flags_table.php`
- Create: `src/Modules/FeatureGate.php`
- Create: `src/Http/Middleware/CheckModuleFeatureGate.php`
- Modify: `src/Modules/Registry.php` (tambah `isAccessible(string $key, FeatureGate $gate): bool`)
- Modify: `src/Core/MasterServiceProvider.php` (daftarkan alias middleware `module.feature`; **retrofit:** tambah `$this->loadMigrationsFrom(__DIR__.'/../../database/migrations')` di `boot()` — lihat catatan di bawah)
- Modify: `tests/TestCase.php` (**retrofit:** tambah `use Illuminate\Foundation\Testing\RefreshDatabase;`; **celah ditemukan di pass audit keamanan sambil menelusuri rate-limiting — lihat catatan route di bawah:** tambah `defineRoutes($router)` mendaftarkan route test `/modules/merchant`)
- Test: `tests/Modules/FeatureGateTest.php`
- Test: `tests/Http/Middleware/CheckModuleFeatureGateTest.php`

**Interfaces:**
- Consumes: `Registry::has()` (Task 2) sebagai syarat "kode fitur sudah ada di versi terpasang".
- Produces:
  - Migration tabel `tenant_feature_flags` (`module_key` string unique, `active` boolean default false, `activated_at` nullable timestamp).
  - `FeatureGate::isActive(string $moduleKey): bool` — query ke tabel `tenant_feature_flags` pada koneksi database default test (plan Feature Activation & Status Reporting nanti yang mengisi tabel ini lewat `FeatureEnablementService`; di sini Registry hanya membaca).
  - `Registry::isAccessible(string $key, FeatureGate $gate): bool` — true hanya kalau `has($key)` DAN `$gate->isActive($key)`.
  - `CheckModuleFeatureGate::handle($request, \Closure $next, string $moduleKey)` — abort 403 kalau `!$registry->isAccessible($moduleKey, $gate)`, selain itu lanjut ke `$next($request)`.
  - **Celah ditemukan: route `/modules/merchant` yang dipakai test di task ini (dan Task 12) tidak pernah terdaftar di mana pun — test akan gagal 404 sebelum sempat menyentuh middleware sama sekali.** Package `master` SENGAJA tidak mendaftarkan route produksi untuk `/modules/{key}` (konsisten dengan Global Constraints: wiring Livewire penuh ke routing ditunda ke plan berikutnya, setelah ada modul bisnis kedua) — tapi test middleware di task ini butuh route HTTP nyata untuk membuktikan middleware-nya benar-benar jalan di konteks request. `tests/TestCase.php` dapat `protected function defineRoutes($router): void { $router->get('/modules/merchant', fn () => response('OK'))->middleware(['web', 'module.feature:merchant']); }` — route TEST-ONLY (bukan bagian dari package, tidak di-commit sebagai `routes/web.php`), dummy handler yang cuma mengembalikan 200 kalau lolos middleware; Task 12 menambah middleware `module.permission:merchant` ke route test yang SAMA.
  - **Retrofit penting ditemukan di task ini — migration package belum pernah benar-benar "jalan":** sampai titik ini TIDAK ADA di mana pun dalam plan yang mendaftarkan `database/migrations/` ke Laravel/Testbench. Tanpa `loadMigrationsFrom()`, migration ini (dan `audit_logs` Task 10, `menu_permissions` Task 12 setelahnya) hanya file PHP yang ada di disk — tidak pernah dieksekusi, baik oleh Testbench saat test maupun oleh aplikasi bank nyata saat `php artisan migrate`. `MasterServiceProvider::boot()` sekarang memanggil `$this->loadMigrationsFrom(__DIR__.'/../../database/migrations')` — pola standar package Laravel, sekali daftar di sini otomatis mencakup SEMUA migration yang ditambahkan ke folder itu oleh task manapun sesudahnya (termasuk migration Task 4 yang walau dibuat SEBELUM task ini secara urutan dokumen, baru benar-benar "aktif" dimuat mulai task ini — lihat catatan di Task 4). `tests/TestCase.php` ditambah trait `RefreshDatabase` supaya Testbench menjalankan migration yang terdaftar dan mengulang dari nol di setiap test.

- [ ] **Step 1: Write failing tests**

```php
// FeatureGateTest
public function test_inactive_when_no_row_exists(): void { /* isActive('merchant') === false */ }
public function test_inactive_when_row_active_false(): void { /* seed active=false → false */ }
public function test_active_when_row_active_true(): void { /* seed active=true → true */ }

// CheckModuleFeatureGateTest
public function test_blocks_direct_url_when_feature_inactive(): void {
    // route tertutup middleware module.feature:merchant, flag belum aktif
    $response = $this->get('/modules/merchant');
    $response->assertForbidden(); // bukan 404 "halaman tidak ditemukan" generik, melainkan ditolak eksplisit
}
public function test_allows_when_feature_active(): void {
    // seed active=true, route sama → lanjut ke $next (response 200 dari dummy handler)
    $response = $this->get('/modules/merchant');
    $response->assertOk();
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Modules/FeatureGateTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php`
  Expected: FAIL with "Class ... not found" / table missing

- [ ] **Step 3: Implement migration, `FeatureGate`, `Registry::isAccessible()`, middleware, daftarkan route test + alias di `MasterServiceProvider::boot()`, DAN tambahkan `loadMigrationsFrom()` (retrofit)**

  Tambahan khusus retrofit: di `MasterServiceProvider::boot()`, panggil `$this->loadMigrationsFrom(__DIR__.'/../../database/migrations')` — sebelum atau sesudah pendaftaran alias middleware, urutan tidak penting. Di `tests/TestCase.php`, tambah `use Illuminate\Foundation\Testing\RefreshDatabase;` pada class-nya. Tanpa dua perubahan ini, migration `tenant_feature_flags` yang dibuat di task ini tidak akan pernah benar-benar terbentuk sebagai tabel saat test jalan — test di Step 1 akan tetap gagal dengan "table not found" walau class `FeatureGate`-nya sudah benar.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Modules/FeatureGateTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations src/Modules/FeatureGate.php src/Http/Middleware/CheckModuleFeatureGate.php src/Modules/Registry.php src/Core/MasterServiceProvider.php tests/TestCase.php tests/Modules/FeatureGateTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php
git commit -m "feat: add two-condition feature gate blocking direct url access, wire up package migration loading for tests and host apps"
```

---

### Task 10: Audit Trail Service, `Auditable` Trait & Jejak Login/Logout

**Files:**
- Create: `database/migrations/2026_01_01_000001_create_audit_logs_table.php`
- Create: `src/Services/AuditService.php`
- Create: `src/Support/Auditable.php`
- Create: `src/Http/Middleware/TrustProxies.php`
- Modify: `src/Modules/Base/Models/Merchant.php` (pakai trait `Auditable`, supaya `CrudActionService`, Task 6, otomatis tercatat di audit trail tanpa `CrudActionService` sendiri perlu tahu soal audit)
- Modify: `src/Services/CrudActionService.php` (Task 6 — retrofit: bungkus `save()`/`delete()` dengan `DB::transaction()`. `AuditService` belum ada saat Task 6 dikerjakan, jadi baris ini baru bisa ditambahkan di sini, setelah `Auditable` benar-benar memicu penulisan kedua yang perlu atomic dengan penulisan model)
- Modify: `src/Core/MasterServiceProvider.php` (Task 1 — daftarkan listener event auth Laravel di `boot()`, DAN daftarkan `TrustProxies` ke stack middleware global)
- Test: `tests/Services/AuditServiceTest.php`
- Test: `tests/Support/AuditableTraitTest.php`
- Test: `tests/Support/AuthAuditTest.php` (login/logout/gagal login)
- Test: `tests/Http/Middleware/TrustProxiesTest.php`
- Test (modify): `tests/Services/CrudActionServiceTest.php` (tambah test rollback)
- Test fixture: `tests/Fixtures/AuditableMerchant.php` (model Eloquent pakai trait `Auditable`, `$table='merchants'`)

**Interfaces:**
- Consumes: tidak ada dari task lain (service baru berdiri sendiri; dipakai `SensitiveDataService`/`Auditable` di Task 11, `ExportService`/`CustomActionService` di Task 13/14).
- Produces:
  - `AuditService::record(string $action, string $entityType, int|string $entityId, array $before, array $after, ?string $actor): void` — insert ke tabel `audit_logs` (`action`,`entity_type`,`entity_id`,`actor`,`before` json, `after` json, `created_at`).
  - `Auditable` trait: `bootAuditable()` hook ke Eloquent `created`/`updated`/`deleted` events, memanggil `AuditService::record()` dengan actor dari `auth()->id() ?? 'system'`, `before`/`after` dari `getOriginal()`/`getChanges()` (created: before=[], after=seluruh atribut; updated: before=nilai lama kolom yang berubah saja, after=nilai baru kolom yang berubah saja; deleted: before=seluruh atribut, after=[]).
  - `MasterServiceProvider::boot()` mendaftarkan 3 listener ke event auth bawaan Laravel (`Illuminate\Auth\Events\Login`, `Logout`, `Failed`), masing-masing memanggil `AuditService::record()` langsung (tidak perlu class listener terpisah — closure di `boot()` cukup, supaya "trail mulai dari login" ikut tercatat di tabel yang sama dengan audit data, bukan infrastruktur baru):
    - `Login`: `record('login', 'auth', $event->user->getAuthIdentifier(), [], ['ip' => request()->ip()], (string) $event->user->getAuthIdentifier())`.
    - `Logout`: `record('logout', 'auth', $event->user?->getAuthIdentifier() ?? 'unknown', ['ip' => request()->ip()], [], $event->user ? (string) $event->user->getAuthIdentifier() : null)` — before/after ditukar simetris dengan delete (before=sesi yang ada, after=tidak ada).
    - `Failed`: `record('login_failed', 'auth', $event->credentials['email'] ?? 'unknown', [], ['ip' => request()->ip(), 'identifier' => $event->credentials['email'] ?? null], null)` — actor `null` karena belum terautentikasi. **PENTING**: ambil HANYA key `email`/identifier dari `$event->credentials`, JANGAN PERNAH serialize seluruh array `$event->credentials` apa adanya — array itu juga berisi password mentah yang dicoba, dan menyimpannya ke `audit_logs` (bahkan sebagai log keamanan) berarti menyimpan password dalam bentuk plain text selamanya. Identifier percobaan sengaja TIDAK dimasker (beda dengan `sensitiveKeys()` Task 11) karena baris ini justru dipakai tim keamanan bank untuk investigasi percobaan brute-force — menyamarkannya membuat baris ini tidak berguna.
  - `TrustProxies extends \Illuminate\Http\Middleware\TrustProxies` — `$proxies` diisi dari `config('master.trusted_proxies', [])` (default: array kosong = TIDAK ADA proxy dipercaya, `request()->ip()` tetap IP koneksi langsung apa adanya, header `X-Forwarded-For` diabaikan total — jadi tidak bisa dispoof lewat header sembarang selama config ini belum diisi); `$headers` standar (`X-Forwarded-For`, `-Host`, `-Port`, `-Proto`). Nilai `master.trusted_proxies` (daftar IP reverse proxy milik bank itu sendiri) adalah config per-deployment, SATU KATEGORI dengan `master.bank_config_path` yang sudah dipakai begitu di Task 12 — diisi lewat env/config aplikasi bank saat deploy, bukan konfigurasi baru yang aneh.
  - `MasterServiceProvider::boot()` memanggil `$this->app[\Illuminate\Contracts\Http\Kernel::class]->pushMiddleware(TrustProxies::class);` — package ini MENDAFTARKAN SENDIRI middleware-nya ke stack global lewat API `pushMiddleware()` bawaan Laravel; aplikasi bank (apa pun bentuknya nanti) tidak perlu mengedit `bootstrap/app.php`/Kernel-nya sendiri — cukup mengisi satu config `master.trusted_proxies` kalau memang ada reverse proxy di depannya. Ini yang membuat IP di `login`/`logout`/`login_failed` di atas AKURAT, bukan IP proxy — jangan sampai akurasi ini diam-diam bergantung pada setup di luar package ini.
  - `CrudActionService::create()`/`update()`/`delete()` (Task 6, diretrofit di sini) — membungkus panggilan Eloquent (`save()`/`delete()`) dalam `DB::transaction(function () { ... })`. `Auditable` (di atas) memicu `AuditService::record()` SEBAGAI BAGIAN dari `save()`/`delete()` yang sama (lewat event Eloquent), jadi keduanya otomatis berada di transaction yang sama tanpa `CrudActionService` perlu tahu soal audit sama sekali. Kalau INSERT ke `audit_logs` gagal karena alasan apa pun (disk penuh, deadlock, dll.), SELURUH operasi — termasuk baris data bisnisnya — ikut rollback. Ini membuat "audit trail wajib" di Global Constraints jadi jaminan keras, bukan best-effort yang bisa diam-diam lolos kalau penulisan audit-nya gagal: tidak pernah ada perubahan data yang tersimpan TANPA baris audit yang menyertainya.

- [ ] **Step 1: Write failing tests**

```php
// AuditServiceTest
public function test_record_persists_audit_log_row(): void { /* AuditService::record(...) lalu assertDatabaseHas('audit_logs', [...]) */ }

// AuditableTraitTest
public function test_create_records_full_after_snapshot(): void { /* AuditableMerchant::create([...]) → 1 row audit_logs action=created, before=[], after=atribut */ }
public function test_update_records_only_changed_fields(): void { /* ubah 1 kolom → before/after hanya kolom itu */ }
public function test_delete_records_full_before_snapshot(): void { /* delete() → before=atribut, after=[] */ }

public function test_crud_action_service_create_is_audited(): void {
    // (new CrudActionService())->create(new MerchantModule(), ['name'=>'Toko','status'=>'active'])
    // tanpa CrudActionService tahu soal audit → tetap ada 1 row audit_logs action=created,
    // karena model di balik MerchantModule sekarang pakai Auditable
}

// AuthAuditTest
public function test_successful_login_is_recorded(): void {
    // seed 1 user, Auth::login($user) atau event(new Login(...))
    // assertDatabaseHas('audit_logs', ['action' => 'login', 'entity_type' => 'auth', 'entity_id' => $user->id, 'actor' => (string) $user->id])
    // kolom after (json) mengandung key 'ip'
}
public function test_logout_is_recorded(): void {
    // login dulu, lalu Auth::logout() / event(new Logout(...))
    // assertDatabaseHas('audit_logs', ['action' => 'logout', 'entity_id' => $user->id])
}
public function test_failed_login_is_recorded_without_password(): void {
    // event(new Failed('web', null, ['email' => 'test@bank.co', 'password' => 'rahasia-salah']))
    // assertDatabaseHas('audit_logs', ['action' => 'login_failed', 'entity_id' => 'test@bank.co', 'actor' => null])
    // ambil row-nya, decode kolom after (json) sebagai string, PASTIKAN string 'rahasia-salah' TIDAK ADA di mana pun pada baris itu (before maupun after)
}

// TrustProxiesTest
public function test_forwarded_ip_ignored_when_no_trusted_proxies_configured(): void {
    // config master.trusted_proxies TIDAK diisi (default kosong)
    // request disimulasikan: REMOTE_ADDR=10.0.0.1, header X-Forwarded-For=203.0.113.5
    // lewat middleware TrustProxies → $request->ip() === '10.0.0.1' (header DIABAIKAN, tidak bisa dispoof)
}
public function test_forwarded_ip_used_when_peer_is_a_trusted_proxy(): void {
    // config(['master.trusted_proxies' => ['10.0.0.1']])
    // request sama seperti di atas (REMOTE_ADDR=10.0.0.1, X-Forwarded-For=203.0.113.5)
    // lewat middleware TrustProxies → $request->ip() === '203.0.113.5'
}
public function test_login_audit_records_real_client_ip_behind_trusted_proxy(): void {
    // config(['master.trusted_proxies' => ['10.0.0.1']]), request disimulasikan datang dari proxy itu
    // dengan X-Forwarded-For=203.0.113.5, lalu trigger event Login
    // assertDatabaseHas('audit_logs', ['action' => 'login']) → kolom after (json) mengandung ip='203.0.113.5', BUKAN '10.0.0.1'
}

// CrudActionServiceTest (Task 6, tambahan test retrofit)
public function test_create_rolls_back_entirely_when_audit_write_fails(): void {
    // bind AuditService palsu yang throw di record(), lewat container:
    // $this->app->bind(AuditService::class, fn () => new class extends AuditService {
    //     public function record(string $action, string $entityType, int|string $entityId, array $before, array $after, ?string $actor): void {
    //         throw new \RuntimeException('audit sink down');
    //     }
    // });
    $this->expectException(\RuntimeException::class);
    try {
        (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
    } finally {
        // walau exception sudah terjadi, pastikan row TIDAK ada di tabel merchants — transaction benar-benar rollback
        $this->assertDatabaseMissing('merchants', ['name' => 'Toko Baru']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/AuditServiceTest.php tests/Support/AuditableTraitTest.php tests/Support/AuthAuditTest.php tests/Http/Middleware/TrustProxiesTest.php tests/Services/CrudActionServiceTest.php`
  Expected: FAIL with "Class ... not found" / table missing

- [ ] **Step 3: Implement migration, `AuditService`, `Auditable` trait, `TrustProxies` middleware, fixture model, tambahkan trait ke `Merchant` model, daftarkan 3 listener auth DAN `pushMiddleware(TrustProxies::class)` di `MasterServiceProvider::boot()`, retrofit `CrudActionService::create()`/`update()`/`delete()` (Task 6) membungkus panggilan Eloquent-nya dengan `DB::transaction()`**

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/AuditServiceTest.php tests/Support/AuditableTraitTest.php tests/Support/AuthAuditTest.php tests/Http/Middleware/TrustProxiesTest.php tests/Services/CrudActionServiceTest.php`
  Expected: PASS

- [ ] **Step 5: Add cross-check test: kolom yang dihapus lewat `ColumnOverrideResolver` tidak memengaruhi audit trail**

```php
public function test_column_override_removal_does_not_affect_audit_snapshot(): void
{
    // ColumnOverrideResolver::resolve($base, ['remove' => ['status']]) menghasilkan daftar kolom tanpa 'status'
    // tapi AuditableMerchant::create(['status' => 'active', ...]) tetap mencatat 'status' di snapshot audit_logs
}
```

  Run: `vendor/bin/phpunit tests/Support/AuditableTraitTest.php`
  Expected: PASS (membuktikan Review Focus item: audit trail independen dari resolusi tampilan kolom)

- [ ] **Step 6: Commit**

```bash
git add database/migrations src/Services/AuditService.php src/Support/Auditable.php src/Http/Middleware/TrustProxies.php src/Services/CrudActionService.php src/Core/MasterServiceProvider.php src/Modules/Base/Models/Merchant.php tests/Services/AuditServiceTest.php tests/Support/AuditableTraitTest.php tests/Support/AuthAuditTest.php tests/Http/Middleware/TrustProxiesTest.php tests/Services/CrudActionServiceTest.php tests/Fixtures/AuditableMerchant.php
git commit -m "feat: add audit trail service incl. login/logout/failed-login trail, self-registered TrustProxies, atomic audit writes"
```

---

### Task 11: Sensitive Data Service (Enkripsi & Masking, Termasuk di Audit Trail)

**Files:**
- Create: `src/Services/SensitiveDataService.php`
- Create: `src/Support/Casts/SensitiveCast.php`
- Modify: `src/Support/Auditable.php` (mask field sensitif sebelum snapshot before/after disimpan, baca `$model->sensitiveKeys(): array` kalau method itu ada di model)
- Modify: `src/Http/Livewire/ModuleTable.php` (**celah ditemukan di pass audit keamanan [PDP] — lihat catatan di bawah:** mask kolom sensitif di `$rows` sebelum ditampilkan ke layar, bukan hanya di audit log/export)
- Test: `tests/Services/SensitiveDataServiceTest.php`
- Test: `tests/Support/Casts/SensitiveCastTest.php`
- Test: `tests/Support/AuditableMasksSensitiveDataTest.php`
- Test (modify): `tests/Http/Livewire/ModuleTableTest.php`

**Interfaces:**
- Consumes: `Auditable` (Task 10).
- Produces:
  - `SensitiveDataService::encrypt(string $plain): string`, `decrypt(string $cipher): string` (pakai helper `encrypt()`/`decrypt()` bawaan Laravel, reuse `APP_KEY` — gratis, tanpa dependency baru).
  - `SensitiveDataService::mask(array $attributes, array $sensitiveKeys): array` — tiap key di `$sensitiveKeys` yang ada di `$attributes` diganti string mask tetap `'********'`; key lain tidak disentuh.
  - `SensitiveCast implements \Illuminate\Contracts\Database\Eloquent\CastsAttributes` — `get()` memanggil `SensitiveDataService::decrypt()`, `set()` memanggil `::encrypt()`.
  - Model yang pakai `Auditable` dan mendeklarasikan `protected array $sensitiveKeys` otomatis mendapat snapshot before/after audit yang sudah di-mask untuk key tersebut.
  - **Celah ditemukan: `SensitiveDataService::mask()` sejak awal hanya tersambung ke snapshot audit (di atas) dan `ExportService::streamCsv()` (Task 13) — TIDAK PERNAH ke `ModuleTable`, satu-satunya tampilan list yang benar-benar dipakai user.** Konsekuensinya: kolom yang dideklarasikan modul sebagai sensitif (lewat `sensitiveKeys()` di modelnya) akan tetap tampil PLAINTEXT di layar ke siapa pun yang punya izin lihat-list, walau sudah benar tersamar di audit log dan file export — inkonsistensi PDP yang nyata (data yang "harus di-masking ketika di-get", sesuai permintaan user, bukan cuma "ketika dikirim" lewat export). Retrofit di task ini: `ModuleTable` dapat method privat baru `maskSensitiveRows(array $rows, \CoreBank\Master\Contracts\ModuleContract $module): array` — `$model = $module->baseQuery()->getModel()`; kalau `method_exists($model, 'sensitiveKeys')`, setiap baris di `$rows` dilewatkan `SensitiveDataService::mask($row, $model->sensitiveKeys())`, kalau tidak (modul tanpa kolom sensitif) `$rows` dikembalikan apa adanya tanpa overhead. Dipanggil di TIGA titik yang sama persis dengan titik `$rows` diisi di `ModuleTable` (Task 4) — `mount()`, `nextPage()`, `previousPage()` — tepat SEBELUM `$this->rows = ...` di ketiganya, supaya tidak ada jalur mana pun yang luput (termasuk navigasi halaman, bukan cuma muatan pertama). Tidak menambah method baru ke `ModuleContract` (tidak perlu ripple ke `MerchantModule`/`StubModule`/kelas override lain di Task 15) — murni memakai konvensi `sensitiveKeys()` opsional yang sudah ada di model sejak baris di atas, konsisten dengan cara `Auditable`/`ExportService` membacanya.

- [ ] **Step 1: Write failing tests**

```php
// SensitiveDataServiceTest
public function test_encrypt_decrypt_round_trip(): void { /* decrypt(encrypt('123456789')) === '123456789' */ }
public function test_mask_replaces_only_listed_keys(): void { /* mask(['nik'=>'123','name'=>'Budi'], ['nik']) === ['nik'=>'********','name'=>'Budi'] */ }

// SensitiveCastTest
public function test_cast_encrypts_on_set_and_decrypts_on_get(): void { /* model fixture dgn #[Cast('nik', SensitiveCast::class)] (PHP attribute Laravel 13, argumen ::class tetap konstan), set lalu get round-trip, raw DB value bukan plaintext */ }

// AuditableMasksSensitiveDataTest
public function test_audit_snapshot_masks_sensitive_keys(): void {
    // model deklarasi protected array $sensitiveKeys = ['nik'];
    // create(['nik' => '3171xxxx', 'name' => 'Budi'])
    // assertDatabaseHas('audit_logs', ['after' => json yang mengandung "nik":"********" dan TIDAK mengandung "3171xxxx"])
}

// ModuleTableTest (tambahan — tertutup celah PDP)
public function test_rendered_rows_mask_sensitive_columns(): void {
    // seed 1 merchant dengan kolom nik terisi nilai asli (mis. via model fixture yang mendeklarasikan sensitiveKeys()=['nik'])
    // mount ModuleTable, assertSet('rows', fn ($rows) => $rows[0]['nik'] === '********' && $rows[0]['nik'] !== '3171xxxx-asli')
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/SensitiveDataServiceTest.php tests/Support/Casts/SensitiveCastTest.php tests/Support/AuditableMasksSensitiveDataTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: FAIL with "Class ... not found" / masking test gagal karena `nik` masih plaintext

- [ ] **Step 3: Implement `SensitiveDataService`, `SensitiveCast`, update `Auditable` untuk mask snapshot, DAN retrofit `ModuleTable` untuk mask `$rows` (celah PDP)**

  Tambahkan `maskSensitiveRows()` persis seperti dijelaskan di Interfaces, panggil di `mount()`/`nextPage()`/`previousPage()` tepat sebelum `$this->rows = ...` di masing-masing.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/SensitiveDataServiceTest.php tests/Support/Casts/SensitiveCastTest.php tests/Support/AuditableMasksSensitiveDataTest.php tests/Http/Livewire/ModuleTableTest.php`
  Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Services/SensitiveDataService.php src/Support/Casts/SensitiveCast.php src/Support/Auditable.php src/Http/Livewire/ModuleTable.php tests/Services/SensitiveDataServiceTest.php tests/Support/Casts/SensitiveCastTest.php tests/Support/AuditableMasksSensitiveDataTest.php tests/Http/Livewire/ModuleTableTest.php
git commit -m "feat: encrypt sensitive columns at rest, mask them in audit snapshots, AND in live module listing (PDP)"
```

---

### Task 12: Menu Permission Service & Middleware (Per Bank, Per Role) — + Audit Percobaan Akses Ditolak

**Files:**
- Create: `database/migrations/2026_01_01_000002_create_menu_permissions_table.php`
- Create: `src/Services/MenuPermissionService.php`
- Create: `src/Http/Middleware/CheckModulePermission.php`
- Create: `src/Modules/Exceptions/ModuleAccessDeniedException.php`
- Modify: `src/Core/MasterServiceProvider.php` (HANYA daftarkan alias middleware `module.permission` — binding singleton `BankConfig`/`OverrideLocator` sudah dipindah ke Task 8, lihat catatan di sana; tidak diulang di sini)
- Modify: `src/Http/Middleware/CheckModuleFeatureGate.php` (Task 9 — retrofit: catat audit saat menolak akses. `AuditService`, Task 10, belum ada saat Task 9 dikerjakan, jadi baris audit ini baru ditambahkan di sini, bukan berarti Task 9 salah urutan)
- Modify: `src/Http/Livewire/ModuleTable.php` (Task 4 — tambah pengecekan feature gate + permission di `mount()`, lihat Step 6)
- Modify: `src/Services/CrudActionService.php` (Task 6 — retrofit: tambahkan pengecekan feature gate + permission di level service itu sendiri, lihat Step 7. `Registry::isAccessible()`/`MenuPermissionService::canAccess()` belum ada saat Task 6 dikerjakan, jadi baris ini baru bisa ditambahkan di sini)
- Test: `tests/Services/MenuPermissionServiceTest.php`
- Test: `tests/Http/Middleware/CheckModulePermissionTest.php`
- Test (modify): `tests/Http/Middleware/CheckModuleFeatureGateTest.php` (Task 9 — tambah assert audit)
- Test (modify): `tests/Http/Livewire/ModuleTableTest.php`
- Test (modify): `tests/Services/CrudActionServiceTest.php` (Task 6 — tambah 4 test retrofit, lihat Step 7)

**Interfaces:**
- Consumes: `BankConfig` (Task 1, singleton binding-nya sudah ada sejak Task 8 — lihat catatan di sana), `Registry::isAccessible()`/`FeatureGate` (Task 9) — dipakai di Step 6 untuk mengeraskan `ModuleTable`, DAN di Step 7 untuk mengeraskan `CrudActionService` sendiri. `AuditService::record()` (Task 10) — dipakai di SEMUA titik penolakan akses di bawah.
- Produces:
  - Migration tabel `menu_permissions` (`bank_code` string, `role` string, `module_key` string, `allowed` boolean, unique index `bank_code+role+module_key`).
  - `MenuPermissionService::canAccess(string $bankCode, string $role, string $moduleKey): bool`.
  - `CheckModulePermission::handle($request, \Closure $next, string $moduleKey)` — ambil `bankCode` dari `app(BankConfig::class)->code()` (singleton sudah terikat sejak Task 8), `role` dari `auth()->user()->role`; kalau `!canAccess(...)`, panggil `AuditService::record('access_denied', 'module', $moduleKey, [], ['reason' => 'permission_denied', 'bank_code' => $bankCode, 'role' => $role], auth()->id())` LALU `abort(403)`.
  - `CheckModuleFeatureGate::handle()` (Task 9, diretrofit di sini) — kalau `!isAccessible(...)`, panggil `AuditService::record('access_denied', 'module', $moduleKey, [], ['reason' => 'feature_inactive'], auth()->id())` LALU `abort(403)` — perilaku 403-nya sendiri TIDAK berubah, cuma ditambah satu baris audit sebelum abort.
  - `ModuleAccessDeniedException` — dilempar `ModuleTable::mount()` (Step 6) kalau gagal feature gate atau permission, SETELAH audit yang sama (`access_denied`, reason `feature_inactive`/`permission_denied`) dicatat; dipetakan ke response 403, konsisten dengan `CheckModuleFeatureGate`/`CheckModulePermission` pada request HTTP biasa.
  - `CrudActionService::create()`/`update()`/`delete()` (Task 6, diretrofit di Step 7) — memeriksa `isAccessible()`+`canAccess()` yang SAMA, dengan action/reason yang SAMA (`access_denied`, `feature_inactive`/`permission_denied`), SEBELUM pengecekan `actions()['create'|'update'|'delete']` yang sudah ada sejak Task 6. Ini membuat keempat titik penolakan (2 middleware, `ModuleTable::mount()`, DAN `CrudActionService` sendiri) konsisten — bukan cuma presentation layer yang aman, tapi service layer-nya sendiri juga menolak pemanggil yang tidak berhak, siapa pun/dari jalur mana pun pemanggilnya.
  - Keempat titik penolakan di atas (2 middleware, `ModuleTable::mount()`, `CrudActionService`) memakai action `access_denied` dan `entity_type` `module` yang SAMA, hanya beda `reason` di kolom `after` — supaya satu query `WHERE action = 'access_denied'` di `audit_logs` menangkap semua percobaan akses terlarang, dari jalur mana pun.

- [ ] **Step 1: (Dilewati — sudah selesai di Task 8)**

  `tests/TestCase.php::defineEnvironment()` yang mengisi `master.bank_config_path` ke fixture sudah ditambahkan di Task 8 (dipindah dari rencana semula di sini, karena `OverrideLocator`/`BankConfig` butuh binding itu lebih awal). Tidak ada yang perlu dikerjakan ulang di step ini — `app(BankConfig::class)` di test sudah resolve ke fixture bank `demo` sejak Task 8.

- [ ] **Step 2: Write failing tests**

```php
// MenuPermissionServiceTest
public function test_allows_when_matching_row_exists_and_allowed(): void { /* seed bank_code=bank-a role=admin module_key=merchant allowed=true → true */ }
public function test_denies_when_no_matching_row(): void { /* tanpa seed → false */ }
public function test_role_name_does_not_leak_across_banks(): void {
    // seed HANYA ('bank-a','admin','merchant',true)
    $this->assertTrue($service->canAccess('bank-a', 'admin', 'merchant'));
    $this->assertFalse($service->canAccess('bank-b', 'admin', 'merchant'));
}

// CheckModulePermissionTest
public function test_denies_request_without_permission(): void { /* role tanpa row → 403 */ }
public function test_allows_request_with_permission(): void { /* role dengan row allowed=true → lanjut ke $next */ }
public function test_denied_request_is_audited(): void {
    // role tanpa row → 403, DAN assertDatabaseHas('audit_logs', ['action' => 'access_denied', 'entity_type' => 'module', 'entity_id' => 'merchant'])
    // decode kolom after (json): mengandung 'reason' => 'permission_denied'
}

// CheckModuleFeatureGateTest (Task 9, retrofit)
public function test_denied_request_is_audited(): void {
    // flag belum aktif → 403, DAN assertDatabaseHas('audit_logs', ['action' => 'access_denied', 'entity_type' => 'module', 'entity_id' => 'merchant'])
    // decode kolom after (json): mengandung 'reason' => 'feature_inactive'
}
```

- [ ] **Step 3: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/MenuPermissionServiceTest.php tests/Http/Middleware/CheckModulePermissionTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php`
  Expected: FAIL with "Class ... not found" / table missing / new assertion failing (`test_denied_request_is_audited` di `CheckModuleFeatureGateTest` FAIL dulu karena belum diretrofit)

- [ ] **Step 4: Implement migration, `MenuPermissionService`, `CheckModulePermission` (dengan panggilan audit sebelum abort), daftarkan alias `module.permission`, retrofit `CheckModuleFeatureGate::handle()` (Task 9) menambahkan panggilan audit yang sama sebelum abort-nya**

  (Binding `BankConfig` sudah ada sejak Task 8 — tidak diulang di sini, cukup dipakai lewat `app(BankConfig::class)`.)

- [ ] **Step 5: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/MenuPermissionServiceTest.php tests/Http/Middleware/CheckModulePermissionTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php`
  Expected: PASS (termasuk Review Focus item: `test_role_name_does_not_leak_across_banks`, dan kedua test audit penolakan akses baru)

- [ ] **Step 6: Keraskan `ModuleTable::mount()` dengan feature gate + permission — middleware route tidak melindungi request Livewire berikutnya**

  Middleware route (`module.feature` Task 9, `module.permission` di atas) hanya membungkus request HTTP pertama yang merender halaman. Interaksi Livewire berikutnya (`nextPage`/`previousPage`, dan nanti form/filter/aksi) lewat endpoint internal Livewire (`/livewire/update`), BUKAN lewat route `/modules/{key}` yang dibungkus middleware itu — kalau `ModuleTable` tidak memeriksa ulang sendiri, fitur yang nonaktif atau role tanpa izin tetap bisa terus memuat data lewat komponen yang sudah ter-mount di browser.

  Write failing tests:

```php
public function test_mount_denies_when_feature_inactive_even_though_component_can_be_mounted(): void
{
    // tidak ada baris tenant_feature_flags aktif untuk 'merchant'
    $this->expectException(ModuleAccessDeniedException::class);
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);
}

public function test_mount_denies_when_role_lacks_permission(): void
{
    // tenant_feature_flags active=true TAPI tidak ada baris menu_permissions untuk role ini
    $this->expectException(ModuleAccessDeniedException::class);
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'teller']);
}

public function test_mount_allows_when_both_checks_pass(): void
{
    // seed tenant_feature_flags active=true DAN menu_permissions allowed=true untuk role ini
    Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
        ->assertSet('rows', fn ($rows) => count($rows) > 0);
}

public function test_mount_denial_due_to_inactive_feature_is_audited(): void
{
    // sama seperti test_mount_denies_when_feature_inactive_even_though_component_can_be_mounted,
    // tapi pakai try/catch (bukan expectException) supaya bisa assert setelah exception tertangkap
    try {
        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);
    } catch (ModuleAccessDeniedException) {
    }
    $this->assertDatabaseHas('audit_logs', ['action' => 'access_denied', 'entity_type' => 'module', 'entity_id' => 'merchant']);
    // decode kolom after (json): mengandung 'reason' => 'feature_inactive'
}

public function test_mount_denial_due_to_missing_permission_is_audited(): void
{
    try {
        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'teller']);
    } catch (ModuleAccessDeniedException) {
    }
    $this->assertDatabaseHas('audit_logs', ['action' => 'access_denied', 'entity_type' => 'module', 'entity_id' => 'merchant']);
    // decode kolom after (json): mengandung 'reason' => 'permission_denied'
}
```

  Run: `vendor/bin/phpunit tests/Http/Livewire/ModuleTableTest.php`
  Expected: FAIL (lima test baru di atas, karena `mount()` belum memeriksa apa pun)

  Implement: `ModuleTable::mount()` memanggil `app(Registry::class)->isAccessible($this->moduleKey, app(FeatureGate::class))` DAN `app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, $this->moduleKey)` sebelum memanggil `resolve()` (Task 8 — BUKAN `resolveBase()`, sudah diganti sejak retrofit Task 8)/memuat baris apa pun; gagal salah satu → panggil `AuditService::record('access_denied', 'module', $this->moduleKey, [], ['reason' => 'feature_inactive'|'permission_denied', 'bank_code' => $this->bankCode, 'role' => $this->role], auth()->id())` LALU lempar `ModuleAccessDeniedException`.

  Run: `vendor/bin/phpunit tests/Http/Livewire/ModuleTableTest.php`
  Expected: PASS (termasuk Review Focus item: interaksi Livewire tidak lolos hanya karena request pertama lolos middleware, dan kedua percobaan akses ditolak tercatat di audit trail)

- [ ] **Step 7: Keraskan `CrudActionService` (Task 6) sendiri — defense in depth, bukan cuma presentation layer**

  Middleware (Task 9, di atas) dan `ModuleTable::mount()` (Step 6) menolak akses SEBELUM request sampai ke `CrudActionService` — tapi itu benar HANYA untuk jalur UI yang ada sekarang. `CrudActionService` sendiri, kalau dipanggil dari jalur lain (command artisan, queued job di plan nanti, komponen Livewire lain, endpoint baru), tidak tahu apa pun soal otorisasi — ia cuma mengecek `actions()['create'|'update'|'delete']` (apakah JENIS aksi ini diizinkan untuk modul ini), bukan APAKAH PEMANGGILNYA berhak. `$bankCode`/`$role` sudah diterima sejak Task 6 justru untuk ini.

  Write failing tests:

```php
public function test_create_throws_when_feature_inactive_even_called_directly(): void
{
    // tidak ada baris tenant_feature_flags aktif untuk 'merchant' — TIDAK lewat middleware/mount sama sekali, panggil service-nya langsung
    $this->expectException(ModuleAccessDeniedException::class);
    (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
}

public function test_create_throws_when_role_lacks_permission_even_called_directly(): void
{
    // tenant_feature_flags active=true TAPI tidak ada baris menu_permissions untuk role 'teller'
    $this->expectException(ModuleAccessDeniedException::class);
    (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'teller');
}

public function test_direct_call_denial_is_audited(): void
{
    try {
        (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
    } catch (ModuleAccessDeniedException) {
    }
    $this->assertDatabaseHas('audit_logs', ['action' => 'access_denied', 'entity_type' => 'module', 'entity_id' => 'merchant']);
    $this->assertDatabaseMissing('merchants', ['name' => 'Toko Baru']); // tidak sempat tertulis
}

public function test_create_still_succeeds_when_both_checks_pass(): void
{
    // seed tenant_feature_flags active=true DAN menu_permissions allowed=true untuk bankCode=demo, role=admin
    // regression check: test_create_persists_a_new_row dari Task 6 harus tetap lolos dalam kondisi ini
    $model = (new CrudActionService())->create(new MerchantModule(), ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
    $this->assertSame('Toko Baru', $model->name);
}
```

  Run: `vendor/bin/phpunit tests/Services/CrudActionServiceTest.php`
  Expected: FAIL (empat test baru di atas; test lama dari Task 6 ikut FAIL juga kalau bank `demo`/role `admin` belum di-seed feature+permission-nya di test harness — tambahkan seed itu di `setUp()` supaya test lama dari Task 6 tetap hijau)

  Implement: di AWAL `create()`/`update()`/`delete()`, SEBELUM pengecekan `actions()[...]` yang sudah ada — kalau `!app(Registry::class)->isAccessible($module->key(), app(FeatureGate::class))` ATAU `!app(MenuPermissionService::class)->canAccess($bankCode, $role, $module->key())`: panggil `AuditService::record('access_denied', 'module', $module->key(), [], ['reason' => 'feature_inactive'|'permission_denied', 'bank_code' => $bankCode, 'role' => $role], auth()->id())` LALU lempar `ModuleAccessDeniedException` — TIDAK melanjutkan ke whitelist/validasi/penulisan apa pun.

  Run: `vendor/bin/phpunit tests/Services/CrudActionServiceTest.php`
  Expected: PASS (termasuk test lama Task 6 yang sudah di-seed ulang, dan keempat test retrofit baru)

- [ ] **Step 8: Commit**

```bash
git add database/migrations src/Services/MenuPermissionService.php src/Http/Middleware/CheckModulePermission.php src/Http/Middleware/CheckModuleFeatureGate.php src/Services/CrudActionService.php src/Modules/Exceptions/ModuleAccessDeniedException.php src/Core/MasterServiceProvider.php src/Http/Livewire/ModuleTable.php tests/Services/MenuPermissionServiceTest.php tests/Http/Middleware/CheckModulePermissionTest.php tests/Http/Middleware/CheckModuleFeatureGateTest.php tests/Http/Livewire/ModuleTableTest.php tests/Services/CrudActionServiceTest.php
git commit -m "feat: add per-bank per-role menu permission check, audit all denied access attempts across middleware/mount/service layer, harden CrudActionService itself"
```

---

### Task 13: Export & Import — Global, Masked, Audited, Chunked, Streamed

Baik baca (export) maupun tulis (import) bekerja lewat stream PHP (`resource`), BUKAN string CSV utuh di memori — di tabel yang tumbuh 800rb–1 juta baris/hari, membangun satu string berisi jutaan baris sebelum dikembalikan/diterima akan membebani memori proses app server secara signifikan, terlepas dari `chunkById` di sisi baca DB-nya (lihat Global Constraints).

**Files:**
- Create: `src/Services/ExportService.php`
- Create: `src/Services/ImportService.php`
- Test: `tests/Services/ExportServiceTest.php`
- Test: `tests/Services/ImportServiceTest.php`

**Interfaces:**
- Consumes: `ModuleContract::columns()`/`baseQuery()`/`actions()` (Task 2/4), `SensitiveDataService::mask()` (Task 11), `AuditService::record()` (Task 10), `CrudActionService::create()` (Task 6), model's `sensitiveKeys()` (konvensi Task 11).
- Produces:
  - `ExportService::streamCsv(ModuleContract $module, $output): void` — `$output` resource stream (`fopen()`; `php://temp` di test, stream respons HTTP nanti di plan Livewire-UI). Melempar `ActionNotEnabledException` kalau `$module->actions()['export']` false, SEBELUM menulis apa pun ke `$output`; mengambil baris lewat `baseQuery()->chunkById(500, ...)` (BUKAN `->get()` sekaligus — proses batch di belakang layar, bukan list interaktif, jadi memakai chunking, bukan `CursorPaginator`, lihat Global Constraints), kolom dari `columns()`, memasker kolom yang ada di `sensitiveKeys()` model lewat `SensitiveDataService::mask()`, lalu menulis tiap baris LANGSUNG ke `$output` lewat `fputcsv()` per baris per chunk — tidak pernah mengumpulkan seluruh baris jadi satu string/array di memori. Setelah semua chunk selesai, panggil `AuditService::record('exported', $module->key(), 0, ['row_count' => $n], [], $actor)` — mencatat metadata ekspor (jumlah baris, waktu, pelaku), bukan isi filenya. Karena `baseQuery()` adalah query Eloquent (bukan `DB::table()` mentah), baris yang sudah soft-deleted (Task 4/6) otomatis tidak ikut ter-chunk/ter-export — global scope `SoftDeletes` berlaku juga di `chunkById()`, tidak perlu exclusion manual apa pun di `ExportService`.
  - `ImportService::importFromStream(ModuleContract $module, $input, string $bankCode, string $role): array{imported:int,skipped:int}` — `$input` resource stream (`fopen()` ke file upload, BUKAN string CSV utuh — alasan sama dengan `streamCsv()`). Melempar `ActionNotEnabledException` kalau `actions()['import']` false; membaca tiap baris lewat `fgetcsv($input)` satu per satu lalu memanggil `CrudActionService::create($module, $row, $bankCode, $role)` (Task 6, sudah menerima `$bankCode`/`$role` sejak Task 6, sudah benar-benar memeriksanya sejak retrofit Task 12) per baris; baris yang gagal validasi (`ModuleValidationException` dari Task 6) dihitung di `skipped`, tidak menghentikan baris berikutnya — TAPI kalau baris PERTAMA gagal karena `ModuleAccessDeniedException` (bank/role tidak berhak sama sekali), itu BUKAN soal satu baris data yang tidak valid, jadi dibiarkan menyebar sebagai exception (menghentikan seluruh import), bukan dihitung di `skipped` satu per satu — tidak masuk akal mengulang pengecekan akses yang sama ribuan kali untuk hasil yang sudah pasti sama.

- [ ] **Step 1: Write failing tests**

```php
// ExportServiceTest
public function test_export_masks_sensitive_columns_in_csv(): void {
    // model dgn sensitiveKeys=['nik'], 1 baris berisi nik asli
    // $stream = fopen('php://temp', 'w+'); (new ExportService())->streamCsv($module, $stream); rewind($stream);
    // stream_get_contents($stream) TIDAK mengandung nilai nik asli, mengandung '********' di posisinya
}
public function test_export_throws_when_action_disabled(): void { /* actions()['export']=false → ActionNotEnabledException, sebelum menulis apa pun ke $stream */ }
public function test_export_writes_audit_log_entry(): void { /* assertDatabaseHas('audit_logs', ['action' => 'exported', ...]) */ }
public function test_export_includes_rows_across_multiple_chunks(): void {
    // seed 1200 baris, chunk size 500 (3 chunk) → isi $stream berisi tepat 1200 baris data, tidak ada yang hilang/duplikat di batas chunk
}

// ImportServiceTest — seed tenant_feature_flags active=true & menu_permissions allowed=true untuk bankCode='demo', role='admin' di setUp(), supaya CrudActionService (Task 6, diretrofit Task 12) tidak menolak baris-baris di bawah
public function test_import_creates_rows_via_crud_action_service(): void {
    // $stream = fopen('php://temp', 'w+'); fwrite($stream, "name,status\nToko Baru,active\n"); rewind($stream);
    // (new ImportService())->importFromStream($module, $stream, 'demo', 'admin') → imported=1, row baru ada di tabel merchants
}
public function test_import_skips_invalid_rows_without_aborting(): void { /* 1 baris valid + 1 baris tanpa field wajib di stream, importFromStream($module, $stream, 'demo', 'admin') → imported=1, skipped=1 */ }
public function test_import_throws_when_action_disabled(): void { /* actions()['import']=false → ActionNotEnabledException */ }
public function test_import_aborts_entirely_when_bank_role_not_permitted(): void {
    // role='teller' TIDAK diizinkan di menu_permissions, stream berisi 3 baris valid
    // importFromStream($module, $stream, 'demo', 'teller') → ModuleAccessDeniedException menyebar (bukan imported=0,skipped=3)
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/ExportServiceTest.php tests/Services/ImportServiceTest.php`
  Expected: FAIL with "Class ... not found"

- [ ] **Step 3: Implement `ExportService` dan `ImportService`**

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/ExportServiceTest.php tests/Services/ImportServiceTest.php`
  Expected: PASS (termasuk Review Focus item: masking tetap berlaku di file export, bukan cuma di audit trail)

- [ ] **Step 5: Commit**

```bash
git add src/Services/ExportService.php src/Services/ImportService.php tests/Services/ExportServiceTest.php tests/Services/ImportServiceTest.php
git commit -m "feat: add shared export/import service with masking, chunked reads, and audit logging"
```

---

### Task 14: Mekanisme Aksi Custom — Plumbing Global, Handler Khas Modul

**Files:**
- Create: `src/Services/CustomActionService.php`
- Create: `src/Modules/Exceptions/CustomActionNotAllowedException.php`
- Create: `src/Modules/Exceptions/CustomActionNotFoundException.php`
- Modify: `src/Modules/Base/MerchantModule.php` (tambah satu contoh aksi custom: `reset_status` → ubah kolom `status` jadi `'inactive'`)
- Test: `tests/Services/CustomActionServiceTest.php`

**Interfaces:**
- Consumes: `ModuleContract::customActions()` (Task 2), `MenuPermissionService::canAccess()` (Task 12), `AuditService::record()` (Task 10), `CrudActionService::update()` (Task 6, diretrofit Task 12).
- Produces:
  - `MerchantModule::customActions()` → `['reset_status' => ['label' => 'Reset Status', 'permission' => 'merchant.reset_status', 'handler' => function (int|string $id, string $bankCode, string $role): void { app(CrudActionService::class)->update($this, $id, ['status' => 'inactive'], $bankCode, $role); }]]` — handler memanggil `CrudActionService::update()` (Task 6), BUKAN menulis langsung ke model (`$model->update(...)`), supaya "`CrudActionService` adalah satu-satunya jalur tulis yang sah" tetap berlaku untuk aksi custom juga, bukan cuma CRUD standar. `$this` di dalam closure merujuk ke instance `MerchantModule` (closure dideklarasikan di dalam method instance, bukan static).
  - **Catatan penting soal permission ganda**: supaya `reset_status` benar-benar jalan, bank harus memberi DUA baris di `menu_permissions` untuk role itu: permission aksi custom-nya sendiri (`merchant.reset_status`, dicek `CustomActionService` di bawah) DAN permission modul dasarnya (`merchant`, dicek `CrudActionService::update()` di baliknya lewat retrofit Task 12). Ini BUKAN bug — aksi custom ini pada dasarnya tetap sebuah UPDATE ke entity merchant, jadi secara sengaja perlu kedua izin itu sebagai lapisan berlapis, bukan cuma permission aksi custom-nya saja. Role yang cuma dikasih `merchant.reset_status` tanpa `merchant` akan tetap ditolak (`ModuleAccessDeniedException` dari `CrudActionService`, BUKAN `CustomActionNotAllowedException` dari `CustomActionService` — beda exception, beda tahap).
  - `CustomActionService::run(ModuleContract $module, string $actionKey, int|string $entityId, string $bankCode, string $role): mixed` — ambil definisi dari `$module->customActions()[$actionKey]` (lempar `CustomActionNotFoundException` kalau key tak dikenal); cek `MenuPermissionService::canAccess($bankCode, $role, $definition['permission'])` (lempar `CustomActionNotAllowedException` kalau tidak diizinkan, TANPA menjalankan `handler`); jalankan `$definition['handler']($entityId, $bankCode, $role)`; lalu `AuditService::record('custom:'.$actionKey, $module->key(), $entityId, [], [], $actor)` — jalur permission-check dan audit ini SAMA untuk setiap aksi custom di modul mana pun, bukan ditulis ulang per aksi.

- [ ] **Step 1: Write failing tests**

```php
public function test_run_executes_handler_and_audits_when_permitted(): void {
    // seed tenant_feature_flags: module_key=merchant, active=true (CrudActionService::update() di balik handler memeriksa ini juga)
    // seed menu_permissions: (bank-a, admin, merchant.reset_status, allowed=true) DAN (bank-a, admin, merchant, allowed=true) — DUA baris, lihat catatan permission ganda di Interfaces
    // CustomActionService::run($module, 'reset_status', $id, 'bank-a', 'admin')
    // → status jadi 'inactive' DAN ada row audit_logs action='custom:reset_status'
}

public function test_run_throws_and_does_not_execute_handler_when_not_permitted(): void {
    // tanpa seed permission apa pun
    $this->expectException(CustomActionNotAllowedException::class);
    (new CustomActionService())->run($module, 'reset_status', $id, 'bank-a', 'admin');
    // assert status TETAP 'active' (handler tidak sempat jalan) dan TIDAK ada row audit baru
}

public function test_run_throws_when_action_key_unknown(): void {
    $this->expectException(CustomActionNotFoundException::class);
    (new CustomActionService())->run($module, 'does-not-exist', $id, 'bank-a', 'admin');
}

public function test_run_throws_when_custom_permission_granted_but_base_module_permission_missing(): void {
    // seed tenant_feature_flags: merchant, active=true
    // seed menu_permissions HANYA (bank-a, admin, merchant.reset_status, allowed=true) — TANPA baris 'merchant'
    // CustomActionService::run() lolos pengecekannya sendiri, TAPI handler internal (CrudActionService::update()) melempar ModuleAccessDeniedException
    $this->expectException(ModuleAccessDeniedException::class);
    (new CustomActionService())->run($module, 'reset_status', $id, 'bank-a', 'admin');
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/Services/CustomActionServiceTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Services\CustomActionService\" not found"

- [ ] **Step 3: Implement `CustomActionService`, kedua exception, isi `MerchantModule::customActions()`**

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/Services/CustomActionServiceTest.php`
  Expected: PASS (termasuk Review Focus item: aksi custom lewat jalur permission+audit yang sama dengan aksi standar)

- [ ] **Step 5: Commit**

```bash
git add src/Services/CustomActionService.php src/Modules/Exceptions/CustomActionNotAllowedException.php src/Modules/Exceptions/CustomActionNotFoundException.php src/Modules/Base/MerchantModule.php tests/Services/CustomActionServiceTest.php
git commit -m "feat: add shared custom action mechanism with permission check and audit"
```

---

### Task 15: Contract Test Harness (Pembuktian Integrasi)

**Files:**
- Create: `tests/contract/ModuleContractTestCase.php`
- Create: `tests/contract/MerchantModuleContractTest.php`

**Interfaces:**
- Consumes: semua dari Task 2–14 (`Registry`, `CursorPaginator`, `ModuleTable`, `MerchantModule`, resolver-resolver, katalog field/filter, `CrudActionService`, `ExportService`/`ImportService`, `CustomActionService`, `FeatureGate`, `CheckModuleFeatureGate`, `CheckModulePermission`).
- Produces: `ModuleContractTestCase` — base class abstrak dengan helper assertion (`assertImplementsModuleContract(string $class)`, `assertColumnsAreOrdered(array $columns, array $expectedKeys)`) yang nantinya dipakai ulang oleh test kontrak di repo `banks-internal`/`bank-<kode>` pada plan-plan berikutnya (CI test kontrak, lihat Build & Versioning di spec).

- [ ] **Step 1: Write failing test**

```php
// MerchantModuleContractTest extends ModuleContractTestCase
public function test_base_merchant_module_satisfies_contract(): void {
    $this->assertImplementsModuleContract(MerchantModule::class);
}

public function test_column_overridden_resolution_still_satisfies_contract(): void {
    $resolved = (new ColumnOverrideResolver())->resolve((new MerchantModule())->columns(), ['remove' => ['status']]);
    $this->assertColumnsAreOrdered($resolved, ['mid', 'name', 'created_at']);
}

public function test_full_override_resolution_still_satisfies_contract(): void {
    $resolved = (new FullOverrideResolver())->resolve('merchant', ValidFullOverrideMerchantModule::class);
    $this->assertImplementsModuleContract($resolved::class);
}

public function test_declared_filters_resolve_to_known_appliers(): void {
    foreach ((new MerchantModule())->filters() as $filter) {
        (new FilterTypeRegistry())->applierFor($filter['type']); // tidak melempar exception
    }
    $this->addToAssertionCount(1);
}

public function test_standard_actions_and_export_work_end_to_end_with_masking(): void {
    // seed 1 merchant dengan nik sensitif, export via ExportService, assert CSV tidak mengandung nik asli
}

public function test_custom_action_still_requires_permission_like_standard_actions(): void {
    // tanpa permission → CustomActionNotAllowedException, sama seperti CheckModulePermission pada aksi standar
}

public function test_module_table_lists_rows_via_cursor_without_offset(): void {
    // seed lebih dari 25 merchants; seed tenant_feature_flags+menu_permissions supaya mount() lolos
    // Livewire::test(ModuleTable::class, ['moduleKey'=>'merchant','bankCode'=>'demo','role'=>'admin'])->call('nextPage')
    // assert $rows halaman kedua TIDAK beririsan dengan $rows halaman pertama (GANTI, bukan menumpuk jadi "semua baris termuat"),
    // dan rendered HTML tidak mengandung '<form'
}

public function test_crud_action_service_rejects_undeclared_fields_and_invalid_input_end_to_end(): void {
    // field asing dibuang, field wajib kosong → ModuleValidationException, konsisten dengan Task 6
}

public function test_end_to_end_request_allowed_when_feature_active_and_permitted(): void {
    // seed tenant_feature_flags active=true + menu_permissions allowed=true
    $this->get('/modules/merchant')->assertOk();
}

public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void {
    // seed menu_permissions allowed=true TAPI tenant_feature_flags active=false (atau tidak ada)
    $this->get('/modules/merchant')->assertForbidden();
}
```

- [ ] **Step 2: Run test to verify it fails**

  Run: `vendor/bin/phpunit tests/contract/MerchantModuleContractTest.php`
  Expected: FAIL with "Class \"CoreBank\Master\Tests\Contract\ModuleContractTestCase\" not found"

- [ ] **Step 3: Implement `ModuleContractTestCase`**

  Berisi helper assertion di atas (memakai `ReflectionClass`/`class_implements` untuk `assertImplementsModuleContract`, dan perbandingan `array_column($columns,'key')` untuk `assertColumnsAreOrdered`) — tidak ada kode produksi baru di task ini, murni infrastruktur test yang merangkai Task 2–14.

- [ ] **Step 4: Run test to verify it passes**

  Run: `vendor/bin/phpunit tests/contract/MerchantModuleContractTest.php`
  Expected: PASS

- [ ] **Step 5: Run full suite to confirm no regressions**

  Run: `vendor/bin/phpunit`
  Expected: PASS (semua test Task 1–15)

- [ ] **Step 6: Commit**

```bash
git add tests/contract
git commit -m "test: add reusable module contract test harness and end-to-end proof"
```

### Task 16: Enforce Single Active Session per Akun ("Auto-Kick")

**Celah ditemukan di pass audit keamanan (user: "auto kick user if already online 1 user in same account").** Tidak ada mekanisme apa pun di Plan 1 (atau plan mana pun yang sudah dibuat) yang mencegah satu akun login bersamaan dari dua sesi/perangkat berbeda. Task ini menutup celah itu, dibatasi SEPENUHNYA pada sisi "enforcement" (menolak sesi yang sudah digantikan di setiap request berikutnya) — bukan sisi "origination" (mengizinkan/memproses login itu sendiri), yang tetap milik alur login di plan Portal-Provisioning (lihat Global Constraints: login sendiri sengaja di luar scope MASTER). Task ini TIDAK bertentangan dengan batasan itu karena tidak menyentuh alur login — cukup "menumpang" di event `Illuminate\Auth\Events\Login` bawaan Laravel yang SUDAH didengarkan Task 10 untuk audit trail, apa pun bentuk controller/alur login yang nanti dibangun Portal-Provisioning (self-contained, tidak perlu koordinasi lintas plan).

**Files:**
- Create: `database/migrations/2026_01_01_000004_create_active_sessions_table.php`
- Create: `src/Services/SessionGuardService.php`
- Create: `src/Http/Middleware/EnforceSingleSession.php`
- Modify: `src/Core/MasterServiceProvider.php` (retrofit: tambah listener `Login` memanggil `SessionGuardService::claim()`; daftarkan `EnforceSingleSession` ke stack middleware global lewat `pushMiddleware()`, pola sama dengan `TrustProxies` Task 10)
- Test: `tests/Services/SessionGuardServiceTest.php`
- Test: `tests/Http/Middleware/EnforceSingleSessionTest.php`
- Test (modify): `tests/Support/AuthAuditTest.php` (tambah assertion: login mengisi `active_sessions`)

**Interfaces:**
- Consumes: `BankConfig::code()` (Task 8, singleton sudah terikat), event `Illuminate\Auth\Events\Login` bawaan Laravel (listener-nya sudah ada sejak Task 10, diretrofit di sini), `AuditService::record()` (Task 10).
- Produces:
  - Migration tabel `active_sessions` (`user_id` unsignedBigInteger, `bank_code` string, `token` string, timestamps; unique index `user_id+bank_code` — kolom `bank_code` tetap disertakan walau satu VM hanya melayani satu bank, Arsitektur MASTER, Global Constraints — konsisten dengan pola `menu_permissions` Task 12 yang juga tetap menyertakan `bank_code` di posisi yang sama).
  - `SessionGuardService::claim(string $bankCode, int|string $userId): string` — generate token acak (`Str::random(40)`), `upsert()`/`updateOrInsert()` ke `active_sessions` (menimpa token lama kalau sudah ada baris untuk user+bank itu — inilah mekanisme "kick"-nya: begitu token baru ditulis, token lama di sesi manapun yang masih menyimpannya otomatis tidak cocok lagi), **lalu SIMPAN token itu ke sesi request yang sedang berjalan** (`session(['master.active_session_token' => $token])`) supaya sesi milik user yang baru saja login sendiri tetap valid. Mengembalikan token untuk keperluan test.
  - `SessionGuardService::isCurrent(string $bankCode, int|string $userId, ?string $sessionToken): bool` — `true` hanya kalau `$sessionToken` tidak null DAN persis sama dengan nilai `token` yang tersimpan di `active_sessions` untuk `user_id`+`bank_code` itu; `false` kalau baris tidak ada sama sekali (fail-closed — sengaja, bukan default aman yang "mengizinkan").
  - **Keputusan desain penting — kenapa BUKAN membandingkan `$request->session()->getId()` langsung**: alur login (dibangun nanti di Portal-Provisioning, di luar kendali MASTER) lazimnya memanggil `$request->session()->regenerate()` setelah `Auth::login()` sukses (pencegahan session fixation, praktik standar Laravel) — kalau token "benar" diambil dari ID sesi pada SAAT event `Login` menyala (sebelum `regenerate()` sempat jalan), lalu ID sesi berubah sesaat kemudian, user yang BARU SAJA login sah akan langsung ter-"kick" oleh sesinya sendiri di request berikutnya (false-positive). Menyimpan token acak sebagai NILAI di dalam payload sesi (bukan sebagai ID sesi itu sendiri) kebal terhadap hal ini — `regenerate()` bawaan Laravel mengganti ID sesi tapi tetap mempertahankan ISI/payload sesi yang sudah ada secara default, jadi `session('master.active_session_token')` tetap terbaca sama di request manapun sesudahnya, terlepas dari kapan persis `regenerate()` dipanggil relatif terhadap event `Login`.
  - `EnforceSingleSession::handle($request, \Closure $next)` — kalau `!auth()->check()`, langsung `$next($request)` tanpa pemeriksaan apa pun (tamu/belum login, tidak ada yang perlu ditegakkan). Kalau sudah login: ambil `$bankCode = app(BankConfig::class)->code()`, `$userId = auth()->id()`, `$token = $request->session()->get('master.active_session_token')`; kalau `!app(SessionGuardService::class)->isCurrent($bankCode, $userId, $token)`: panggil `AuditService::record('session_kicked', 'auth', $userId, [], ['bank_code' => $bankCode, 'reason' => 'superseded_by_newer_login'], (string) $userId)`, lalu `Auth::guard()->logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`, lalu `abort(419, 'Sesi Anda telah berakhir karena akun ini login di sesi/perangkat lain.')` — kode 419 (konvensi umum "session expired", dibedakan dari 403 permission/feature-gate di Task 9/12 supaya sisi klien/Portal-Provisioning nanti bisa membedakan "akses ditolak" dari "sesi digantikan" dan menampilkan pesan yang sesuai). Selain itu, lanjut `$next($request)` seperti biasa.
  - `MasterServiceProvider::boot()` (retrofit) — listener `Login` yang sudah ada sejak Task 10 ditambah SATU baris SETELAH `AuditService::record('login', ...)` yang sudah ada: `app(SessionGuardService::class)->claim(app(BankConfig::class)->code(), $event->user->getAuthIdentifier());` — tidak mengubah baris audit yang sudah ada, murni menambah efek samping baru ke listener yang sama. `MasterServiceProvider::boot()` juga memanggil `$this->app[\Illuminate\Contracts\Http\Kernel::class]->pushMiddleware(EnforceSingleSession::class);` — pola & alasan sama persis dengan `TrustProxies` (Task 10): package mendaftarkan sendiri middleware globalnya, aplikasi bank tidak perlu mengedit Kernel-nya sendiri. Ditambahkan ke AKHIR stack (bukan awal, berbeda dari `TrustProxies` yang perlu jalan seawal mungkin demi `request()->ip()` akurat) — `EnforceSingleSession` justru BUTUH middleware sesi/auth bawaan Laravel (`StartSession` dkk, bagian dari grup `web`) sudah jalan lebih dulu supaya `$request->session()` dan `auth()->check()` sudah siap dipakai; menambahkannya di akhir stack global memastikan urutan ini tanpa perlu mengatur prioritas middleware secara eksplisit.
  - Asumsi yang diwarisi dari arsitektur yang sudah ada (bukan asumsi baru): auth berbasis sesi/cookie, bukan token API stateless — konsisten dengan Global Constraints ("Tidak ada `<form>` POST tradisional...CSRF tetap berjalan lewat sesi Laravel yang dipakai Livewire").

- [ ] **Step 1: Write failing tests**

```php
// SessionGuardServiceTest
public function test_claim_then_is_current_returns_true_for_same_token(): void
{
    $token = app(SessionGuardService::class)->claim('bank-a', 1);
    $this->assertTrue(app(SessionGuardService::class)->isCurrent('bank-a', 1, $token));
}

public function test_second_claim_invalidates_first_token(): void
{
    $firstToken = app(SessionGuardService::class)->claim('bank-a', 1);
    $secondToken = app(SessionGuardService::class)->claim('bank-a', 1);

    $this->assertNotSame($firstToken, $secondToken);
    $this->assertFalse(app(SessionGuardService::class)->isCurrent('bank-a', 1, $firstToken));
    $this->assertTrue(app(SessionGuardService::class)->isCurrent('bank-a', 1, $secondToken));
}

public function test_is_current_fails_closed_when_no_row_exists(): void
{
    $this->assertFalse(app(SessionGuardService::class)->isCurrent('bank-a', 999, 'token-acak-apa-saja'));
}

// EnforceSingleSessionTest
public function test_guest_request_passes_through_untouched(): void
{
    // tanpa Auth::login() apa pun
    $response = $this->get('/modules/merchant'); // route test dari Task 9, middleware EnforceSingleSession terpasang global
    $response->assertStatus(403); // tetap kena module.feature (flag belum aktif), BUKAN 419 — pembuktian EnforceSingleSession tidak ikut campur untuk guest
}

public function test_authenticated_request_with_current_token_passes(): void
{
    $user = /* seed 1 user */;
    $this->actingAs($user);
    app(SessionGuardService::class)->claim('demo', $user->id);
    session(['master.active_session_token' => app(SessionGuardService::class)->claim('demo', $user->id)]);
    // request apa pun yang sudah lolos middleware lain seharusnya tidak di-abort 419
}

public function test_stale_session_token_is_logged_out_and_aborted(): void
{
    $user = /* seed 1 user */;
    $this->actingAs($user);
    session(['master.active_session_token' => 'token-lama']);
    app(SessionGuardService::class)->claim('demo', $user->id); // generate token BARU, "token-lama" tidak lagi cocok

    $response = $this->get('/modules/merchant');

    $response->assertStatus(419);
    $this->assertDatabaseHas('audit_logs', ['action' => 'session_kicked', 'entity_id' => $user->id]);
    $this->assertGuest();
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Services/SessionGuardServiceTest.php tests/Http/Middleware/EnforceSingleSessionTest.php`
Expected: FAIL with "Class not found"

- [ ] **Step 3: Implement migration, `SessionGuardService`, `EnforceSingleSession`, retrofit listener `Login` & daftarkan middleware global**

Ikuti signature dan perilaku di Interfaces persis — termasuk urutan `isCurrent()` dicek SEBELUM `claim()` di test `test_stale_session_token_is_logged_out_and_aborted` (claim baru menggantikan token lama, token lama yang sudah disimpan di sesi test jadi stale).

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Services/SessionGuardServiceTest.php tests/Http/Middleware/EnforceSingleSessionTest.php tests/Support/AuthAuditTest.php`
Expected: PASS

- [ ] **Step 5: Run full suite to confirm no regressions**

Run: `vendor/bin/phpunit`
Expected: PASS (semua test Task 1–16)

- [ ] **Step 6: Commit**

```bash
git add database/migrations src/Services/SessionGuardService.php src/Http/Middleware/EnforceSingleSession.php src/Core/MasterServiceProvider.php tests/Services/SessionGuardServiceTest.php tests/Http/Middleware/EnforceSingleSessionTest.php tests/Support/AuthAuditTest.php
git commit -m "feat: enforce single active session per account (auto-kick on newer login elsewhere)"
```
