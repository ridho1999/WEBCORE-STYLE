# Rancangan Core Bank MASTER - Arsitektur Multi-Repo

2026-12-09

MASTER baru dibangun dari nol sebagai satu-satunya sumber fitur bersama, dengan skema database lama tetap dipakai; tiap bank di-clone darinya sebagai konfigurasi dan lapisan override kecil, bukan salinan kode penuh, dan kode MASTER yang dikirim ke bank disembunyikan lewat enkripsi.

## Latar Belakang & Tujuan

Project Core Bank sekarang (PHP 8.4, Laravel 12, dicek langsung ke `composer.json`/`package.json`-nya — Blade monolitik + jQuery/yajra DataTables dengan paginasi offset, Tailwind v3 lewat `tailwind.config.js`, tanpa Livewire, multi-tenant per bank) menyimpan hampir semua perbedaan antar bank sebagai salinan file: 10 bank dengan sekitar 90 file source masing-masing, 616 Blade tenant, dan tooling clone/export yang menyalin file antar bank. Setiap bug atau fitur harus diperbaiki berulang di banyak tempat, dan bank perlahan menyimpang dari standar.

Tujuan rewrite ini: membangun satu **MASTER** baru dari nol sebagai satu-satunya standar fitur bersama. Setiap bank menjadi MASTER ditambah lapisan override kecil (konfigurasi, kolom, query), bukan salinan kode penuh. Update MASTER bisa disebarkan ke semua bank tanpa menimpa override milik bank.

## Tujuan, Bukan Tujuan, Anti-Tujuan

**Tujuan**

- Satu basis kode MASTER sebagai sumber kebenaran fitur bersama.
- Bank baru dibuat lewat clone/provisioning dari MASTER, bukan salin file manual.
- Override per bank (kolom, query, fitur kecil) hidup terpisah dari MASTER dan tidak hilang saat MASTER di-update.
- Tim internal dan tim luar bisa mengerjakan bank berbeda tanpa saling melihat kode bank lain.
- Kode MASTER tersembunyi (terenkripsi) di paket on-prem.
- Audit trail, keamanan data sensitif, dan permission menu ada sejak rilis pertama.

**Bukan tujuan**

- Tidak langsung memigrasikan 10 bank lama ke MASTER baru pada fase ini (lihat bagian Migrasi).
- Tidak mengubah skema database.
- Tidak membuat UI publik baru untuk nasabah; cakupan tetap portal admin/back-office seperti sekarang.
- Tidak menyediakan Disaster Recovery/failover otomatis maupun kepatuhan regulasi OJK/BI (lokasi data center, retensi audit log, dsb.) di level arsitektur MASTER/Portal — itu sudah diurus masing-masing bank/klien sendiri.

**Anti-tujuan** (dianggap gagal walau "jalan")

- MASTER yang kembali harus di-fork per bank setelah beberapa bulan.
- Override bank yang bisa membaca atau menyalin kode bank lain.
- Paket on-prem yang membawa kode MASTER dalam bentuk terbaca.
- Proses rilis yang mengharuskan menyentuh 10 repo secara manual satu per satu.

## Batasan

- Skema database tenant tetap memakai skema lama; tidak ada migrasi skema besar di fase ini.
- Project lama (core-bank sekarang) tetap berjalan dan menerima fitur selama MASTER dibangun.
- PHP 8.5 (minimal 8.5.13) dan Laravel 13 dipakai sebagai basis teknologi. (Dicek ke project acuan, core-bank lama: masih di PHP 8.4/Laravel 12 — tapi itu tidak mengikat MASTER karena MASTER package Composer terpisah dengan VM sendiri per bank, tidak berbagi runtime. Laravel 12 sudah lewat masa bug-fix per 13 Agustus 2026 dan EOL total 24 Februari 2027, jadi project baru ini langsung mulai di Laravel 13, PHP 8.3–8.5.)
- Repo dikelola di GitLab yang sama dengan sekarang; hak akses dibatasi per repo, bukan per folder.
- Tim luar tidak boleh melihat kode MASTER maupun kode bank lain.
- Paket yang dikirim ke bank on-prem tidak boleh berisi kode MASTER yang terbaca.
- Tidak memakai aplikasi/tools berbayar di mana pun dalam project ini, kecuali constraint ini dibuka ulang secara eksplisit oleh pemilik project.

## Pendekatan Repo yang Dipertimbangkan

| Pendekatan | Cara kerja | Kelebihan | Kekurangan |
|---|---|---|---|
| A. Satu repo gabungan | MASTER dan semua lapisan bank dalam satu repo, folder terpisah | Konflik ketahuan langsung, bank baru = folder baru | Semua yang punya akses repo bisa lihat semua bank; tidak cocok untuk tim luar |
| B. MASTER paket privat + repo per bank | MASTER dirilis berversi lewat registry privat; tiap bank repo sendiri yang memasang versi MASTER tertentu | Akses dibatasi per bank, tiap bank naik versi sendiri | Perlu disiplin rilis; bank bisa tertinggal versi jika tak dijaga |
| C. Fork per bank + merge manual | Tiap bank fork MASTER, update ditarik manual | Familiar bagi tim | Konflik merge sering terjadi, bank menyimpang lagi (mengulang masalah project lama) |

**Dipilih: B.** Ini satu-satunya cara yang memenuhi syarat "tim luar tidak boleh melihat bank lain" dan "Portal serta MASTER tertutup total", karena GitLab hanya bisa membatasi akses per repo. Risiko bank tertinggal versi ditekan dengan merge request otomatis setiap MASTER rilis.

## Struktur Repo & Hak Akses

Empat kelompok repo:

```
master/                                  (package privat, versi semver)
├── composer.json
├── CHANGELOG.md
├── src/
│   ├── Core/                            bootstrap & service provider
│   ├── Modules/
│   │   ├── Contracts/                   interface kolom, query, slot per modul
│   │   ├── Base/                        implementasi default tiap modul
│   │   └── Registry.php                 daftar modul & titik ekstensi
│   ├── Http/Controllers/
│   ├── Http/Middleware/                 tenant db switch, audit log, permission
│   ├── Services/
│   │   ├── AuditService.php
│   │   ├── SensitiveDataService.php
│   │   └── MenuPermissionService.php
│   └── Support/
├── resources/views/modules/{modul}/page.blade.php   template dasar, dioverride bank
├── database/migrations/
└── tests/

portal-provisioning/                     (aplikasi sendiri, require master)
├── composer.json
├── app/Http/Controllers/BankPortalController.php
├── app/Services/
│   ├── BankCloneService.php             buat repo bank baru dari template
│   ├── BankBuildService.php             gabung master + lapisan bank jadi paket
│   ├── PatchBuildService.php
│   ├── PatchApplyService.php
│   └── OnPremEncodeService.php          panggil phpBolt encoder
└── app/Console/Commands/
    ├── MakeBank.php
    ├── BuildBankPackage.php
    └── PatchCreate.php

banks-internal/                          (satu repo, folder per bank tim sendiri)
├── composer.json                        require master
├── banks/
│   ├── demo/
│   │   ├── bank.config.php              tema, timezone
│   │   ├── overrides/
│   │   │   ├── columns/
│   │   │   ├── queries/
│   │   │   └── views/                   override Blade penuh bila perlu
│   │   └── assets/
│   ├── kalteng/ ...
│   └── sulteng/ ...
└── tests/contract/                      test kontrak terhadap master

bank-<kode>/                             (repo sendiri, milik tim luar)
├── composer.json                        require master (token registry privat)
├── bank.config.php
├── overrides/
│   ├── columns/   contoh: kolom tambahan khusus bank ini
│   ├── queries/
│   └── views/
├── assets/
└── tests/contract/
```

Portal-Provisioning membangun paket tiap bank dari MASTER versi tertentu; Banks-Internal dan repo bank milik tim luar memasangnya sebagai dependency, dengan lapisan override tetap terpisah per repo.

- MASTER dan Portal hanya bisa diakses developer internal — tidak ada login Portal untuk tim luar maupun IT bank, apa pun perannya; tim luar tidak pernah mendapat kode MASTER sebagai sumber, hanya paket privat ditambah paket kontrak (interface, tipe data, dokumentasi titik override).
- Tim luar (atau IT bank) yang menangani `bank-<kode>` hanya menjalankan deploy/patch dan menyesuaikan `bank.config.php` miliknya sendiri (tema, timezone, fitur yang diaktifkan); mereka tidak menulis kode override (kolom, query, atau implementasi override penuh) secara langsung. Kode override tetap ditulis developer internal, lalu dikirim lewat paket/patch yang sama ke repo `bank-<kode>` itu untuk dipasang. Preview hasil gabungan dijalankan di server milik tim sendiri (CI), bukan di laptop pihak luar, supaya kode MASTER asli tidak pernah tersalin ke mesin mereka.
- Bank yang hanya dikerjakan tim sendiri digabung dalam `banks-internal` supaya jumlah repo tidak membengkak; repo terpisah hanya dibuat untuk bank yang benar-benar dikerjakan pihak luar.

## Arsitektur MASTER: Titik Ekstensi per Bank

Supaya override bank bisa sampai 50% beda tanpa menyalin halaman, tiap modul MASTER mendefinisikan **kontrak**, bukan halaman jadi:

- Daftar kolom per modul: key, label, urutan, format, sumber data, didefinisikan deklaratif (konfigurasi), bukan ditulis langsung di Blade.
- Query dasar per modul disediakan sebagai satu titik yang bisa diganti penuh oleh bank (query override), atau ditambah lewat hook before/after.
- Slot tampilan (header aksi, kolom tambahan, filter tambahan) sebagai area yang bisa disisipi komponen dari lapisan bank.

Lapisan bank (`bank-<kode>`, dst.) hanya berisi:

- Daftar override kolom: tambah, hapus, ubah urutan, ubah label.
- Override query bila logika bank benar-benar berbeda.
- Konfigurasi fitur aktif dan tema.

Dengan pola ini, kolom tambahan khusus bank itu cukup didaftarkan sebagai satu entri override di repo `bank-<kode>`, tanpa menyentuh Blade MASTER maupun bank lain.

Karena satu VM hanya melayani satu bank, MASTER tidak perlu lagi menebak "ini request punya bank mana" di setiap permintaan seperti pola `{bank}` di URL dan tukar koneksi database saat runtime pada project lama. Kode bank dan koneksi database tenant cukup dibaca sekali dari `bank.config.php` saat aplikasi start, lalu dipakai tetap selama VM itu hidup. Ini menghilangkan satu kelas bug keamanan: salah resolve tenant yang bisa membocorkan data ke bank lain. Portal-Provisioning tetap butuh kemampuan berpindah koneksi antar bank, karena ia satu-satunya layanan yang memang mengelola semua bank sekaligus.

### Elemen Global per Modul: Aksi, Filter, dan Field Form

Supaya tombol, filter, dan field form tidak ditulis ulang tiap modul (apalagi tiap bank), MASTER menyediakan tiga hal ini juga lewat kontrak yang sama, bukan sebagai kode bebas di tiap modul:

- **Aksi standar (CRUD + export/import)**: tombol Create/Read/Update/Delete, Export, dan Import punya SATU implementasi di MASTER yang dipakai semua modul; tiap modul cukup menyatakan aksi mana yang aktif untuknya, bukan membuat tombol dan handler sendiri.
- **Aksi custom**: aksi di luar CRUD standar (mis. "Approve", "Reset Status") tetap didefinisikan modul (karena logikanya memang khas modul itu), tapi mekanisme tombolnya — permission check, audit trail, tampilan — tetap satu jalur yang sama dengan aksi standar, bukan jalur terpisah.
- **Filter**: jenis filter (rentang tanggal, dropdown dari tabel seperti kota/merchant, teks bebas, dst.) adalah KATALOG filter yang dibangun sekali di MASTER; modul hanya menyebut filter mana yang dipakai dan dari sumber data mana, bukan membangun UI/logika filter dari nol tiap kali.
- **Field form**: sama seperti daftar kolom, daftar field untuk form create/edit juga deklaratif, dirender dari katalog tipe field yang sama (text, select, date, dst.) yang dibangun sekali di MASTER.

Lapisan bank yang mau override pun override lewat katalog yang sama (menambah/mengganti definisi filter atau field, bukan menulis komponen baru); kalau butuh benar-benar berbeda, jalurnya tetap override penuh per modul seperti di atas, bukan jalur override baru.

### Front-end: Livewire, Paginasi Cursor, dan Pengerasan Keamanan Input

Tiga keputusan tambahan yang berlaku untuk semua modul, bukan hanya Merchant:

- **Tanpa form submit tradisional**: tidak ada `<form method="POST">` yang reload halaman penuh di mana pun — setiap interaksi modul (CRUD, filter, aksi custom, paginasi) lewat AJAX. Mekanisme yang dipakai: **Livewire**, bukan API JSON terpisah — komponen Livewire memanggil Eloquent/service MASTER langsung di server, dan `wire:click`/`wire:submit.prevent` sudah otomatis AJAX tanpa endpoint REST yang ditulis manual. CSRF tetap berjalan seperti biasa lewat sesi Laravel yang dipakai Livewire, tidak hilang hanya karena form submit tradisional dihapus. Satu konsekuensi yang harus ditangani eksplisit: middleware route hanya membungkus request HTTP pertama yang merender halaman, sedangkan interaksi Livewire berikutnya (muat lebih banyak, filter, aksi) lewat endpoint internal Livewire yang tidak dibungkus middleware itu — tiap komponen Livewire modul wajib memeriksa ulang feature gate dan permission sendiri saat `mount()`, bukan mengandalkan middleware route saja.
- **Sumber data filter/field dinamis (kota, merchant, dsb.)**: `source` boleh berupa array statis ATAU closure yang di-resolve sekali sebelum ditampilkan — lookup dari tabel lain (daftar kota, daftar merchant) memakai jalur katalog yang sama persis, bukan jenis filter atau field baru.

Komponen Livewire untuk form create/edit, filter bar, dan tombol export/import/aksi custom sengaja ditunda ke tahap implementasi berikutnya (setelah ada modul bisnis kedua, supaya polanya terbukti generik, bukan ditebak dari satu modul contoh saja) — rencana implementasi pertama (MASTER Core) hanya membuktikan satu interaksi penuh (list + paginasi) lewat Livewire, sementara service CRUD/export/import/aksi custom sudah lengkap dan teruji langsung.

**CSS: Tailwind v4.** Laravel 13 (seperti 12 sebelumnya) memasang Tailwind v4 secara default, konfigurasinya CSS-murni (`@theme`), dan warna tema per bank (`theme.primary_color` di `bank.config.php`) dipetakan ke CSS custom property yang diisi sekali dari `BankConfig` saat boot — satu build CSS yang sama dipakai semua bank, tidak perlu compile ulang per bank.
- **Paginasi: cursor, bukan offset, untuk user; chunking hanya untuk proses background**: semua list view modul memakai cursor/keyset pagination (`WHERE id > :cursor ORDER BY id LIMIT :n`) lewat satu `CursorPaginator` yang dipakai semua modul — offset (`OFFSET n`) dihindari karena melambat seiring halaman makin dalam, terutama pada tabel bank yang bisa mencapai jutaan baris. Chunking (`chunkById`) tetap dipakai, tapi khusus proses batch di belakang layar (export, audit sweep) dan tidak pernah dipakai untuk list yang diakses langsung oleh user. Infinite scroll/lazy load adalah pola UI yang memuat halaman cursor berikutnya lewat Livewire tanpa reload.
- **Pengerasan keamanan input yang ditambahkan ke kontrak modul**: `CrudActionService` hanya boleh menulis field yang eksplisit dideklarasikan di `formFields()` (whitelist), tidak pernah menerima input mentah secara penuh — mencegah mass-assignment. `formFields()` diperluas membawa aturan validasi (bukan cuma tipe untuk render), dan `CrudActionService` memvalidasi sebelum menulis. Risiko dari kode override bank (closure query/override penuh berjalan sebagai kode PHP tepercaya di proses MASTER) diterima sebagai risiko yang sudah dimitigasi lewat kebijakan "hanya developer internal yang menulis kode override" — bukan sesuatu yang bisa dijamin sepenuhnya oleh kode itu sendiri. Rate limiting login dan flag cookie sesi (HttpOnly/Secure/SameSite) adalah bagian dari Portal-Provisioning (alur login), bukan bagian dari paket MASTER Core ini.

### Override Penuh untuk Kasus Ekstrem

Kalau satu modul berubah sekitar 90% untuk satu bank, baik kolom maupun query, titik ekstensi kecil (override kolom, hook query) sudah tidak cukup. Untuk kasus ini, MASTER menyediakan **override penuh per modul**: bank boleh memberi implementasi lengkapnya sendiri (controller, query, view) untuk satu modul tertentu, selama tetap mengikuti kontrak modul yang sama (interface kolom, query, slot) supaya middleware bersama (audit trail, permission menu, export) tetap membungkusnya.

Aturan pemakaiannya:

- Berlaku per modul, bukan per bank: bank lain dan modul lain tetap memakai MASTER apa adanya.
- Tidak perlu didaftarkan di tempat terpisah: begitu bank meletakkan file implementasi override penuh untuk modul itu di bawah `overrides/` (mis. `overrides/modules/merchant.php` berisi nama kelasnya), MASTER otomatis memakainya — bank bebas override modul apa pun sesuai kebutuhannya sendiri, kapan saja. Satu syarat tetap berlaku, bukan sebagai izin melainkan supaya kodenya bisa berjalan: kelas itu harus tetap mengikuti kontrak modul yang sama (interface kolom, query, slot) supaya middleware bersama (audit trail, permission menu, export) tetap bisa membungkusnya.
- Saat MASTER memperbarui modul dasar yang di-override penuh, pipeline hanya memberi tahu, bukan otomatis menimpa, supaya tim bank bisa menilai apakah perubahan itu perlu disamakan manual.
- Kalau satu bank butuh override penuh di banyak modul sekaligus, itu tanda kontrak modul memang belum pas untuk bank itu, dan perlu dievaluasi ulang, bukan terus ditambah override.

### Fitur yang Belum Aktif untuk Satu Bank

Kalau ada fitur atau menu baru di MASTER tapi satu bank belum memilikinya, menu itu sama sekali tidak muncul di bank itu, bukan muncul lalu rusak. Dua syarat harus terpenuhi bersama sebelum sebuah menu terlihat dan bisa dipakai:

1. Bank sudah naik ke versi MASTER yang membawa kode fitur itu.
2. Fitur, menu, dan permission-nya terdaftar aktif di database tenant bank itu — diaktifkan lewat Portal, bukan lewat file konfigurasi — supaya muncul di navigasi dan jelas role mana yang berhak.

Registry modul MASTER memeriksa kedua hal ini sebelum meng-load route atau menu; kalau belum lengkap, bank itu cukup tidak melihat menunya sama sekali, dan mengakses URL-nya langsung pun ditolak, bukan dibiarkan terbuka.

Saat bank itu belakangan ingin memakai fitur tersebut, admin menyalakannya lewat Portal, bukan dengan mengubah file. `FeatureEnablementService` mencatat aktivasi itu di database Portal (sebagai log dan sumber audit: siapa menyalakan apa dan kapan), lalu mendorong baris yang sama ke database tenant bank itu sendiri — termasuk memasang dulu patch MASTER yang membawa fitur itu kalau bank belum di versi itu. Aplikasi bank membaca status aktif dari database tenant miliknya sendiri saat runtime, bukan bertanya ke Portal langsung, supaya tetap berjalan normal walau Portal sedang tidak bisa diakses.

### Melihat Status Fitur per Bank dari Portal

Supaya admin bisa mengecek status fitur satu bank dari Portal tanpa Portal perlu menyambung ke database tenant bank itu secara langsung, statusnya dikirim satu arah dari bank ke Portal, bukan ditarik oleh Portal:

- Setiap bank menjalankan scheduled command kecil (mis. `status:report`) yang mengirim ringkasan ke Portal lewat API: kode bank, versi MASTER terpasang, daftar fitur beserta status aktif/tidaknya, versi patch terakhir, dan waktu laporan. Tidak ada data nasabah atau data bisnis lain yang ikut terkirim.
- Laporan dikirim berkala (misalnya tiap beberapa jam) dan juga segera setelah patch atau aktivasi fitur baru selesai dipasang, supaya Portal cepat tahu hasilnya.
- Portal menyimpan laporan ini sebagai "status terakhir diketahui" per bank di database-nya sendiri, dan menampilkannya di dashboard. Kalau satu bank belum lapor dalam waktu tertentu, Portal cukup menunjukkan "terakhir terlihat: sekian waktu lalu", bukan error atau mencoba menyambung paksa ke bank itu.
- Arah panggilannya keluar dari bank menuju Portal, bukan sebaliknya, supaya bank on-prem yang membatasi koneksi masuk tetap bisa melapor — koneksi keluar untuk kebutuhan seperti ini biasanya masih diizinkan.
- Kalau satu bank on-prem memang tidak punya akses jaringan keluar sama sekali, laporan ini tidak akan sampai; untuk kasus itu, cek status fitur sementara dilakukan manual oleh IT bank lewat command yang sama, hasilnya disampaikan lewat jalur lain di luar pola ini.

## Alur Pembuatan Bank Baru

1. Developer inti membuka Portal, mengisi data bank: kode, nama, timezone, koneksi database tenant.
2. Memilih fitur awal, mirip "available features" di project lama.
3. Memilih siapa yang deploy & mengelola operasional bank itu: *Internal* (masuk sebagai folder baru di `banks-internal`, dioperasikan tim sendiri) atau *Tim Luar* (Portal membuat repo `bank-<kode>` baru dari template, mendaftarkan versi MASTER yang dipasang, dan memberi akses hanya ke tim yang ditunjuk — akses ini untuk deploy dan menyesuaikan `bank.config.php`, bukan untuk menulis kode override; kode override bank itu tetap ditulis developer internal).
4. Portal menjalankan build pertama: MASTER versi terpilih ditambah lapisan bank baru (kosong/template) menjadi satu paket awal.
5. Bank baru diuji dulu di lingkungan DEMO sebelum dipakai sungguhan.

Pilihan "Internal / Tim Luar" tersimpan sebagai metadata bank, dan menentukan repo tujuan lapisan bank serta siapa yang menerima notifikasi saat MASTER merilis versi baru.

## Build, Versioning & Distribusi Update

- MASTER mengikuti semantic versioning (misalnya 1.5.0). Tiap rilis membuat entri changelog otomatis dari commit/merge request.
- Build bank = MASTER versi tertentu + fitur aktif bank + lapisan bank, menghasilkan satu paket berversi, misalnya `master 1.5.0 + <kode> 1.5.0-<kode>.3`.
- Setiap MASTER naik versi, pipeline otomatis membuka merge request "naikkan master ke 1.5.0" di tiap repo bank, internal maupun luar.
- CI menjalankan test kontrak di tiap bank sebelum merge disetujui, supaya override yang rusak akibat perubahan MASTER ketahuan sebelum rilis, bukan di server bank.
- Perubahan yang tidak kompatibel ke belakang hanya boleh masuk lewat versi mayor, dengan masa transisi.

Fitur baru tetap dibangun di MASTER lalu dirilis sebagai versi baru, tapi bank tidak wajib langsung memakainya. Merge request naik versi hanya digabung kalau bank itu menyetujuinya; bank yang belum ingin fitur tersebut cukup menunda persetujuannya dan tetap berjalan di versi lama sampai siap. Untuk fitur yang memang ingin dibuat opsional meski beberapa bank sudah sama-sama naik ke versi baru, kodenya tetap dikirim ke semua bank yang naik versi, tapi disembunyikan di belakang feature flag yang tercatat di database tenant bank itu (diaktifkan lewat Portal, bukan file) — hadir di kode, namun tidak aktif sampai bank itu menyalakannya sendiri.

## Patch & Deployment

Setiap bank dijalankan di VM tersendiri, satu bank satu instalasi; tidak ada VM yang melayani lebih dari satu bank sekaligus. Yang membedakan hanya siapa yang memiliki VM itu:

- **Cloud per bank**: VM ada di infrastruktur milik tim sendiri, dikelola dan di-patch oleh tim inti.
- **On-prem per bank**: paket berisi MASTER versi tertentu (bentuk terenkripsi) ditambah lapisan bank dan migrasi database, dipasang di VM milik bank sendiri.

Portal-Provisioning berbeda: hanya ada satu instance yang mengelola seluruh bank, dijalankan di infrastruktur tim inti, dan tidak pernah digandakan per bank.

**Patch** dibuat dari selisih dua versi paket bank yang sudah dibangun, bukan dari menyalin file manual:

- Isi patch: file yang berubah, migrasi database, SQL menu/permission, manifest (versi asal, versi tujuan, checksum), catatan perubahan. Rahasia seperti `.env` dan kunci tidak pernah ikut.
- Dua jenis: *patch MASTER* berlaku ke semua bank tanpa menyentuh lapisan bank, dan *patch bank* khusus satu bank tanpa memengaruhi bank lain.
- Pemasangan: `patch:check` untuk simulasi tanpa mengubah apa pun, lalu `patch:apply` yang melakukan validasi versi, backup otomatis, pasang, migrasi, dan rollback otomatis bila gagal.
- Dijalankan oleh tim inti lewat pipeline otomatis untuk sebagian bank, atau oleh IT bank sendiri lewat satu perintah CLI dengan pesan error yang jelas untuk bank lain — keduanya memakai alur dan file patch yang sama.
- Bank yang tertinggal beberapa versi dipasangkan patch kumulatif atau paket penuh, bukan patch satu-satu berurutan.

## Keamanan Kode: Enkripsi untuk Paket On-Prem

- Kode MASTER dalam paket on-prem dienkode memakai **phpBolt**, encoder PHP gratis yang dipasarkan sebagai alternatif ionCube dan sudah dipaketkan untuk PHP 8.1-8.5; dukungan PHP 8.6 belum terkonfirmasi karena PHP 8.6 baru rilis 19 November 2026. Sebelum dipakai produksi, cek dulu syarat lisensinya (tertulis "gratis untuk perusahaan kecil-menengah") supaya cocok dengan skala pemakaian.
- phpBolt bersifat loader-based dan belum punya rekam jejak sematang ionCube, jadi diperlakukan sebagai penghalang teknis dasar, bukan jaminan penuh.
- Build pipeline menambahkan tahap "encode" setelah lapisan bank digabung dengan MASTER, sebelum paket di-zip untuk on-prem.
- Lapisan bank milik tim luar tidak wajib dienkode karena mereka sendiri pemiliknya, tetapi tetap bisa dienkode bila bank meminta kerahasiaan tambahan.
- Karena proteksi teknis gratis ini terbatas, perjanjian kerja (NDA) dengan bank dan tim luar menjadi lapisan perlindungan utama, bukan sekadar cadangan.
- File yang sampai ke browser (hasil render Blade, CSS, JS publik) tidak bisa disembunyikan dari siapa pun yang membuka aplikasinya. Enkripsi hanya berlaku untuk kode PHP di server.

## Syarat Wajib Sejak Hari Pertama

- **Audit trail**: setiap aksi tulis (create/update/delete) pada data penting tercatat dengan pelaku, waktu, dan data sebelum/sesudah.
- **Keamanan data sensitif**: kolom sensitif (kredensial, data pribadi) terenkripsi di database dan disamarkan di log/export.
- **Permission menu**: akses tiap menu/modul diperiksa per bank dan per role sebelum modul dimuat, bukan hanya disembunyikan di UI.
- **Observability aplikasi**: tiap instalasi bank mengirim log error/exception terstruktur (bukan cuma status fitur) ke layanan pemantauan yang bisa dilihat tim internal, memakai tool gratis/self-hosted (mis. Sentry self-hosted) — supaya crash atau error di satu bank ketahuan tanpa tim internal perlu mengakses data bisnisnya.
- **Backup rutin terjadwal**: database tiap bank dan database Portal di-backup otomatis secara berkala (bukan cuma backup sesaat sebelum patch), dengan proses restore yang pernah diuji, supaya kehilangan data di luar skenario patch (disk rusak, salah hapus, dll) tetap bisa dipulihkan.

Semuanya dibangun sebagai bagian inti MASTER dan operasional sejak rilis pertama (middleware dan service bersama, atau job terjadwal), bukan ditambahkan belakangan per modul atau per bank.

## Migrasi dari Project Lama

- Project lama (core-bank sekarang) tetap berjalan dan menerima fitur baru selama MASTER dibangun.
- Fitur dengan scope luas, dipakai banyak bank, dikerjakan di project lama dan dicatat dalam daftar "fitur untuk dipindahkan ke MASTER", untuk ditulis ulang saat bank itu pindah ke MASTER.
- Fitur dengan scope kecil khusus satu bank (contoh: kolom tambahan khusus bank itu) tetap dikerjakan langsung di project lama pada bagian bank itu saja, dan tidak wajib dipindahkan sampai bank tersebut bermigrasi ke MASTER.
- 10 bank yang ada dipindah satu per satu ke arsitektur baru setelah MASTER dan minimal satu bank percontohan terbukti stabil; urutan dan jadwalnya ditentukan di tahap rencana implementasi.
- Test yang sudah ada di project lama (sekitar 60 file, mencakup escaping, permission menu, data sensitif) dipakai sebagai daftar acuan perilaku yang harus tetap benar di MASTER baru.

### Temuan dari Pengecekan Langsung ke Kode Project Lama

Dicek langsung ke `composer.json`, `config/database.php`, `app/Modules/`, dan middleware project lama (bukan cuma dugaan dari deskripsi):

- **Project lama bukan "satu VM per bank" — dia satu aplikasi yang sama melayani semua bank sekaligus**, lewat tabel `bank` pusat (host/nama DB/kredensial tiap bank, password terenkripsi) dan middleware (`SetTenantDatabaseMonolith`) yang mengganti koneksi DB `tenant` secara dinamis per request berdasarkan bank yang login. Tapi project lama **sudah punya cikal-bakal mode on-prem**: toggle `banking_portal.onprem.enabled` yang, kalau aktif, memakai config statis satu-bank alih-alih lookup ke tabel `bank`. MASTER pada dasarnya adalah versi bersih dari mode on-prem ini, dibangun dari nol sebagai package terpisah — bukan pengganti mode monolith/SaaS-nya (itu tetap jalan sendiri, perlu dikonfirmasi ke tim apakah akan dipensiunkan juga atau terus dipakai di luar bank yang pindah ke MASTER).
- **Sistem resolusi module/override project lama sudah sangat mirip rancangan MASTER**: `ModuleFactory::make()` resolve class `App\Modules\Sources\{BANK}\{Nama}` lalu fallback ke `App\Modules\Sources\MASTER\{Nama}`, murni lewat `class_exists()` — tanpa FEATURE_MAP atau daftar bank didukung, persis semangat "tanpa registrasi" yang dipakai MASTER. Tapi di produksi sudah ada 2 pengecualian kecil yang terpaksa ditambah (alias feature-code untuk 3 halaman, dan 1 bank yang dibatasi ke daftar menu tetap) — sinyal nyata bahwa murni konvensi kadang butuh jalan keluar sempit setelah dipakai lama; MASTER tidak perlu menambah jalan keluar itu dari awal, tapi baik untuk diingat kalau nanti muncul kasus serupa.
- **Query modul project lama pakai `DB::table()` mentah, tanpa paginasi sama sekali** (`->get()` ambil semua baris yang lolos filter), dan menangani perbedaan skema antar bank dengan `getSchemaBuilder()->hasColumn(...)` di tengah query MASTER-nya sendiri (contoh: `MerchantRef` cek apakah kolom `is_hunian_active`/`reward_type_id` ada sebelum dipakai). Ini mengonfirmasi dua hal: pindah ke Eloquent + cursor pagination di MASTER baru memang perbaikan nyata (bukan preferensi netral), dan perbedaan skema antar bank itu nyata terjadi — pekerjaan porting modul asli nanti (bukan di Plan 1 ini) harus menaruh penanganan semacam itu di `overrides/queries/{key}.php` milik bank yang bersangkutan, bukan di-hardcode balik ke query MASTER.
- **Escaping HTML manual** (`e($value)` dipanggil satu-satu di tiap method render) karena tabel lama merender HTML mentah di PHP. Blade + Livewire di MASTER baru otomatis escape, jadi kelas risiko XSS ini hilang dengan sendirinya, bukan sesuatu yang perlu ditiru.
- **Pola rollout permission yang baik untuk dicontoh nanti**: middleware `EnforceMenuPermission` sudah punya mode bertahap `log` (cuma catat) / `enforce` (tolak) / `off`, dipakai saat menambah pengecekan permission baru ke sistem yang sudah jalan. Pola graduated-rollout ini relevan untuk rencana Feature Activation & Status Reporting nanti, bukan untuk Plan 1 (yang modulnya masih sintetis).
- Stack yang sudah dikonfirmasi (PHP 8.4, Laravel 12, Tailwind v3 lewat `tailwind.config.js`, tanpa Livewire) sudah sesuai dugaan di bagian Batasan — tidak ada kontradiksi baru.

### Temuan Lanjutan: Lapisan CRUD Project Lama

Dicek lebih dalam ke `app/Core/Crud/CrudService.php`, `CrudHandlerResolver.php`, dan beberapa Handler (`BankHandler`, dll). Tiga temuan ini jadi bukti konkret kenapa pengerasan di Task 6 Plan 1 (whitelist + validasi) bukan langkah pencegahan teoretis, tapi menutup celah yang nyata ada di produksi hari ini:

- **Proteksi mass-assignment project lama berbasis skema tabel, bukan field yang dideklarasikan form**: `CrudService::onlyTableColumns()` cuma menyaring `$data` ke kolom yang BENAR-BENAR ADA di tabel (`getColumnListing`) — bukan ke field yang memang dimaksudkan bisa diisi user. Artinya kolom sensitif apa pun (selama dia kolom asli di tabel itu) tetap bisa ditulis lewat request kalau namanya ikut dikirim. Untuk **create**, ada lapisan tambahan opsional lewat `$handler->fields()` (mapping field request → kolom), tapi untuk **update**, lapisan itu TIDAK dipakai sama sekali — request mentah langsung disaring hanya dengan `onlyTableColumns()` lalu langsung `UPDATE`. Satu-satunya pertahanan tambahan yang ada adalah blocklist manual per-handler, contoh `BankHandler::beforeUpdate()` yang `unset($data['password'])` — proteksi opt-out yang gampang lupa ditambahkan tiap ada kolom sensitif baru, dibanding opt-in (whitelist `formFields()`) yang dipakai MASTER baru.
- **Audit trail tidak otomatis untuk semua aksi**: `CrudService::create()` memanggil `auditTrailValue()` secara eksplisit, tapi `update()` dan `delete()` di service generik ini SAMA SEKALI TIDAK memanggilnya — pencatatan audit untuk update/delete baru ada kalau developer handler tertentu menambahkannya manual (dan tidak semua handler melakukannya). `Auditable` trait berbasis Eloquent model event di MASTER baru (Task 11) menutup celah ini secara struktural: audit jalan otomatis untuk create/update/delete tanpa bergantung pada developer modul mengingatnya.
- **Konvensi override `class_exists()` yang sama muncul lagi (kali ketiga)**: `CrudHandlerResolver` resolve `App\CrudHandlers\{BANK}\{Table}Handler` → fallback `App\CrudHandlers\{Table}Handler`, identik semangatnya dengan `ModuleFactory`. Tapi pengecualian NTT (dibatasi ke daftar menu tetap) ternyata harus di-hardcode LAGI di sini sebagai daftar terpisah (`NOT_FOR_BANK['NTT']`), duplikat dari `PROJECT_MENU_ONLY_BANKS` di `ModuleFactory`. ini bukti konkret kenapa Feature Gate dua-syarat (versi diadopsi + flag aktif di DB tenant) di MASTER penting: satu sumber kebenaran untuk "bank ini belum punya fitur X", bukan daftar pengecualian yang harus diduplikasi manual di tiap lapisan kode setiap kali ada bank yang tertinggal.
- **Resolusi bank code tersebar di banyak sumber** (`route('bank')`, request attribute, `session('bank_code')`, `config('banking_portal.onprem.bank_code')`, payload JWT) tergantung mode deployment yang sedang aktif. Di MASTER, karena satu VM = satu bank, ini jadi satu nilai config statis saja — seluruh kelas kerumitan ini hilang dengan sendirinya, bukan sesuatu yang perlu ditiru polanya.

## Risiko & Kendala Umum

- **Kepatuhan dan audit keamanan bank**: sebagian bank mewajibkan audit IT sebelum sistem dipasang, dan tim audit bisa menolak kode yang di-encode karena tidak bisa diperiksa dengan tool analisis statis mereka. Perlu dikonfirmasi ke bagian IT/compliance tiap bank sebelum phpBolt dijadikan standar baku.
- **Kontrak modul yang pelan-pelan retak**: tanpa yang menjaga, "override penuh" (jalan keluar untuk kasus ekstrem) bisa jadi kebiasaan, dan arsitektur ini perlahan kembali seperti project lama.
- **Bank on-prem yang menunda update**: proses persetujuan internal bank sering lambat, sehingga MASTER perlu mendukung beberapa versi lama sekaligus, terutama untuk patch keamanan.
- **Migrasi database yang tidak bisa dibatalkan bersih**: rollback otomatis mudah gagal kalau migrasi tidak dijaga tetap aditif (hanya tambah, tidak mengubah bentuk tabel yang sudah ada).
- **Portal sebagai satu-satunya titik provisioning**: karena hanya ada satu instance, Portal yang bermasalah menghentikan pembuatan bank baru dan pemasangan patch untuk semua bank, meskipun aplikasi bank yang sudah berjalan di VM masing-masing tidak ikut terganggu. Portal perlu backup dan monitoring tersendiri.
- **Beban operasional mengelola banyak developer eksternal**: teknis sudah diatur lewat repo terpisah, tapi proses memberi dan mencabut akses saat developer keluar-masuk tetap butuh checklist dan penanggung jawab.

## Yang Diserahkan ke Tim Pembangun

Hal berikut didetailkan pada tahap rencana implementasi, bukan di dokumen ini:

- Daftar modul mana yang dibangun lebih dulu di MASTER (urutan prioritas).
- Skema teknis "titik ekstensi" (format file/array, penamaan konfigurasi).
- Nama dan struktur package registry privat untuk MASTER (GitLab Package Registry atau alternatif lain).
- Template CI/CD untuk repo bank, baik internal maupun tim luar.
- Bank percontohan pertama untuk arsitektur baru.
- Detail kontrak/NDA dengan developer tim luar terkait akses ke paket MASTER privat.

## Kesimpulan

- **Arsitektur**: MASTER dibangun dari nol sebagai satu-satunya sumber kode fitur bersama, skema database lama tetap dipakai. Disusun lewat Pendekatan B: `master` (package privat berversi), `portal-provisioning` (aplikasi Portal), `banks-internal` (bank yang dioperasikan tim sendiri), dan `bank-<kode>` (repo terpisah untuk bank yang dioperasikan tim luar/IT bank).
- **Override per bank**: lewat kontrak modul (kolom, query, slot), bukan salin halaman; untuk kasus ekstrem (sekitar 90% beda) tersedia override penuh per modul — cukup dengan meletakkan file implementasinya di `overrides/`, tanpa pendaftaran terpisah — dan tetap dibungkus middleware bersama (audit trail, permission, export).
- **Elemen global per modul**: tombol CRUD standar + export/import, aksi custom, filter, dan field form masing-masing satu implementasi di MASTER, dipakai semua modul — modul hanya mendeklarasikan mana yang aktif/dipakai, bukan menulis ulang.
- **Front-end & keamanan input**: tanpa form submit tradisional — interaksi modul lewat Livewire (bukan API JSON terpisah); paginasi list pakai cursor/keyset (bukan offset), chunking khusus proses background; `CrudActionService` membatasi tulis hanya ke field yang dideklarasikan (`formFields()`) dan memvalidasinya sebelum menulis.
- **Deployment**: satu VM per bank, selalu — Cloud per bank (infrastruktur tim sendiri) atau On-prem per bank (VM milik bank). Portal-Provisioning satu-satunya layanan yang jalan sebagai instance tunggal untuk semua bank. Karena satu VM melayani satu bank, MASTER tidak perlu lagi resolve tenant per-request seperti project lama.
- **Rilis & adopsi fitur**: MASTER rilis versi semver, tiap rilis otomatis membuka merge request ke semua repo bank; bank memilih sendiri kapan mengadopsi (opt-in). Fitur yang sudah terkirim lewat versi baru bisa tetap nonaktif lewat feature flag sampai bank itu menyalakannya sendiri.
- **Aktivasi & status fitur per bank**: status "fitur aktif" tersimpan di database, bukan file — dicatat di database Portal (log/audit) lalu didorong ke database tenant bank itu sendiri; aplikasi bank membacanya secara lokal saat runtime. Dua syarat sebelum menu muncul: versi MASTER sudah diadopsi, dan fitur+menu+permission terdaftar aktif di database tenant bank itu. Untuk memantau status dari Portal tanpa Portal perlu menyambung ke database bank, tiap bank melapor sendiri secara berkala (`status:report`, satu arah keluar dari bank) — bukan ditarik oleh Portal.
- **Keamanan kode on-prem**: dienkode dengan phpBolt (gratis, bukan ionCube), diperlakukan sebagai penghalang teknis dasar saja; NDA dengan bank dan tim luar jadi lapisan perlindungan utama.
- **Syarat wajib sejak hari pertama**: audit trail, enkripsi data sensitif, permission menu per modul, observability (log error ke tool gratis/self-hosted), dan backup rutin terjadwal (bank maupun Portal) dengan proses restore yang teruji.
- **Akses & peran**: Portal hanya bisa diakses developer internal, tanpa kecuali. Tim luar/IT bank hanya menjalankan deploy dan menyesuaikan `bank.config.php` miliknya sendiri; kode override tetap selalu ditulis developer internal.
- **Yang sengaja di luar cakupan**: tidak mengubah skema database, tidak membuat UI publik baru, tidak memigrasikan 10 bank lama sekaligus, dan tidak menyediakan Disaster Recovery/failover otomatis atau kepatuhan regulasi OJK/BI di level arsitektur — itu tanggung jawab masing-masing bank/klien sendiri.
- **Migrasi dari project lama**: project lama tetap jalan dan menerima fitur selama MASTER dibangun; fitur berscope besar ditulis ulang di MASTER, fitur kecil khusus satu bank tetap di project lama; 10 bank yang ada pindah satu per satu setelah bank percontohan terbukti stabil.
- **Masih terbuka untuk tahap rencana implementasi**: urutan modul yang dibangun lebih dulu, skema teknis titik ekstensi, package registry privat yang dipakai, template CI/CD, bank percontohan pertama, dan detail kontrak/NDA dengan tim luar.
