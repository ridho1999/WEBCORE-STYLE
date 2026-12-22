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
