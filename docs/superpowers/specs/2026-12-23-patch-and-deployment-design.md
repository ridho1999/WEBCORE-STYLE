# Patch & Deployment — Desain

**Status:** Draft, dieksekusi otomatis atas instruksi eksplisit pemilik produk ("lanjutkan semua fitur sampai selesai") — tidak ada jeda review manusia sebelum eksekusi; keputusan desain di bawah adalah ruling pelaksana, dicatat supaya bisa dikoreksi belakangan.
**Repo yang disentuh:** `portal-provisioning` (pembuatan file patch), `webcore-style` (command pemasangan patch di sisi bank, dijalankan lewat package `core-bank/master` yang terpasang di VM bank)
**Berangkat dari:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md`, bagian "Patch & Deployment" — **ditulis setelah Plan 5 selesai**, sehingga bisa mengacu ke bentuk paket bank yang SUDAH nyata (hasil `PackageBuilderService::bundleEncodedMaster()`, bukan lagi rujukan VCS mentah).

## Ruling Cakupan: Patch MASTER saja, bukan Patch Bank

Spec arsitektur menyebut dua jenis patch: *patch MASTER* (berlaku ke semua bank, tidak menyentuh lapisan bank) dan *patch bank* (khusus satu bank). Repo `banks-internal` dan `bank-<kode>` (tempat lapisan override bank hidup) **tidak ada di dua repo yang saya kerjakan** (`webcore-style`, `portal-provisioning`) — keduanya di luar jangkauan saya sepenuhnya di sandbox ini. **Ruling: plan ini hanya membangun mekanisme untuk patch MASTER.** Mekanisme pemasangan (`master:patch-check`/`master:patch-apply` di MASTER) sengaja ditulis format-agnostic terhadap ASAL patch — ia hanya membaca manifest + file payload tanpa peduli apakah pembuatnya mendiff dua versi MASTER atau dua versi lapisan bank — jadi begitu repo bank sungguhan ada, patch bank tinggal memakai pembuat (builder) yang berbeda tapi APPLY-nya otomatis sudah kompatibel, tanpa perubahan di MASTER. **Biaya kalau ruling ini salah:** tidak ada pekerjaan dibongkar ulang — hanya builder patch-bank yang perlu ditulis nanti di repo yang belum ada; mekanisme apply tetap valid.

## Intent & Kenapa

Spec arsitektur menuntut: MASTER naik versi tanpa menyentuh override bank, tapi bank di VM sendiri (termasuk yang on-prem, dioperasikan tim luar lewat satu perintah CLI) butuh cara memasang versi baru itu **tanpa** menjalankan ulang seluruh pipeline build-dan-install Composer (yang untuk bank on-prem berarti mengirim ulang seluruh paket, termasuk source MASTER yang di-encode ulang — mahal dan, untuk bank yang jaringannya terbatas, tidak praktis dilakukan tiap ada patch kecil). Sampai saat ini (dicek langsung: tidak ada baris `patch` atau `Patch` di kedua repo) tidak ada mekanisme ini sama sekali — update MASTER hanya bisa disebar lewat build ulang paket penuh.

## Goals

- Portal bisa membuat satu file patch dari selisih dua build bank yang sudah ada di disk (`storage_path('app/builds/...')`, dihasilkan `PackageBuilderService::build()`), tanpa membangun ulang apa pun — murni diffing.
- File patch membawa manifest (versi asal, versi tujuan, daftar file berubah/ditambah/dihapus beserta checksum sebelum-dan-sesudah, daftar migrasi baru, changelog bebas) dan payload file — **tidak pernah** berisi `.env`, kunci, atau kredensial apa pun, konsisten dengan batasan global yang sudah berlaku di `PackageBuilderService`.
- MASTER (dipasang di VM bank mana pun, lewat jalur path-repository atau VCS-require) punya `master:patch-check` (simulasi murni, tidak pernah menulis apa pun) dan `master:patch-apply` (validasi versi, backup otomatis — pakai ulang `master:backup-database` dari Plan 5 — pasang file, jalankan migrasi baru, rollback otomatis kalau gagal — pakai ulang `master:backup-restore`).
- Satu alur dan satu format file yang sama dipakai baik dipanggil otomatis oleh pipeline tim inti maupun manual oleh IT bank lewat CLI — tidak ada percabangan kode untuk "siapa yang menjalankan", sesuai spec.
- Bank yang tertinggal berapa pun versi cukup dipasangkan SATU file patch dari versi lamanya langsung ke versi tujuan (bukan rantai patch berurutan) — ini otomatis terpenuhi karena pembuatan patch murni mendiff dua titik versi apa pun, tidak harus berurutan.

## Non-Goals

- Patch bank (lapisan override) — lihat ruling cakupan di atas.
- Pipeline CI/CD otomatis yang benar-benar memicu `patch:create`/`patch:apply` terjadwal — di luar scope; yang dibangun hanya command-command CLI-nya, siap dipanggil pipeline mana pun yang user siapkan sendiri.
- SQL menu/permission sebagai artefak terpisah dari migrasi. Dicek langsung: `MenuPermissionService` (webcore-style) murni baca-tulis runtime ke tabel `menu_permissions` lewat query biasa (`DB::table(...)->where(...)->exists()`), dan migrasi `2026_01_01_000002_create_menu_permissions_table.php` hanya membuat skema tabel kosong — **tidak ada fixture SQL seed statis di repo manapun untuk baris menu/permission**. Spec menyebut "SQL menu/permission" sebagai bagian terpisah dari "migrasi database", tapi karena codebase ini tidak (belum) punya mekanisme seed-fixture terpisah untuk data itu, baris menu/permission baru (kalau ada) sampai ke bank lewat migrasi baru yang menyisipkan baris itu sendiri (pola Laravel biasa: migration yang juga mengisi data) — ditangani oleh mekanisme "migrasi baru" yang sudah ada di plan ini, bukan mekanisme kedua yang terpisah. **Biaya kalau ruling ini salah** (ternyata nanti memang perlu artefak SQL seed terpisah dari migrasi): mekanisme patch tidak perlu dibongkar — tinggal menambah satu direktori baru di manifest (`sql/`) dan satu langkah apply baru menjalankan file itu dalam transaksi, pola yang sudah ada untuk migrasi tinggal diulang untuk direktori baru itu.
- Dry-run migrasi yang benar-benar menjalankan lalu rollback migrasi di `patch:check` untuk memverifikasi tanpa efek — berisiko (migrasi destruktif/non-reversible bisa gagal di-rollback bersih, sudah jadi salah satu risiko yang dicatat spec sendiri). `patch:check` hanya melaporkan NAMA migrasi yang akan berjalan, tidak mengeksekusinya.
- Mendaftarkan ulang `master:patch-apply` ke Scheduler (seperti `master:backup-database` didaftarkan `->daily()`) — memasang patch tidak pernah otomatis terjadwal tanpa keputusan eksplisit operator, konsisten dengan spec: ini selalu tindakan yang dipicu sengaja (pipeline ATAU IT bank), bukan tugas latar belakang.

## Anti-Goals

- `patch:apply` yang melaporkan sukses padahal sebagian file gagal ditulis atau migrasi gagal di tengah jalan (kegagalan diam-diam) — harus exit non-zero, log jelas, dan rollback terjadi nyata (dapat diverifikasi lewat isi file/DB setelahnya), bukan sekadar pesan "rolled back" tanpa pembuktian.
- `patch:apply` berjalan tanpa validasi versi lalu merusak instalasi yang sudah tertinggal/terlalu maju dibanding asumsi patch — validasi versi adalah **hard gate**, tidak ada `--force` untuk melewatinya (beda dari peringatan checksum-drift yang bersifat informasional, lihat Keputusan Desain).
- Dua proses (`master:backup-database`/`master:backup-restore` dari Plan 5, dan `master:patch-apply` yang baru) berjalan bersamaan tanpa saling kenal, menimpa satu sama lain — ketiganya harus berbagi SATU lock yang sama, bukan lock terpisah per command yang saling buta.
- File patch yang bisa membawa `.env`/kredensial lewat payload-nya meski builder-nya "lupa" menyaring — harus ada pemeriksaan defense-in-depth di SISI APPLY juga (menolak memasang patch yang payload-nya mengandung nama file terlarang), bukan cuma dipercayakan ke builder.

## Batasan Global (berlaku ke semua task di plan implementasi nanti)

- Tidak ada tools berbayar.
- Tidak ada secret (kredensial, token, DSN) dalam file patch apa pun — hanya nama/path file dan isinya yang memang bagian dari source MASTER itu sendiri.
- `patch:apply` harus idempotent terhadap migrasi (memakai `php artisan migrate` bawaan Laravel, yang sudah idempotent lewat tabel `migrations`) — tidak boleh menjalankan ulang migrasi yang sudah tercatat jalan.
- Checksum pakai SHA-256, konsisten dengan konvensi yang sudah dipakai (`Composer\InstalledVersions`, cek versi) di Plan 5.
- Lock file dan path backup memakai konfigurasi `master.backup.*` yang SUDAH ada dari Plan 5 (tidak membuat namespace config baru untuk hal yang secara konsep sama).
- Commit per task, test dulu (TDD), tidak ada perubahan skema database yang destruktif (hanya additive, sesuai batasan arsitektur).

## Keputusan Desain

### 1. Bentuk file patch

Satu file `.zip` dengan struktur:

```
manifest.json
files/
  <path relatif terhadap vendor/core-bank/master/>...
migrations/
  <nama_file_migrasi_baru>.php...
```

`manifest.json`:

```json
{
  "patch_type": "master",
  "from_version": "1.1.0",
  "to_version": "1.2.0",
  "changelog": "teks bebas dari operator",
  "created_at": "2026-12-23T10:00:00+00:00",
  "changed_files": [
    {"path": "src/Services/Foo.php", "from_sha256": "...", "to_sha256": "..."}
  ],
  "added_files": [
    {"path": "src/Services/Bar.php", "to_sha256": "..."}
  ],
  "removed_files": [
    {"path": "src/Services/Old.php", "from_sha256": "..."}
  ],
  "new_migrations": ["2026_12_23_000010_add_bar_table.php"]
}
```

`changed_files` membawa checksum SEBELUM dan SESUDAH (bukan cuma sesudah) — ini keputusan disengaja (lihat Review Focus): `patch:check`/`patch:apply` bisa mendeteksi kalau file saat ini di bank TIDAK cocok dengan `from_sha256` yang diharapkan (drift lokal) dan melaporkannya sebagai peringatan, meski tetap mengizinkan apply jalan (lihat poin 3) karena patch mengganti file utuh, bukan menambal baris.

Payload `files/` HANYA berisi isi file untuk `changed_files` + `added_files` (file yang dihapus tidak butuh isi, cukup namanya di manifest). `migrations/` hanya berisi file migrasi baru itu sendiri (bukan seluruh direktori migrations).

### 2. `PatchBuildService` (portal-provisioning) — murni diffing, tanpa membangun ulang apa pun

`PatchBuildService::build(string $fromBuildPath, string $toBuildPath, string $changelog): string` menerima DUA path direktori build yang SUDAH ADA di disk (hasil `PackageBuilderService::build()` sebelumnya, biasanya dari dua waktu build berbeda untuk bank yang sama) dan mengembalikan path file `.zip` yang dihasilkan di `storage_path('app/patches/...')`.

**`from_version`/`to_version` TIDAK diterima sebagai argumen terpisah** — keduanya dibaca langsung dari `version` key di `{$fromBuildPath}/vendor-master/composer.json` dan `{$toBuildPath}/vendor-master/composer.json` (persis file yang sama distempel `installedMasterVersion()` di `PackageBuilderService::buildVendorMasterComposerJsonContents()`, Plan 5). Ini satu sumber kebenaran: operator tidak bisa salah ketik versi yang tidak cocok dengan kode yang sebenarnya dibundel di path itu — kalau mau, file itu SENDIRI yang menyatakan versinya, bukan parameter CLI terpisah yang bisa meleset dari isi sebenarnya.

**Ruling: hanya menerima build yang `bundle_encoded_master = true` (punya folder `vendor-master/`)** — kalau salah satu dari dua path yang diberikan tidak punya `vendor-master/src`, service menolak dengan pesan jelas ("build ini tidak membundel MASTER, tidak ada yang bisa didiff untuk patch MASTER"), karena build non-bundled hanya berisi 4 file konfigurasi tanpa source MASTER sama sekali — tidak ada dasar untuk membuat patch MASTER darinya.

Diffing dilakukan dengan membandingkan isi `vendor-master/src/`, `vendor-master/resources/`, `vendor-master/database/migrations/` secara rekursif antara dua path (relatif terhadap `vendor-master/`, bukan `vendor/core-bank/master/` — path mapping ke lokasi instalasi sebenarnya di bank terjadi di sisi APPLY, bukan di sisi BUILD, supaya builder tidak perlu tahu detail instalasi Composer di VM bank). File yang ada di kedua sisi dengan isi sama dilewati; beda isi masuk `changed_files`; hanya ada di `to` masuk `added_files`; hanya ada di `from` masuk `removed_files`. File migrasi baru (ada di `to` tapi tidak di `from`, dicek dari `vendor-master/database/migrations/`) masuk `new_migrations` sekaligus disalin ke `migrations/` dalam zip.

**Pemeriksaan tolak-secret eksplisit sebelum file ditulis ke payload:** nama file yang persis `.env` atau cocok pola `*.key`/`*.pem` ditolak dengan exception (defense-in-depth meski `vendor-master/` secara desain tidak seharusnya pernah berisi file semacam itu — dicek langsung di Plan 5: `bundleEncodedMaster()` hanya menyalin `src/`, `resources/`, `database/`, jadi secara struktural memang tidak mungkin ada `.env` di sana, tapi pemeriksaan ini tetap ditulis sebagai jaring pengaman eksplisit, bukan diasumsikan aman oleh struktur yang kebetulan begitu hari ini).

### 3. `master:patch-check` dan `master:patch-apply` (webcore-style) — gerbang versi keras, drift lunak

Keduanya membuka file patch, baca manifest, lalu:

1. **Gerbang versi (keras, tanpa `--force`):** `Composer\InstalledVersions::getVersion('core-bank/master')` HARUS cocok dengan `manifest.from_version` (setelah normalisasi string versi yang sama dengan `installedMasterVersion()` di `PackageBuilderService`, Plan 5) — kalau tidak cocok, exit `self::FAILURE` dengan pesan jelas sebelum menyentuh apa pun.
2. **Peringatan drift (lunak, tidak memblokir):** untuk tiap `changed_files`/`removed_files`, hitung SHA-256 file yang saat ini terpasang di `vendor/core-bank/master/{path}` dan bandingkan ke `from_sha256`. Kalau beda, cetak peringatan (file ini sudah diubah secara lokal sejak versi `from_version`) tapi TIDAK menghentikan proses — patch mengganti seluruh isi file, jadi drift pada isi lama tidak relevan terhadap keberhasilan penggantian.
3. **Daftar migrasi:** cetak nama-nama di `new_migrations` sebagai "akan dijalankan" — `patch:check` berhenti di sini (tidak pernah menulis apa pun). `patch:apply` lanjut ke langkah 4 dst.
4. **Lock bersama:** `master:patch-apply` mengambil `flock` non-blocking pada FILE LOCK YANG SAMA dipakai `master:backup-database`/`master:backup-restore` (Plan 5) — bukan lock terpisah. Gagal mengambil lock (sedang dipakai command lain) → `self::FAILURE` segera, tanpa menyentuh apa pun.
5. **Backup otomatis sebelum apply:** panggil logic backup database yang sama dipakai `master:backup-database` (lewat `Artisan::call()` di dalam proses yang sama, bukan menjalankan ulang seluruh command class dari CLI terpisah — described exactly in task brief), DAN ambil snapshot file: `tar.gz` setiap file yang ada di `changed_files`/`removed_files` (isi SEBELUM diganti) ke direktori backup yang sama (`config('master.backup.path')`), sebelum menyentuh satu file pun.
6. **Pasang:** tulis setiap file `changed_files`/`added_files` dari payload `files/` ke `vendor/core-bank/master/{path}`; hapus setiap file `removed_files`; salin file di `migrations/` payload ke `vendor/core-bank/master/database/migrations/`; jalankan `Artisan::call('migrate', ['--force' => true])` (idempotent, hanya migrasi yang belum pernah tercatat jalan yang benar-benar dieksekusi).
7. **Rollback otomatis bila gagal:** exception di langkah 6 manapun → tangkap, `Log::error(...)`, kembalikan DB dari backup barusan (logic yang sama dipakai `master:backup-restore`), kembalikan file dari snapshot tar.gz barusan, exit `self::FAILURE` dengan pesan jelas — BUKAN pesan generik "gagal", harus menyebut file/migrasi mana yang gagal dan bahwa rollback sudah/belum berhasil.
8. **Sukses:** `Log::info(...)`, cetak versi baru yang sekarang terpasang, exit `self::SUCCESS`.

**Pemeriksaan tolak-secret di sisi APPLY juga** (anti-goal): sebelum langkah 6 menulis apa pun, pindai `files/` di payload untuk nama file `.env`/`*.key`/`*.pem` — temukan satu saja → tolak seluruh patch sebelum menyentuh apa pun, exit `self::FAILURE`. Ini jaring pengaman independen dari pemeriksaan builder di poin 2 — MASTER tidak boleh mempercayai patch yang diterimanya datang dari `PatchBuildService` miliknya sendiri yang "pasti sudah bersih"; patch bisa saja dibuat manual atau dari builder lain nantinya (patch bank, misalnya).

## Review Focus

Lima kelas input/kegagalan paling mungkin merugikan, dalam urutan risiko:

1. **Migrasi baru gagal di tengah jalan setelah sebagian file sudah ditulis** — `patch:apply` harus mengembalikan file YANG SUDAH DIGANTI ke isi lama (dari snapshot) selain database, bukan cuma database — tes task pemasangan harus memverifikasi isi file kembali ke byte yang sama seperti sebelum apply, bukan cuma status command.
2. **Versi terpasang tidak cocok `from_version`** — harus gagal SEBELUM menyentuh file apa pun atau mengambil lock sekalipun; tes harus memverifikasi tidak ada file yang tersentuh dan tidak ada backup yang dibuat saat gerbang versi ini menolak.
3. **Patch dipasang bersamaan dengan backup/restore terjadwal yang sedang berjalan** — lock bersama harus benar-benar mencegah ini; tes harus mensimulasikan lock sedang dipegang proses lain dan memverifikasi `patch:apply` menolak segera tanpa mencoba menunggu.
4. **File patch berisi `.env`/kredensial (builder gagal menyaring, atau patch tidak berasal dari `PatchBuildService`)** — harus ditolak di sisi APPLY, bukan cuma dipercaya aman dari sisi BUILD; tes harus membuat zip patch manual yang menyelundupkan `.env` dan memverifikasi `patch:apply` menolaknya sebelum menulis apa pun.
5. **Dua build path yang diberikan ke `PatchBuildService` sama-sama tidak membundel MASTER** (`bundle_encoded_master=false` di salah satu atau keduanya) — harus ditolak dengan pesan jelas di sisi BUILD, bukan menghasilkan patch kosong atau error samar belakangan.

---
