# Modul Bisnis Kedua MASTER + Wiring Livewire Form/Filter/Custom Action

**Status:** Draft, menunggu persetujuan pemilik produk sebelum masuk ke `superpowers:writing-plans`.

**Repo yang disentuh:** `webcore-style` (`core-bank/master`) saja. Tidak menyentuh `portal-provisioning`.

## Berangkat dari

Plan 1 (`2026-12-14-master-core-kontrak-modul.md`) membangun kontrak modul (`ModuleContract` dan pecahannya: `ColumnDefinitionContract`, `ModuleQueryContract`, `ModuleSlotContract`, `ModuleFormContract`, `ModuleFilterContract`, `ModuleActionsContract`) dan satu contoh modul (`MerchantModule`), tapi Global Constraints-nya sendiri secara eksplisit menunda:

> "komponen Livewire untuk form create/edit, filter bar, dan tombol export/import/aksi custom... menyambungkan form/filter/aksi ke Livewire sekarang berisiko menebak pola generik dari satu modul contoh saja; itu dibangun sekali di plan berikutnya, setelah ada modul bisnis kedua."

Recon untuk plan ini menemukan gap-nya lebih besar dari sekadar "form/filter/aksi belum ada":

- `ModuleTable` (satu-satunya komponen Livewire yang ada) hanya me-render list + cursor pagination. `CrudActionService`, `CustomActionService`, `FilterTypeRegistry` sudah lengkap dan ditest sendiri-sendiri, tapi **tidak dipanggil dari UI mana pun** — hanya dari test dan dari closure `customActions()` milik `MerchantModule` sendiri.
- Tidak ada route produksi `/modules/{key}` sama sekali. Komentar di `TestCase::defineRoutes()` (Task 9) menyebut ini eksplisit: *"package master SENGAJA tidak mendaftarkan route produksi... wiring Livewire penuh ke routing ditunda ke plan berikutnya."* Tanpa route nyata, form/filter/aksi yang mau dibangun tidak bisa dijangkau pengguna sama sekali.
- `resources/views/fields/{text,select,date,toggle}.blade.php` sudah ada (field partial per `type` di `formFields()`), tapi belum pernah di-`@include` dari mana pun.

Project lama (`core-bank`, `app/Modules/Sources/MASTER/`) dipakai hanya untuk mencari bentuk bisnis nyata buat modul kedua, bukan untuk ditiru gaya kodenya (raw SQL, kolom disingkat) — `MerchantModule` sendiri sudah membuktikan MASTER punya konvensi sendiri yang lebih bersih.

## Intent & Kenapa

Modul kedua ini BUKAN sekadar menambah tabel bisnis lain. Tujuannya membuktikan (dan kalau terbukti tidak generik, memperbaiki) bahwa kontrak modul Plan 1 benar-benar berlaku umum — dengan cara benar-benar membangun, untuk pertama kalinya, tiga potongan UI yang sengaja ditunda: form create/edit, filter bar, dan tombol aksi custom, lalu menyambungkannya ke route produksi supaya bisa benar-benar dipakai.

Modul yang dipilih: **Device** (perangkat EDC), berdasarkan `DeviceRef.php` di project lama — join ke tabel brand (lookup) dan merchant (lintas-modul), kebutuhan filter dropdown (brand), dan satu custom action nyata: **Unlink Device**. Grounding untuk custom action ini bukan tebakan — project lama punya tabel referensi `ReasonUnlinkDeviceRef`, bukti bahwa "unlink device" adalah alur bisnis nyata, bukan sekadar contoh buatan.

## Goals

- Modul `DeviceModule` yang mengimplementasikan `ModuleContract` penuh: `columns()`, `baseQuery()` (dengan join/eager-load ke brand dan ke `Merchant` — model yang sudah ada, lintas modul), `formFields()`, `filters()`, `actions()`, `customActions()`.
- Tiga komponen Livewire baru, masing-masing tanggung jawab tunggal, berkomunikasi dengan `ModuleTable` lewat event Livewire (`dispatch()`/`#[On]`) — sesuai pilihan yang sudah disetujui:
  - `ModuleForm` — create/edit, memanggil `CrudActionService`, menampilkan error validasi dari `ModuleValidationException`.
  - `ModuleFilterBar` — merender filter dari `filters()` (pakai field partial yang sudah ada), memicu `ModuleTable` memfilter lewat `FilterTypeRegistry`.
  - Tombol aksi custom per baris, dirender di dalam `ModuleTable` sendiri (bukan komponen terpisah — lihat Pendekatan), memanggil `CustomActionService`.
- `ModuleTable` disambungkan ke tiga hal di atas: menerapkan filter aktif ke `baseQuery()` sebelum paginate, listener refresh setelah create/update/delete/custom action, tombol create + dropdown aksi per baris (hanya menampilkan aksi yang permission-nya dimiliki role saat ini — defense in depth, konsisten dengan pola Task 12).
- Route produksi `/modules/{key}` untuk SETIAP modul yang terdaftar di `Registry` (bukan hardcoded 'merchant' atau 'device' saja), dengan middleware `module.feature`/`module.permission` yang sama persis dipakai test route — supaya form/filter/aksi yang baru dibangun benar-benar bisa dipakai, bukan cuma lulus test.
- Test (`Livewire::test()` + contract test) untuk `DeviceModule` dan ketiga komponen baru, cukup membuktikan kontrak generik (bukan menduplikasi semua test `MerchantModule`).

## Non-Goals

- Status online/offline device berbasis ping (`setstatus()` di project lama). Itu pengecekan jaringan real-time per baris (butuh query `device_pings` per-row atau subquery berkorelasi) — tidak ada hubungannya dengan membuktikan kontrak form/filter/custom-action generik, dan project lama sendiri melakukannya dengan cara N+1 query yang tidak ingin kita tiru. Filter yang dibangun adalah filter `select` by brand — cukup untuk membuktikan filter dropdown generik, tanpa kerumitan status real-time.
- Reason-code capture untuk Unlink Device (seperti `ReasonUnlinkDeviceRef`). Signature handler `customActions()` yang sudah ada dan sudah dites lewat `MerchantModule` (`fn(int|string $id, string $bankCode, string $role)`) tidak punya slot untuk payload tambahan seperti alasan; mengubahnya supaya bisa menerima reason berarti mengubah kontrak yang sudah stabil untuk SEMUA custom action, termasuk punya `MerchantModule` — di luar proporsi untuk plan "modul kedua". `ReasonUnlinkDeviceRef` dipakai di sini hanya sebagai bukti bahwa "unlink" itu alur nyata, bukan untuk ditiru penuh.
- `date_range` filter UI (partial blade-nya belum ada sama sekali, dan `DeviceModule` tidak membutuhkannya). Tetap jadi gap yang diwarisi, bukan ditambah atau dikurangi oleh plan ini.
- Mengubah `portal-provisioning` atau proses build/patch package. Murni perubahan sisi `webcore-style`.
- Menambah tipe field form baru. Field yang dipakai `DeviceModule` (`text`, `select`) sudah punya partial.

## Anti-Goals

- **Jangan** jadikan `ModuleTable` makin menggemuk jadi satu kelas yang menangani list+form+filter+aksi — itu pendekatan yang sudah ditolak (lihat Pendekatan).
- **Jangan** ubah signature `CrudActionService`, `CustomActionService`, `FilterTypeRegistry`, atau `ModuleActionsContract`/`ModuleFormContract`/`ModuleFilterContract` — modul kedua ini harus membuktikan kontrak yang ADA itu generik, bukan membuktikannya dengan cara mengubah kontraknya supaya pas.
- **Jangan** buat migration `database/migrations/*create_devices_table*` atau `*create_device_brands_table*`. Pola yang sudah berlaku (`merchants` cuma di-ALTER lewat migration kecil untuk `deleted_at`, skema intinya diasumsikan sudah ada di database bank) berarti `devices`/`device_brands` juga tabel milik bank yang sudah ada — hanya `TestCase::defineDatabaseMigrations()` yang perlu Schema fixture-nya untuk test, sama seperti `merchants` di sana.

## Batasan Global

- PHP 8.3 lint-only (`php8.3 -l`) di sandbox ini; eksekusi PHPUnit sungguhan tetap di mesin Herd (PHP 8.5.13) milik pemilik produk, seperti pola yang sudah berjalan dua kali di segmen ini.
- Tidak ada secret ditulis ke file apa pun.
- Branch tidak pernah dihapus.
- `bankCode`/`role` HARUS diturunkan dari `BankConfig::code()` dan `auth()->user()?->role` di sisi server (persis pola `CheckModulePermission`) — tidak pernah dari input route/query yang dikontrol klien.

## Pendekatan (Approaches)

**Arsitektur komponen form/filter (disetujui pemilik produk):**

- **Dipilih — Komponen Livewire terpisah per fungsi.** `ModuleForm` dan `ModuleFilterBar` jadi komponen sendiri, komunikasi ke `ModuleTable` lewat event Livewire. Konsisten dengan backend yang sudah dipecah per tanggung jawab (`CrudActionService`/`CustomActionService`/`FilterTypeRegistry` tiga kelas terpisah, bukan satu Service besar) — keputusan arsitektur Plan 1 dibawa konsisten ke lapisan Livewire. `ModuleTable` (sudah menangani pagination + access-check + masking) tidak tambah berat, dan tiap komponen testable sendiri lewat `Livewire::test()`.
- **Ditolak — Perbesar `ModuleTable` yang sudah ada.** Lebih sedikit file baru, tapi satu kelas menangani list+form+filter+aksi sekaligus — lebih berat ditest dan lebih mudah pecah saat salah satu bagian berubah.

**Tombol aksi custom per baris — dirender di dalam `ModuleTable`, bukan komponen Livewire terpisah.** Tidak ditanyakan eksplisit ke pemilik produk karena ini bukan trade-off nyata: aksi custom itu sendiri secara natural melekat ke satu baris tabel (sama seperti tombol "Edit" yang sudah ada di project lama sebagai bagian dropdown per baris), bukan sesuatu yang berdiri sendiri di luar tabel seperti form atau filter bar.

**Route dinamis `/modules/{key}` — daftar route per key terdaftar (loop saat boot), bukan satu route dengan wildcard `{key}`.** Middleware alias Laravel (`module.feature:...`, `module.permission:...`) membawa parameter sebagai string literal yang dipatok saat route didaftarkan — BUKAN disubstitusi dari parameter URI saat runtime (terbukti dari test route yang sudah ada: key-nya `'merchant'` literal, bukan wildcard). Jadi satu route generik `/modules/{key}` dengan middleware `module.feature:{key}` tidak akan bekerja seperti yang dibayangkan. Solusinya: `Registry` dapat method baru `keys(): array` (aditif, tidak mengubah API yang ada), lalu `MasterServiceProvider::boot()` melakukan `foreach ($registry->keys() as $key)` dan mendaftarkan satu route literal per key — persis pola yang sudah terbukti jalan di test route, diperluas otomatis ke semua modul terdaftar.

## Keputusan Desain

> Empat poin di bawah ini (penanda "Builder check") ditambahkan setelah review subagent menemukan dokumen draft tidak cukup jelas di titik-titik ini. Semuanya saya putuskan sendiri — tidak ada yang butuh jawaban Anda secara spesifik, karena jawabannya murni teknis, bukan soal prioritas bisnis.

- **(Builder check) Route `/modules/{key}` merender Blade view baru `master::module-page`**, yang isinya cuma tiga `@livewire(...)` berurutan — `module-filter-bar`, `module-table`, `module-form` — masing-masing dikasih `moduleKey`/`bankCode`/`role` yang sama persis (diturunkan sekali di closure route, bukan per komponen). View ini TIDAK meng-extend layout host app apa pun (package tidak tahu layout host) — host app yang mau styling konsisten tinggal override view ini lewat mekanisme publish view Laravel yang biasa, di luar scope plan ini.
- **(Builder check) `source` pada `filters()`/`formFields()` dinormalisasi jadi pasangan `value => label`** oleh satu helper kecil (ditaruh di `FilterTypeRegistry::resolveSource()`, yang sudah ada tapi ternyata belum pernah benar-benar dipanggil dari mana pun — ini pemanggil pertamanya): array sekuensial (seperti punya `MerchantModule`, `['active', 'inactive']`) dipetakan jadi `value == label` (`['active' => 'active', 'inactive' => 'inactive']`); array asosiatif (seperti `DeviceBrand::pluck('name', 'id')` milik `DeviceModule`) dibiarkan apa adanya. `MerchantModule` TIDAK perlu diubah — tetap kompatibel lewat normalisasi ini, bukan lewat mengubah sumber datanya.
- **(Builder check) Empat field partial (`text`/`select`/`date`/`toggle`) diubah supaya menerima binding path eksplisit**, bukan mengasumsikan `$key` langsung jadi nama property top-level. Ini ketahuan perlu karena desain `ModuleForm` memang sengaja memakai satu property array (`values.$key`, lihat poin di bawah), dan `ModuleFilterBar` juga akan perlu pola serupa (`active.$key`) — keduanya tidak cocok dengan `wire:model="{{ $key }}"` yang dipakai partial saat ini. Perubahannya kecil dan aman: partial menerima variabel `$binding` (default `$key` kalau tidak dikirim, supaya tidak ada pemanggil lama yang bisa patah — toh belum ada satu pun saat ini), dipakai sebagai `wire:model="{{ $binding }}"`.
- **(Builder check) Event `module-form:open-edit` membawa payload baris penuh, bukan cuma id.** `ModuleTable` sudah punya baris itu di `$rows` (hasil load terakhir) — dikirim ulang sebagai payload event (`dispatch('module-form:open-edit', id: $id, row: $row)`) supaya `ModuleForm` tinggal mengisi `$this->values` dari situ (difilter ke key yang ada di `formFields()`), tanpa query baca kedua dan tanpa menambah method baca apa pun ke `CrudActionService` (yang memang sengaja hanya `create()`/`update()`/`delete()` — prinsip "satu-satunya jalur TULIS yang sah" tidak pernah diklaim mencakup baca).

- **`merchant_mid` ADA di `formFields()` `DeviceModule`** (nullable, text, tanpa constraint `exists:merchants,mid` — menghindari kopling test fixture ke tabel `merchants` di setiap skenario, sama longgarnya dengan join `device.mid = merchant.mid` di kode lama yang juga bukan FK sungguhan). Custom action "Unlink Device" adalah kenyamanan satu-klik untuk mengosongkannya (`CrudActionService::update($this, $id, ['merchant_mid' => null], ...)`), BUKAN satu-satunya jalan mengubahnya — field itu tetap bisa diedit manual lewat form biasa. Ini diputuskan setelah menemukan `CrudActionService::validatedAttributes()` hanya mengizinkan key yang ada di `formFields()`; mengecualikan `merchant_mid` dari form akan membuat custom action gagal menulis lewat `CrudActionService` sama sekali — dan menulis langsung ke model (melewati `CrudActionService`) melanggar prinsip yang sudah ditetapkan di komentar `MerchantModule::customActions()`: *"supaya CrudActionService tetap jadi satu-satunya jalur tulis yang sah, termasuk untuk aksi custom."*
- **`Device` model punya relasi ke `Merchant` yang sudah ada** (`belongsTo(Merchant::class, 'merchant_mid', 'mid')`) dan ke `DeviceBrand` baru (`belongsTo`), dengan accessor `brand_name`/`merchant_name` (di-`append`) supaya `baseQuery()` tinggal `Device::query()->with(['brand', 'merchant'])` — tidak perlu join SQL manual, tidak ada N+1 (eager load), dan `ModuleTable::toArray()` yang sudah ada otomatis membawa kolom hasil accessor tanpa perubahan apa pun di `ModuleTable`.
- **`ModuleForm` memakai satu property dinamis `public array $values`** (bukan property per field) — field-nya ditentukan modul lewat `formFields()` saat runtime, jadi tidak bisa dideklarasikan sebagai property class satu-satu. Error validasi dari `ModuleValidationException::errors()` (bentuknya sudah sama persis dengan error bag Laravel) dipetakan ke `$this->addError($field, $message)` milik Livewire.
- **Filter `DeviceModule` hanya satu: brand (`select`)**, bukan juga status "linked/belum linked". Filter null-check butuh filter type baru di luar `text`/`select`/`date_range` yang sudah ada — di luar scope membuktikan generiknya filter yang ADA.
- **Dropdown aksi per baris di `ModuleTable` difilter permission SEBELUM dirender** (lewat `MenuPermissionService::canAccess`), bukan cuma mengandalkan `CustomActionService::run()` menolak saat diklik — defense-in-depth yang sama dengan pola Task 12, dan supaya tidak ada tombol yang pasti gagal kalau diklik.

## Risiko & Trade-off

- Menambah `Registry::keys()` menyentuh satu kelas yang sudah stabil dan ditest — risikonya rendah (murni aditif, cuma `array_keys($this->modules)`), tapi test reviewer harus memastikan tidak ada test lama yang mengasumsikan `Registry` tidak punya method publik lain.
- `ModuleForm`/`ModuleFilterBar`/`ModuleTable` saling bicara lewat event Livewire (`dispatch`/`#[On]`) alih-alih pemanggilan method langsung — lebih longgar kopling, tapi kesalahan nama event cuma ketahuan saat runtime/test, bukan oleh PHP type-checker. Nama event (`module-form:open-create`, `module-form:open-edit`, `module-table:refresh`, `module-table:filters-updated`) harus persis sama di kedua sisi pengirim dan pendengar — jadi tanggung jawab plan untuk menuliskannya eksplisit di tiap task, bukan dibiarkan "menebak" oleh pembangun.
- Route produksi yang didaftarkan otomatis per key terdaftar berarti setiap modul baru yang di-`register()` otomatis dapat route — ini konsisten dan diinginkan, tapi berarti test suite perlu memastikan route untuk modul yang TIDAK aktif fitur-nya (`FeatureGate`) tetap kena 403/404 lewat middleware yang sama, bukan cuma modul yang aktif.

## Yang Diserahkan ke Tim Pembangun

- Nama kolom pasti tabel fixture `devices`/`device_brands` di `TestCase::defineDatabaseMigrations()` (mengikuti gaya `merchants` yang sudah ada: snake_case, `$table->id()`, timestamps).
- Urutan tepat task (migration fixture → model → module class → test kontrak modul → tiga komponen Livewire + view → wiring `ModuleTable` → route loop di `MasterServiceProvider::boot()` → test end-to-end lewat route).
- Pesan error/teks UI Bahasa Indonesia yang konsisten dengan `module-table.blade.php` yang sudah ada ("Sebelumnya"/"Berikutnya").
