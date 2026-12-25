# master

Package privat MASTER untuk Core Bank — satu-satunya sumber kebenaran fitur bersama,
di-clone per bank lewat lapisan override kecil (bukan salinan kode penuh).

Lihat spec: docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md
Lihat plan: docs/superpowers/plans/2026-12-14-master-core-kontrak-modul.md

## Instalasi bank baru — Portal status reporting (WAJIB)

Package ini mendaftarkan sendiri scheduled task `master:report-status` ke Laravel
Scheduler milik aplikasi host (lihat `MasterServiceProvider::boot()`), tapi
Scheduler Laravel **tidak jalan sama sekali** tanpa cron host yang memicunya.
Baris cron berikut WAJIB ada di setiap VM bank — ini syarat, bukan opsional:

```
* * * * * cd /path-to-bank-app && php artisan schedule:run >> /dev/null 2>&1
```

Tanpa baris ini, `master:report-status` tidak akan pernah jalan setiap 15 menit
seperti seharusnya, dan Portal akan menampilkan "belum pernah lapor" untuk bank
itu selamanya — bukan karena bug, tapi karena task terjadwalnya memang tidak
pernah dipicu.

Aplikasi host juga butuh entri berikut di `config/services.php`-nya sendiri
(bukan `bank.config.php` package ini — kredensial Portal bukan bagian dari
identitas bank):

```php
'portal' => [
    'base_url' => env('PORTAL_BASE_URL'),
    'token' => env('PORTAL_API_TOKEN'),
],
```

Dan dua key berikut di `.env` aplikasi host:

- `PORTAL_BASE_URL` — URL dasar Portal, mis. `https://portal.corebank.internal`.
- `PORTAL_API_TOKEN` — token bearer bank ini. Nilainya didapat dari tombol
  "Generate/Regenerate Portal Token" di halaman bank yang bersangkutan di Portal
  (repo `portal-provisioning`, sibling repo project ini). Token hanya ditampilkan
  sekali saat digenerate — salin segera ke `.env` ini.

## Backup & restore database (WAJIB)

Package ini mendaftarkan sendiri scheduled task `master:backup-database` ke
Laravel Scheduler milik aplikasi host (lihat `MasterServiceProvider::boot()`),
jalan **harian** (`->daily()`) — sama seperti `master:report-status`, task ini
juga butuh baris cron `php artisan schedule:run` di atas untuk benar-benar
dipicu.

`master:backup-database` men-dump koneksi `database.connections.tenant` lewat
`mysqldump`, menyimpannya sebagai file gzip (`{kode_bank}-{timestamp}.sql.gz`)
di `master.backup.path`, lalu menyapu file lama sesuai `master.backup.retention_days`
(file yang baru saja ditulis tidak pernah ikut tersapu, berapa pun nilai
`retention_days`-nya). Config yang tersedia (semua punya default, isi ulang di
`config/master.php` aplikasi host untuk override):

- `master.backup.path` — direktori penyimpanan file backup. Default:
  `storage_path('app/backups')`.
- `master.backup.mysqldump_path` — path/binary `mysqldump`. Default: `mysqldump`.
- `master.backup.mysql_path` — path/binary client `mysql` (dipakai `master:backup-restore`
  di bawah). Default: `mysql`.
- `master.backup.retention_days` — umur maksimum (hari) file backup sebelum
  dihapus. Default: `30`. Nilai `0`/negatif selalu dibulatkan ke minimum `1`.

`master:backup-restore {file}` me-restore salah satu file `.sql.gz` di atas ke
koneksi `database.connections.tenant`:

```
php artisan master:backup-restore demo-2026_12_23_120000.sql.gz
```

`{file}` **harus** berupa nama file di dalam `master.backup.path` — command
ini me-resolve path aslinya (`realpath()`) dan menolak (exit code `1`) nama
file apa pun yang keluar dari direktori tersebut (mis. `../../etc/passwd`)
atau yang tidak ada. Command ini **sengaja tidak dijadwalkan** di Scheduler —
restore bersifat destruktif (menimpa data tenant saat ini) dan hanya boleh
dipicu manual oleh operator.

### Apa yang ikut di-backup, dan privilege yang dibutuhkan

Backup dan restore adalah **satu kontrak**: restore hanya menghapus objek yang
bisa dibuat ulang dari dump, atau yang terbukti dibuat setelah dump diambil.

- **Tabel, view, trigger** selalu ikut di dump, dan selalu di-drop lalu dibuat
  ulang saat restore.
- **Stored procedure/function dan event** ikut di dump hanya kalau akun database
  boleh membaca *dan* membuatnya ulang (`CREATE ROUTINE` + `ALTER ROUTINE`,
  `EVENT`, dan — kalau `DEFINER`-nya akun lain — `SUPER`/`SET USER`; di MySQL 8
  juga `SYSTEM_USER`). Kalau tidak, backup tetap jalan, objek itu dicatat di log
  sebagai tidak ikut, dan restore **tidak menyentuhnya**.
- Routine yang **tidak berubah** sejak dump tidak di-drop, supaya privilege
  `EXECUTE` milik akun lain tetap utuh. Routine yang berubah atau hilang dibuat
  ulang; server menghapus privilege per-routine-nya, dan command menyebutkan
  routine mana yang privilege-nya perlu diberikan lagi. Pembanding "tidak
  berubah" memakai fingerprint definisi (dari `information_schema`, yang bisa
  kehilangan sebagian isi untuk definisi tertentu) ditambah timestamp
  `CREATED`/`LAST_ALTERED` server (resolusi detik) sebagai pengaman kedua.
  Yang dibandingkan adalah waktu pembuatan routine **asli** (seperti tercatat di
  dump) dengan waktu pembuatan routine **pengganti**, bukan lamanya proses
  backup+migration. Routine pengganti hanya bisa salah dianggap tidak berubah,
  dan dibiarkan memakai versi barunya, kalau fingerprint-nya kebetulan sama
  **dan** routine aslinya sendiri dibuat dalam detik server yang sama dengan
  saat ia di-drop lalu dibuat ulang. Artinya routine asli harus baru saja dibuat
  tepat sebelum dump diambil; routine yang sudah ada lebih lama dari itu tidak
  terkena.
- Dump dari versi lama package ini tidak mencatat routine/event, jadi restore
  dump tersebut membiarkan semua routine/event yang ada.

Sebelum men-drop apa pun, `master:backup-restore` menolak (exit code `1`) dump
yang tidak diakhiri marker `-- Dump completed`, dan akun yang tidak **terbukti**
punya semua privilege untuk mengimpornya kembali:

| Privilege | Kapan dibutuhkan |
|---|---|
| `SELECT`, `CREATE`, `DROP`, `ALTER`, `INSERT`, `LOCK TABLES`, `TRIGGER` | selalu |
| `CREATE VIEW` | dump berisi view |
| `CREATE ROUTINE`, `ALTER ROUTINE` | dump berisi stored procedure/function |
| `EVENT` | dump berisi event |
| `REFERENCES` | dump berisi foreign key (MySQL saja; pada `*.*` kalau menunjuk ke database lain) |
| `SUPER`/`SET USER` pada `*.*` (MySQL 8: `SET_USER_ID` dan `SYSTEM_USER`) | ada view/trigger/routine/event dengan `DEFINER` akun lain |
| `SUPER` pada `*.*`, atau `log_bin_trust_function_creators=1` di server | binary log aktif dan dump berisi trigger/function |

Privilege harus diberikan **langsung ke akun itu, pada seluruh database**. Yang
tidak bisa dipastikan dianggap tidak ada: privilege lewat role MySQL, grant per
tabel, atau grant wildcard (`bank\_%`) kalau ada grant lain yang lebih spesifik
tanpa privilege tersebut.

`master:patch-apply` menjalankan pemeriksaan yang sama **sebelum** menulis file
atau menjalankan migration, sehingga patch yang tidak mungkin di-rollback
ditolak sejak awal.

Privilege `TRIGGER` **wajib** walaupun database tidak memakai trigger: tanpa itu
trigger tidak terlihat, tidak ikut di dump, dan akan hilang saat restore.
Kedua command menolak jalan tanpanya. Backup harian tetap jalan dengan peringatan
di log, tetapi dump seperti itu ditolak saat restore kalau ada trigger lama yang
tidak tercatat di dalamnya — juga setelah privilege diberikan.

Catatan kompatibilitas: dump lama yang dibuat di host dengan opsi `skip-comments`
tidak punya marker `-- Dump completed`, sehingga ditolak. Pemeriksaan sebelum
restore/patch membaca seluruh dump empat kali; perhitungkan waktunya untuk
database besar.

Keterbatasan yang diketahui (jarang terjadi, tidak menutup restore): nama
routine yang secara teknis valid tapi mengandung baris baru (`\n`) bisa membuat
filter impor gagal di tengah jalan — identifier seperti ini nyaris tidak pernah
muncul dari pemakaian normal. Pemeriksaan privilege yang menggabungkan dua baris
grant wildcard yang tumpang-tindih (tanpa `ALL`) juga belum diuji selengkap
kasus lain, walau perilaku sebenarnya di server sudah benar.

Koneksi `tenant` di-resolve persis seperti Laravel (termasuk key `url` dan
`read`/`write`). Koneksi dengan lebih dari satu write host ditolak, karena
backup dan migration tidak bisa dijamin memakai host yang sama.

## Patch: periksa dan terapkan

Patch adalah file zip berisi selisih dua rilis MASTER, dibuat di Portal dengan
`patch:create`. Jalankan dari root aplikasi bank, di jam sepi: data yang ditulis
setelah backup dibuat akan hilang kalau patch gagal dan database di-rollback.

1. **Periksa.** Tidak menulis apa pun; exit code `0` berarti boleh diterapkan.

   ```
   php artisan master:patch-check /path/ke/patch.zip
   ```

   Patch ditolak kalau versi terpasang tidak sama dengan `from_version`, atau
   kalau isinya memuat file terlarang (`.env`, `*.key`, `*.pem`). Peringatan
   "drifted"/"Missing installed file" berarti file terpasang berbeda dari rilis
   asalnya. Ini tidak memblokir patch, tapi cari tahu dulu penyebabnya karena
   patch akan menimpa file tersebut.

2. **Terapkan.**

   ```
   php artisan master:patch-apply /path/ke/patch.zip
   ```

   Command ini mem-backup database dan file, menulis file baru, lalu menjalankan
   migration baru. Kalau ada yang gagal, database dan file dikembalikan otomatis
   dan exit code-nya `1`. Kalau muncul `ROLLBACK INCOMPLETE`, pulihkan manual
   memakai dump dan snapshot yang disebutkan di output.

3. **Perbarui autoloader** kalau aplikasi di-install dengan classmap
   authoritative (`composer install -a` / `--classmap-authoritative`):

   ```
   composer dump-autoload -a
   ```

   Dalam mode itu Composer hanya mengenal class yang sudah ada di classmap, jadi
   class yang ditambahkan patch tidak ditemukan ("Class not found") sampai
   perintah ini dijalankan, walaupun patch dilaporkan berhasil. Aplikasi, termasuk
   `php artisan`, bisa gagal boot sebelum itu; perintah Composer-nya tetap bisa
   dijalankan. Migration di dalam patch juga belum bisa memakai class baru
   tersebut.

4. **Muat ulang proses yang sedang berjalan.** PHP-FPM (OPcache) dan queue worker
   bisa tetap memakai kode lama:

   ```
   sudo systemctl reload php8.5-fpm   # sesuaikan nama service-nya
   php artisan queue:restart
   ```

   `queue:restart` hanya menyuruh worker berhenti setelah job yang sedang jalan;
   process manager (mis. Supervisor) yang menyalakannya lagi.

### Kapan harus memakai paket penuh

Patch hanya membawa file, tidak menjalankan Composer. Rilis yang mengubah
`composer.json` MASTER (mis. dependency baru) karena itu ditolak oleh
`patch:create` dan harus dikirim sebagai paket penuh. Migration lama yang diedit
atau dihapus juga tidak pernah ikut di patch; `patch:create` menampilkan
peringatan berisi nama file-nya.

### Versi terpasang

Setelah patch berhasil, versinya dicatat di `.installed-version` di dalam folder
package (`master.patch.install_path`, default `vendor/core-bank/master`). Selama
file itu ada, isinya dipakai sebagai versi terpasang; kalau tidak ada, dipakai
versi dari Composer.

**Paket on-prem (Portal) ikut membawa `.installed-version`-nya sendiri** di
dalam `vendor-master`, berisi versi yang sama dengan `composer.json`-nya.
Karena file itu bagian dari isi paket, cara memasang paket penuh yang baru
tidak lagi penting — baik dengan **menghapus dulu** folder `vendor-master`
lama lalu mengekstrak yang baru, maupun **mengekstrak langsung menimpa**
folder lama tanpa dihapus dulu — keduanya menimpa `.installed-version` lama
dengan yang baru, karena file itu ikut dalam isi paket yang sama yang
menimpanya.

**Yang masih perlu diperhatikan: install ulang lewat Composer** (bukan lewat
paket Portal). Menjalankan `composer install` dengan `composer.lock` yang
masih lama tidak memperbarui `core-bank/master` sama sekali, walau folder
`vendor/` dibangun ulang — versi yang tercatat tetap yang lama. Untuk benar-benar
pindah ke rilis `core-bank/master` yang baru lewat Composer, jalankan
`composer update core-bank/master` (atau update penuh) supaya package dan
versi yang tercatat benar-benar berpindah; sekadar membangun ulang `vendor/`
dari lock file lama tidak cukup.

Lokasi file bisa diganti lewat `master.patch.version_file`. Kalau diarahkan ke
luar folder package (`install_path`), catatan itu tidak lagi ikut dalam isi
paket sehingga harus dihapus/diperbarui manual saat pindah versi.

## Crash reporting — wiring Sentry (opsional)

Package ini menyediakan `CoreBank\Master\Support\CrashReporter\CrashReporterContract`
sebagai extension point, dengan `LogCrashReporter` (default binding, singleton) sebagai
implementasi aman: `report(\Throwable $e, array $context = [])` hanya menulis JSON
terstruktur (`exception`, `message`, `trace`, `context`) ke log channel `crash`.
`MasterServiceProvider` otomatis mengisi default config untuk channel `crash`
(`driver` single ke `storage/logs/crash.log`) kalau aplikasi host belum mendefinisikan
channel itu sendiri — channel host yang sudah ada tidak pernah ditimpa.

Ini **opsional**, bukan WAJIB seperti bagian di atas — tanpa langkah berikut,
`LogCrashReporter` tetap jalan dan menulis ke file log biasa.

Untuk menyambungkan channel `crash` ke instance Sentry self-hosted (atau tool
monitoring lain yang kompatibel dengan log channel Laravel):

1. Tambahkan `sentry/sentry-laravel` ke `composer.json` **aplikasi bank itu sendiri**
   (bukan `composer.json` package ini).
2. Set `driver` channel `crash` jadi `sentry` di `config/logging.php` milik aplikasi
   bank itu sendiri, mis.:

```php
'crash' => [
    'driver' => 'sentry',
    'level' => 'error',
],
```

Package ini **sengaja tidak menambahkan `sentry/sentry-laravel` sebagai dependency**
dan **tidak mengedit** `bootstrap/app.php`/`config/logging.php` milik aplikasi host —
keduanya tetap murni urusan konfigurasi bank itu sendiri, bukan kode package.

Yang package ini LAKUKAN secara otomatis: `MasterServiceProvider::boot()` mendaftarkan
`CrashReporterContract` lewat `reportable()` milik exception handler aplikasi host, jadi
setiap exception yang ter-report lewat alur normal Laravel (termasuk yang sudah lolos
filter `$dontReport`/`shouldReport()` bawaan aplikasi host) otomatis terkirim ke
`report()` — tidak perlu kode tambahan di modul mana pun untuk memicunya. Context yang
dikirim hanya metadata teknis (`bank_code`, `master_version`), tidak pernah data
bisnis/nasabah. Kegagalan `report()` (mis. channel `crash` tidak bisa ditulis) ditangkap
secara lokal dan tidak pernah membuat exception kedua yang tidak tertangani.

## Repo template bank & pipeline bump-bank-repos

Dua hal yang disebut di spec (`docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md`,
bagian "Build, Versioning & Distribusi Update" dan "Package Registry Privat & Template
CI/CD") tapi belum pernah diimplementasikan sampai sekarang:

1. **Template repo bank** — isinya host app Laravel tipis + `bank.config.php` +
   `overrides/` + `tests/Contract/` starter, dipakai sebagai GitHub template repository
   untuk `bank-<kode>` baru (dibuat dari luar sandbox pengembangan ini — lihat
   "Keterbatasan verifikasi" di bawah).
2. **`.github/workflows/bump-bank-repos.yml`** + `bin/bump-bank-repos.php` — begitu
   MASTER rilis versi baru, pipeline ini mengambil daftar bank berrepo dari Portal
   (`GET /api/internal/bank-repos`, lihat `portal-provisioning`'s `BankRepoListController`)
   lewat token bersama `BUMP_BOT_TOKEN`, lalu membuka PR "bump master to X.Y.Z" ke tiap
   repo bank yang versinya belum sama dengan rilis baru. Logic keputusan "bank mana yang
   perlu di-bump" ada di `BankRepoBumpPlanner` (`src/Support/`), diuji penuh lewat
   `tests/Support/BankRepoBumpPlannerTest.php`.

### Setup yang masih harus dilakukan manual

- `BUMP_BOT_GH_TOKEN` — personal access token berbutir halus (atau token GitHub App)
  dengan akses tulis ke **setiap** repo `bank-<kode>` yang akan menerima PR bump,
  disimpan sebagai repository secret di repo ini. Dipakai `bin/bump-bank-repos.php`
  untuk clone+push+`gh pr create` ke repo lain.
- `PORTAL_BASE_URL`/`BUMP_BOT_TOKEN` — sama seperti yang dipakai Portal sendiri (lihat
  `config('services.bump_bot.token')` di `portal-provisioning`), disimpan sebagai
  repository secret di repo ini juga.
- Template repo di atas harus benar-benar dibuat sebagai GitHub template repository
  dan path-nya diisi ke `GITHUB_TEMPLATE_REPO` (env Portal) sebelum
  `GitHubRepoStubService::createRepo()` bisa dipakai sungguhan.

### Keterbatasan verifikasi

Sandbox pengembangan yang menulis pipeline ini **hanya punya kredensial GitHub
berlingkup repo** (`portal-provisioning` dan repo ini) — tidak bisa membuat repo GitHub
baru atau mendapat akses tulis lintas-repo. Karena itu:

- Template repo dibangun dan diuji penuh (composer install nyata terhadap versi
  `core-bank/master` yang sungguhan, `vendor/bin/phpunit` hijau) di sandbox, tapi
  **belum pernah di-push** sebagai repo GitHub sungguhan atau ditandai sebagai template
  — itu langkah manual.
- `bin/bump-bank-repos.php`'s keputusan logic (`BankRepoBumpPlanner`) diuji penuh dan
  hijau. Bagian clone/push/`gh pr create`-nya **tidak pernah dijalankan sungguhan**
  (belum ada satu pun repo `bank-<kode>` sungguhan untuk ditarget, dan
  `BUMP_BOT_GH_TOKEN` belum ada) — baca kode di `bin/bump-bank-repos.php` sebelum
  mengandalkannya di produksi, dan uji dulu lewat `workflow_dispatch` dengan
  `dry_run: true` begitu repo bank pertama sudah ada.
