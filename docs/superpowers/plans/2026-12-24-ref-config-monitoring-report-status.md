# Status & Rencana Implementasi: Modul Ref, Config, Monitoring, Report/Summary

> Dokumen status/keputusan, bukan plan eksekusi task-by-task — ditulis sebagai
> kelanjutan langsung dari kesimpulan di Claude Doc "Rancangan Core Bank
> MASTER - Arsitektur Multi-Repo" (rev 60), yang menyatakan tahap berikutnya
> adalah menulis rencana implementasi berdasarkan kesimpulan yang sudah
> disepakati. Tidak ada task baru untuk dieksekusi lewat
> superpowers:executing-plans di bagian Monitoring/Report — bagian itu sengaja
> berhenti di keputusan "tunda", bukan di langkah kerja berikutnya.

**Spec:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md`
(snapshot 2026-12-09; Claude Doc aslinya sudah di rev 60 dan lebih lengkap —
lihat bagian "Urutan Modul yang Dibangun Lebih Dulu" di sana untuk urutan
Ref → Config → Monitoring → Report & Summary yang jadi acuan status ini).

## Ringkasan Keputusan

| Tier | Status | Catatan |
|---|---|---|
| Ref (~44 kelas) | **Selesai** | 4 batch (A-D), semua di-merge `--no-ff` ke `main` dan di-push |
| Config (6 kelas) | **Selesai sebagian, sisanya sengaja diskip** | 2 dibangun (`limit_lakupandai`, `audit_trail`); 4 diskip (lihat di bawah) |
| Monitoring (2 kelas) | **Ditunda** | Keduanya butuh data transaksional/telemetri yang belum ada |
| Report & Summary (44 kelas, bukan ~38 seperti perkiraan dokumen) | **Ditunda** | 41 butuh tabel transaksi per-domain, 2 delegasi ke subsistem lain, 1 nyaris buildable tapi butuh kolom skema tambahan |

## Tier Ref — Selesai

Dibangun dalam 4 batch mengikuti dependensi data (modul yang dibaca modul lain
dibangun lebih dulu). Semua lulus test (unit + kontrak), lint `php8.3 -l`,
masing-masing branch sendiri, `merge --no-ff` ke `main`, push ke GitHub.
Detail per-batch (kelas mana, kenapa, apa yang dikonsolidasi/diskip) ada di
laporan akhir segmen sebelumnya di riwayat chat — tidak diulang di sini
supaya dokumen ini tetap fokus ke tier yang statusnya berubah hari ini.

## Tier Config — 2 dibangun, 4 diskip (keputusan user)

**Dibangun:**

- `limit_lakupandai` (`LimitLakupandaiModule`, tabel `reff_lakupandai_limit`) —
  satu-satunya dari 6 kelas Config lama yang murni CRUD sederhana tanpa FK ke
  tabel ambigu atau koneksi DB kedua.
- `audit_trail` (`AuditTrailModule`, model `AuditLog` atas tabel `audit_logs`
  milik sistem baru sendiri) — read-only murni (`actions()` semua `false`,
  `formFields()` kosong), membaca log yang sudah otomatis terisi oleh
  `AuditService`/trait `Auditable` di setiap modul bisnis, bukan
  merekonstruksi join ke `audits`/`users_admin`/`groups_admin` lama yang
  tabel-tabelnya sudah tidak ada di skema baru.

**Diskip (dikonfirmasi user, bukan tebakan sepihak):**

- `audit_trail_edc` — laporan transaksi EDC; tabel `event`/`responsecode`/
  `service` belum ada infrastrukturnya sama sekali di skema baru.
- `biller_form_field` & `biller_form_schema` — keduanya bergantung pada
  tabel `product_group` yang bentuknya belum diputuskan (ambigu sejak tier
  Ref, dipakai 2 modul lama yang berbeda); `biller_form_schema` di project
  lama bahkan membaca dari koneksi database terpisah (`middleware_db`) yang
  tidak ada di package ini.
- `menu_management` — model permission lama berupa pohon menu (parent-child)
  dengan 6 flag per menu per role (create/read/update/delete/import/export);
  sistem baru kita cuma punya 1 flag `allowed` per (bank, role, module) di
  `menu_permissions` — redesign model permission, bukan port mekanis.

## Tier Monitoring — ditunda sepenuhnya

| Kelas lama | Blocker |
|---|---|
| `MonitoringEdcMonitoring` | Butuh tabel `device_ping` (heartbeat EDC real-time) + helper `App\Support\DeviceUnlinkReason` yang isinya belum pernah dibaca |
| `LaporanStatusMerchantMonitoring` | Butuh tabel `transaction` sungguhan (agregasi harian/bulanan/tahunan per merchant) |

Tidak satu pun dari dua kelas ini bisa dibangun tanpa infrastruktur
transaksional/telemetri yang sama sekali belum ada di webcore-style.

## Tier Report & Summary — ditunda sepenuhnya

Klasifikasi lengkap 44 kelas (bukan ~38 seperti perkiraan di dokumen
arsitektur), berdasarkan `protected string $table` di Base class masing-masing:

**41 kelas — butuh salah satu dari ~15 tabel transaksi per-domain yang tidak
ada di mana pun di webcore-style:**

| Tabel transaksi (lama) | Kelas yang memakainya |
|---|---|
| `transaction` | LaporanPaymentReport, LaporanRekapTrxReport, LaporanTransactionReport, SummaryLakupandaiSummary |
| `transfer_transaction` | LaporanFeebasedMdrReport, LaporanSaleReport, LaporanSamsatV2Report, LaporanTransferReport, SummaryFeeBasedMdrSummary, SummaryMerchantSummary, SummaryPenjualanSummary |
| `pin_transaction` | LaporanPinpadReport, LaporanPinpadV2Report |
| `purchase_transaction` | LaporanFeebasedAgentReport, LaporanPurchaseReport |
| `pasar_transaction` / `pasar_billing` | LaporanMarketReport, LaporanBillingMarketReport, SummaryPasarSummary |
| `park_transaction` | LaporanParkirReport, LaporanParkMembershipReport, SummaryParkirSummary |
| `epajak_transaction` | LaporanEpajakReport, SummaryEpajakSummary |
| `general_retribusi_transaction` | LaporanRetribusiCustomReport, LaporanRetribusiHewanReport, SummaryGeneralSummary, SummaryHewanSummary |
| `waste_transaction` / `waste_billing` | LaporanSampahReport, LaporanBillingSampahReport, SummarySampahSummary |
| `hunian_transaksi` | LaporanBillingHunianReport, SummaryBillingHunianSummary |
| `ticket_transaction` | LaporanTiketReport, SummaryTiketSummary |
| `pos_reward` | LaporanPumReport, LaporanPumPosCaReport, SummaryPumPoscaSummary |
| `laporan_samsat` / `tax_transaction` | LaporanSamsatReport, SummarySamsatSummary |
| `event` | LaporanStatusTrxReport |
| `tblCabangRanking` | SummaryRekapSummary |

**2 kelas — delegasi ke subsistem controller/service lama yang belum pernah
dibaca isinya, terlepas dari soal tabel transaksi:**

- `SamsatFundRemittanceSummary` → `SamsatFundRemittanceController`,
  `SamsatFundRemittanceService`
- `SamsatSlipDepositSummary` → `SamsatSlipDepositController`,
  `SamsatFundRemittanceService`

**1 kelas — paling dekat buildable, tapi tetap butuh tambahan skema:**

- `LaporanInventoryReport` — join `device` + `merchant` + `reff_cabang` +
  `reff_brand`, TANPA tabel transaksi apa pun. Tapi skema baru kita belum
  punya: relasi cabang di `Merchant` (tabel `merchants` tidak punya kolom
  cabang sama sekali), kolom `nmid` (Merchant ID QRIS) di `Merchant`, dan
  kolom `tid_qris` di `Device`.

## Kenapa ditunda, bukan ditebak

Dokumen arsitektur ("Rancangan Core Bank MASTER - Arsitektur Multi-Repo")
sama sekali tidak menyebut kata "transaksi" atau ledger pembayaran di bagian
mana pun — seluruh cakupannya adalah modul referensi/konfigurasi/master data.
Membangun 41+ kelas ini berarti merancang dari nol sebuah subsistem
transaction-processing lengkap: skema tabel per vertikal bisnis (parkir,
sampah, pasar, hunian, pajak/samsat, tiket, pompa/PUM, dll.), bukan sekadar
menambah satu-dua modul katalog seperti tier Ref/Config. Ini keputusan
arsitektur besar (termasuk kemungkinan: subsistem ini memang milik repo lain
— Bank-`<kode>` atau Banks-Internal — bukan MASTER, sesuai pembagian repo di
dokumen) yang sengaja tidak diputuskan sepihak di tengah sesi ini.

## Langkah berikutnya (belum dieksekusi)

1. Sesi perencanaan terpisah untuk subsistem transaksi: skema per vertikal,
   repo yang memilikinya, cara terhubung ke modul Ref/Config yang sudah ada
   (mis. `transfer_transaction.mid` → `merchants.mid`).
2. Begitu keputusan di atas ada, Monitoring (2 kelas) dan Report & Summary
   (44 kelas, dikurangi yang memang di luar scope seperti dua kelas Samsat)
   baru bisa dibangun lewat alur TDD/lint/branch/merge/push yang sama seperti
   tier Ref/Config.
3. `LaporanInventoryReport` bisa dibangun lebih awal dari yang lain kalau
   user memutuskan menambah 3 kolom skema (`merchants.id_cabang` atau
   setara, `merchants.nmid`, `devices.tid_qris`) — ini keputusan terpisah,
   kecil, yang tidak butuh subsistem transaksi.
