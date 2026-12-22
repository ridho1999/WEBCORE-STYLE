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

Package ini **sengaja tidak melakukan wiring ini sendiri** — package tidak bisa (dan
tidak seharusnya) mengedit `bootstrap/app.php`/`config/logging.php` milik aplikasi
host. Kode lain di MASTER yang ingin melaporkan crash cukup resolve
`CrashReporterContract` dari container dan panggil `report()`-nya; task ini sendiri
tidak memanggilnya dari task lain di plan ini — murni extension point untuk dipakai
kode berikutnya.
