<?php

namespace CoreBank\Master\Tests;

use CoreBank\Master\Core\MasterServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    // Retrofit (Task 9): sebelum ini, database/migrations/ (Task 4, Task 9) tidak
    // pernah benar-benar dieksekusi oleh Testbench — hanya file di disk. RefreshDatabase
    // menjalankan migration yang terdaftar lewat loadMigrationsFrom() (MasterServiceProvider)
    // di setiap test, selain Schema inline di defineDatabaseMigrations() di bawah.
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [
            MasterServiceProvider::class,
            LivewireServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Retrofit (ditemukan di Task 4): Livewire menandatangani/mengenkripsi checksum
        // komponen di setiap request test (Livewire::test()), jadi butuh app key yang valid
        // walau package ini tidak pernah mengenkripsi apa pun secara langsung sendiri.
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    // Retrofit (Task 8): bank_config_path default untuk semua test — fixture ini
    // overridesPath()-nya menunjuk ke direktori yang sengaja dikosongkan dari file
    // override apa pun, supaya resolusi modul lewat Registry::resolve() di
    // ModuleTable (retrofit kritis Task 8) tetap jatuh ke Base murni di semua test
    // yang tidak secara eksplisit menguji override.
    protected function defineEnvironment($app): void
    {
        $app['config']->set('master.bank_config_path', __DIR__.'/Fixtures/bank.config.sample.php');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('mid')->unique();
            $table->string('name');
            $table->string('status')->default('active');
            $table->text('nik')->nullable();
            // Retrofit (tier Report & Summary, 2026-12-24): dua kolom tambahan
            // dipakai beberapa laporan transaksi lama (mis. LaporanInventoryReport,
            // LaporanPaymentReport) — cabang_id (penunjuk logis ke reff_cabang.id,
            // sengaja TANPA FK constraint karena reff_cabang baru didefinisikan
            // belakangan di file ini) dan nmid (National Merchant ID QRIS).
            // Nullable, aditif, tidak mengubah perilaku modul Merchant yang sudah ada.
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->string('nmid')->nullable();
            // Retrofit (grup transfer_transaction, 2026-12-24): kota_id dan
            // business_type_id dipakai beberapa laporan (SummaryPenjualanSummary,
            // LaporanFeebasedMdrReport dkk) -- nullable, aditif, FK logis ke
            // reff_kota.id / reff_business_type.id (tanpa constraint eksplisit,
            // sama seperti cabang_id, karena urutan definisi tabel di bawah).
            $table->unsignedBigInteger('kota_id')->nullable();
            $table->unsignedBigInteger('business_type_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Fixture untuk DeviceModule (modul bisnis kedua) — sama seperti merchants
        // di atas, devices/device_brands adalah tabel milik skema bank yang sudah
        // ADA, bukan dibuat dari nol oleh package ini (lihat Global Constraints di
        // plan 2026-12-24-master-second-business-module.md): hanya fixture test
        // di sini, tidak ada file migration produksi untuk kedua tabel ini.
        Schema::create('device_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('serial_number')->unique();
            $table->string('imei')->unique();
            $table->foreignId('device_brand_id')->nullable();
            $table->string('model')->nullable();
            $table->string('terminal_id')->nullable();
            $table->string('merchant_mid')->nullable();
            // Retrofit (tier Report & Summary, 2026-12-24): tid_qris dipakai
            // LaporanInventoryReport/SummaryLakupandaiSummary dari project lama
            // (device.tid_qris) — nullable, aditif.
            $table->string('tid_qris')->nullable();
            $table->timestamps();
        });

        // Fixture untuk RoleModule (modul bisnis keempat) — padanan bersih dari
        // groups_admin di project lama (id, description, is_active); sama seperti
        // device_brands di atas, tabel milik skema bank yang sudah ADA, bukan
        // dibuat dari nol oleh package ini.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Fixture untuk UserModule (modul bisnis kelima) — padanan bersih dari
        // users_admin di project lama. password disimpan sebagai hash (lihat
        // cast 'hashed' di model User), bukan plaintext.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->string('full_name');
            $table->foreignId('role_id')->nullable();
            $table->string('password');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        // Batch katalog Ref sederhana (BusinessType, FeeBased, Reward,
        // RewardTax, TransaksiParameter) — semua "nama + satu angka",
        // persis pola device_brands/roles di atas.
        Schema::create('reff_business_type', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('percentage', 5, 2);
            $table->timestamps();
        });

        Schema::create('reff_fee_based', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('percentage', 5, 2);
            $table->timestamps();
        });

        Schema::create('reff_reward_type', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('percentage', 5, 2);
            $table->timestamps();
        });

        Schema::create('reff_reward_tax', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('percentage', 5, 2);
            $table->timestamps();
        });

        Schema::create('reff_transaksi_parameter', function (Blueprint $table) {
            $table->id();
            $table->string('name_parameter')->unique();
            $table->decimal('fee_parameter', 12, 2);
            $table->timestamps();
        });

        // Batch B: katalog "nama/keterangan + is_active" sederhana, plus dua
        // tabel yang digabung dari pasangan Ref lama (ReasonMerchant
        // open/close; ReasonDevice difilter type='unlink').
        Schema::create('reff_toko_type', function (Blueprint $table) {
            $table->id();
            $table->string('keterangan')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_vehicle_type', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_waste_member_type', function (Blueprint $table) {
            $table->id();
            $table->string('keterangan')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_reason_merchant', function (Blueprint $table) {
            $table->id();
            $table->string('reason');
            $table->string('type'); // 'open' atau 'close'
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_reason_device', function (Blueprint $table) {
            $table->id();
            $table->string('reason');
            $table->string('type')->default('unlink');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Batch C: katalog standalone yang lebih kaya (bukan hanya
        // nama+satu kolom), tapi tetap tanpa FK ke modul lain.
        Schema::create('park_membership_period', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('period_count')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('merchant_category', function (Blueprint $table) {
            $table->id();
            $table->string('category_code')->unique();
            $table->string('category_nm');
            $table->decimal('category_mdr', 5, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product', function (Blueprint $table) {
            $table->id();
            $table->string('product_name')->unique();
            $table->decimal('product_nominal', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_instansi_receiver', function (Blueprint $table) {
            $table->id();
            $table->string('instansi_receiver_name')->unique();
            $table->string('account_receiver')->nullable();
            $table->string('account_no')->nullable();
            $table->timestamps();
        });

        Schema::create('reff_reason_billing', function (Blueprint $table) {
            $table->id();
            $table->string('reason_waiver')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Batch D: modul dengan FK — Kota harus dibuat lebih dulu karena
        // KodeCabang dan UptSamsat punya FK nullable ke sana, dan Pajak
        // punya FK wajib ke BusinessType (sudah ada dari Batch A).
        Schema::create('reff_kota', function (Blueprint $table) {
            $table->id();
            $table->string('name_kota')->unique();
            $table->string('kode_dati')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_cabang', function (Blueprint $table) {
            $table->id();
            $table->string('name_cabang');
            $table->string('kode_cabang')->unique();
            $table->foreignId('kota_id')->nullable()->constrained('reff_kota');
            $table->string('jenis_cabang');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_business_type_tax', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_type_id')->constrained('reff_business_type');
            $table->decimal('tax_prs100', 5, 2);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('reff_upt_samsat', function (Blueprint $table) {
            $table->id();
            $table->string('upt_samsat_name');
            $table->string('upt_code')->unique();
            $table->foreignId('kota_id')->nullable()->constrained('reff_kota');
            $table->string('payment_type')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Modul Config pertama (LimitLakupandaiModule) — padanan bersih dari
        // LimitLakupandaiConfig/reff_lakupandai_limit di project lama. Satu-
        // satunya dari 6 kelas "Config" lama yang murni CRUD sederhana tanpa
        // FK ke tabel ambigu atau koneksi DB lain.
        Schema::create('reff_lakupandai_limit', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_type')->unique();
            $table->decimal('min_amount', 15, 2);
            $table->decimal('max_amount', 15, 2);
            $table->decimal('multiple_of', 15, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // === Tier Report & Summary — fondasi bersama (2026-12-24) ===
        // Tabel-tabel lookup berikut dipakai lintas BANYAK laporan lama (bukan
        // cuma satu) — dibangun sekali di sini, dipakai berulang oleh modul
        // laporan baru. Lihat docs/superpowers/plans/2026-12-24-report-summary-foundation.md.

        // Padanan bersih dari product_group di project lama. Catatan historis
        // (lihat ProductModule): sempat dianggap "ambigu" karena dipakai dobel
        // oleh FeeBasedProductRef dan ReffSekolahRef — investigasi lanjutan
        // membuktikan ini SATU tabel katalog generik, dibedakan lewat kolom
        // `gr` (mis. 'sekolah', 'univ', dll), bukan dua skema yang bentrok.
        Schema::create('product_group', function (Blueprint $table) {
            $table->string('product_group_id')->primary();
            $table->string('product_group_name');
            $table->string('gr')->nullable();
            $table->decimal('fee', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Padanan dari reff_fee_based_product — baris per (product_group,
        // fee_based_id) dipakai FeeBasedProductRef untuk pivot nominal/persentase.
        Schema::create('reff_fee_based_product', function (Blueprint $table) {
            $table->id();
            $table->string('product_group_id');
            $table->unsignedInteger('fee_based_id');
            $table->boolean('is_percentage')->default(false);
            $table->decimal('value', 15, 2)->default(0);
            $table->timestamps();
        });

        // Katalog service/produk transaksi (service_id, service_group dipakai
        // untuk mengelompokkan jenis transaksi di LaporanRekapTrxReport dkk).
        Schema::create('service', function (Blueprint $table) {
            $table->string('service_id')->primary();
            $table->string('service_name')->nullable();
            $table->string('service_group')->nullable();
            $table->boolean('is_transactional')->default(true);
            $table->timestamps();
        });

        // Kamus kode response biller/switching — dipakai beberapa laporan
        // untuk menerjemahkan rc_biller/rc_sw jadi deskripsi (join saja,
        // belum ada laporan yang menyeleksi kolom deskripsinya).
        Schema::create('responsecode', function (Blueprint $table) {
            $table->id();
            $table->string('service_id')->nullable();
            // Retrofit (grup "event", 2026-12-24): diubah dari string ke
            // unsignedInteger -- belum dipakai modul manapun sebelumnya
            // (lihat TransferReportModule, yang sengaja tidak join ke tabel
            // ini), jadi aman diubah. LaporanStatusTrxReport memakai kolom
            // ini langsung sebagai id CursorPaginator (bukan ROW_NUMBER()
            // sintetis seperti modul agregat lain), karena nilainya memang
            // dimaksudkan sebagai identitas baris yang ditampilkan ke user
            // (kode respons), bukan sekadar nomor urut internal.
            $table->unsignedInteger('response_uid')->nullable();
            $table->string('lang')->default('in');
            $table->string('response_desc')->nullable();
            $table->timestamps();
        });

        // Kamus status transaksi (0=berhasil, dst — makna persis kode ada di
        // query masing-masing laporan, bukan di sini).
        Schema::create('reff_transaction_status', function (Blueprint $table) {
            $table->unsignedInteger('transaction_status_id')->primary();
            $table->string('transaction_status_desc');
            $table->timestamps();
        });

        // Key-value config generik (dipakai mis. untuk menyimpan id_brand_mobile,
        // bin_kredit_kkpd — nilai yang di project lama di-hardcode lewat query
        // ke config_map, bukan konstanta PHP).
        Schema::create('config_map', function (Blueprint $table) {
            $table->string('config_map_id')->primary();
            $table->string('config_map_val')->nullable();
            $table->timestamps();
        });

        // Padanan bersih dari `transaction` (ledger transaksi generik) di
        // project lama — dipakai LaporanTransactionReport, LaporanRekapTrxReport,
        // SummaryLakupandaiSummary. id auto-increment ditambahkan (tidak ada di
        // project lama) supaya CursorPaginator (yang mengurutkan berdasarkan
        // `id`) tetap bekerja; transaction_id tetap dipertahankan sebagai
        // business key terpisah, mengikuti pola merchants.mid.
        Schema::create('transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->dateTime('transaction_time');
            $table->string('user_uid')->nullable();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->string('service_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('fee', 15, 2)->default(0);
            // Retrofit (grup transfer_transaction, 2026-12-24): cardholder_name
            // dipakai LaporanSaleReport/LaporanSamsatV2Report lewat join ke
            // transaction.transaction_id (data pemegang kartu dari switching,
            // bukan dari transfer_transaction itu sendiri).
            $table->string('cardholder_name')->nullable();
            $table->timestamps();
        });

        // Tiga tabel transaksi biller yang di-UNION oleh LaporanPaymentReport
        // (payment_pln_transaction, tax_transaction, payment_univ_transaction)
        // — bentuknya identik di query lama, jadi fixture-nya pun identik di
        // sini. tax_transaction akan dapat kolom tambahan khusus SAMSAT nanti
        // saat grup Samsat dikerjakan (mengikuti riwayat ALTER TABLE yang sama
        // di project lama).
        foreach (['payment_pln_transaction', 'tax_transaction', 'payment_univ_transaction'] as $billerTable) {
            Schema::create($billerTable, function (Blueprint $table) {
                $table->id();
                $table->string('transaction_id')->unique();
                $table->unsignedBigInteger('device_id')->nullable();
                $table->dateTime('transaction_time');
                $table->string('user_uid')->nullable();
                $table->string('rc_biller')->nullable();
                $table->string('rc_sw')->nullable();
                $table->unsignedInteger('transaction_status_id')->default(0);
                $table->string('product_group_id')->nullable();
                $table->string('service_id')->nullable();
                $table->string('mid')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('fee', 15, 2)->default(0);
                $table->text('account_number')->nullable();
                $table->string('no_resi')->nullable();
                $table->string('tid')->nullable();
                $table->string('berita')->nullable();
                $table->string('card_no')->nullable();
                $table->timestamps();
            });
        }

        // Retrofit (grup "laporan_samsat"/tax_transaction, 2026-12-24): kolom
        // tambahan khusus SAMSAT di atas bentuk biller generik di atas --
        // mengikuti riwayat ALTER TABLE yang sudah diantisipasi di komentar
        // sebelumnya. Nullable/default 0, aditif, tidak mengubah payment_pln_
        // transaction/payment_univ_transaction atau modul lain yang sudah
        // memakai bentuk biller generik tax_transaction (PaymentReportModule).
        Schema::table('tax_transaction', function (Blueprint $table) {
            $table->string('bill_number')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->string('subdistrict_id')->nullable();
            $table->unsignedInteger('kalteng_sync_status')->default(0);
            $table->string('samsat_no_bpkb')->nullable();
            $table->string('samsat_nama_wp')->nullable();
            $table->string('samsat_milik_ke')->nullable();
            $table->decimal('samsat_pokok_pkb', 15, 2)->default(0);
            $table->decimal('samsat_denda_pkb', 15, 2)->default(0);
            $table->decimal('samsat_tunggakan_pkb', 15, 2)->default(0);
            $table->decimal('samsat_tunggakan_denda_pkb', 15, 2)->default(0);
            $table->decimal('samsat_pokok_swdkljj', 15, 2)->default(0);
            $table->decimal('samsat_denda_swdkljj', 15, 2)->default(0);
            $table->decimal('samsat_tunggakan_swdkljj', 15, 2)->default(0);
            $table->decimal('samsat_tunggakan_denda_swdkljj', 15, 2)->default(0);
            $table->decimal('samsat_opsen_pokok_pkb', 15, 2)->default(0);
            $table->decimal('samsat_denda_opsen_pkb', 15, 2)->default(0);
            $table->decimal('samsat_tunggakan_opsen_pkb', 15, 2)->default(0);
            $table->decimal('samsat_denda_tunggakan_opsen_pkb', 15, 2)->default(0);
            $table->decimal('samsat_bbpnkb', 15, 2)->default(0);
            $table->decimal('samsat_pokok_sp3', 15, 2)->default(0);
            $table->decimal('samsat_jml_denda', 15, 2)->default(0);
            $table->decimal('samsat_jml_bayar', 15, 2)->default(0);
        });

        // === Tier Report & Summary — grup "event" (2026-12-24) ===
        // Padanan dari event di project lama -- log kode respons switching
        // per transaksi (dipakai LaporanStatusTrxReport untuk rekap
        // frekuensi/persentase per kode respons). responsecode.response_desc
        // di atas dipakai sebagai padanan responsecode.msg di source lama
        // (nama kolom beda, makna sama -- sama seperti penyelarasan
        // billing_status_translate/billing_status_name di grup 9) alih-alih
        // menambah kolom duplikat.
        Schema::create('event', function (Blueprint $table) {
            $table->id();
            $table->string('response_uid')->nullable();
            $table->dateTime('crtdt')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "transfer_transaction" (2026-12-24) ===
        // Katalog bank tujuan transfer.
        Schema::create('reff_bank', function (Blueprint $table) {
            $table->string('bank_code')->primary();
            $table->string('bank_name');
            $table->timestamps();
        });

        // Padanan bersih dari transfer_transaction di project lama — dipakai
        // LaporanFeebasedMdrReport, LaporanSaleReport, LaporanSamsatV2Report,
        // LaporanTransferReport, SummaryFeeBasedMdrSummary, SummaryMerchantSummary,
        // SummaryPenjualanSummary. id auto-increment ditambahkan (sama seperti
        // `transaction`) supaya CursorPaginator tetap bekerja.
        Schema::create('transfer_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->dateTime('transaction_time');
            $table->string('user_uid')->nullable();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->string('service_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('fee', 15, 2)->default(0);
            $table->string('card_no')->nullable();
            // bit48 -- data mentah switching (dipakai hanya untuk cek pola
            // LIKE '%qris_ntt%' pada perhitungan fee QRIS), bukan nilai yang
            // pernah ditampilkan apa adanya.
            $table->string('bit48')->nullable();
            $table->string('bank_code')->nullable();
            $table->string('dest_acct_no')->nullable();
            $table->string('dest_name')->nullable();
            $table->text('account_number')->nullable();
            $table->string('rc_sw')->nullable();
            // payment_type_id -- dipakai SummaryPenjualanSummary untuk membedakan
            // tunai(1)/debit(2)/kredit(3)/qris(4); makna tiap kode persis seperti
            // di project lama, tidak ditebak ulang.
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "pin_transaction" (2026-12-24) ===
        // Padanan dari pin_transaction di project lama — dipakai LaporanPinpadReport
        // dan LaporanPinpadV2Report (dua laporan terdaftar terpisah di project lama
        // dengan query & kolom yang identik persis -- dikonfirmasi dengan membaca
        // kedua Base class dan kedua Source MASTER secara penuh -- dipertahankan
        // sebagai dua modul terpisah, bukan digabung, supaya varian per-tenant di
        // masa depan tetap bisa berbeda seperti project lama). id auto-increment
        // ditambahkan supaya CursorPaginator tetap bekerja.
        Schema::create('pin_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->dateTime('transaction_time');
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->string('card_type')->nullable();
            $table->string('card_no')->nullable();
            $table->string('rrn')->nullable();
            $table->string('trace_no')->nullable();
            $table->string('service_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "purchase_transaction" (2026-12-24) ===
        // Padanan dari purchase_transaction di project lama -- dipakai
        // LaporanFeebasedAgentReport dan LaporanPurchaseReport. Join ke
        // `users`/`responsecode` (deskripsi kode respons) dan `reff_brand` di
        // project lama murni presentasi/tidak pernah benar-benar dipakai di
        // kolom output (reff_brand di-join tapi kolomnya tidak pernah di-select;
        // nama brand dihitung dari device_brand_id vs config_map 'id_brand_mobile',
        // pola yang sama dengan modul lain) -- tidak dibawa ke sini.
        Schema::create('purchase_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->dateTime('transaction_time');
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->string('service_id')->nullable();
            // product_group_id -- dipakai LaporanFeebasedAgentReport untuk filter
            // whitelist produk fee-based (TSELPRE/DTSEL/XLPRE/PLNPRA, konstanta
            // bisnis dari project lama) dan LaporanPurchaseReport untuk nama grup
            // produk (join ke product_group).
            $table->string('product_group_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('fee', 15, 2)->default(0);
            // nett_mdr/fee_agent -- hasil bagi fee MDR antara bank (NTT) dan agen,
            // sudah dihitung & disimpan di level transaksi oleh project lama
            // (bukan dihitung ulang di laporan), dipertahankan apa adanya.
            $table->decimal('nett_mdr', 15, 2)->default(0);
            $table->decimal('fee_agent', 15, 2)->default(0);
            $table->string('card_no')->nullable();
            $table->text('account_number')->nullable();
            $table->string('phone_no')->nullable();
            $table->string('no_resi')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "pasar_transaction"/"pasar_billing" (2026-12-24) ===
        // Katalog tipe pembayaran pasar (dipakai juga oleh grup lain yang punya
        // payment_type_id numerik serupa) -- kode numerik (1=tunai, 2=debit,
        // 4=qris, 8=kredit) dipertahankan apa adanya dari project lama.
        Schema::create('reff_payment_type', function (Blueprint $table) {
            $table->unsignedInteger('payment_type_id')->primary();
            $table->string('payment_type_nm');
            $table->timestamps();
        });

        Schema::create('reff_billing_status', function (Blueprint $table) {
            $table->unsignedInteger('billing_status_id')->primary();
            $table->string('billing_status_translate');
            $table->timestamps();
        });

        // Toko (petak/kios) di dalam sebuah pasar -- satu merchant (mid) bisa
        // punya banyak toko. merchant_toko_type/reff_toko_type di project lama
        // di-join tapi tidak pernah benar-benar disurfacekan di kolom output
        // manapun (TODO stub di SummaryPasarSummary) -- tidak dibawa ke sini.
        Schema::create('toko', function (Blueprint $table) {
            $table->id();
            $table->string('toko_nm');
            $table->string('mid')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_detail', function (Blueprint $table) {
            $table->id();
            $table->string('self_assesment_notes')->nullable();
            $table->decimal('self_assesment_amount', 15, 2)->default(0);
            $table->decimal('self_assesment_cubic_size', 10, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('total_billing_penalty', 15, 2)->default(0);
            $table->string('reason_penalty')->nullable();
            $table->string('reason_penalty_and_billing')->nullable();
            $table->string('reason_fine_and_penalty')->nullable();
            $table->timestamps();
        });

        Schema::create('pasar_billing', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('billing_detail_id')->nullable();
            $table->unsignedBigInteger('toko_id')->nullable();
            $table->dateTime('create_billing_date');
            $table->unsignedInteger('billing_status_id')->nullable();
            // amount -- nominal tagihan pasar yang tercatat di level billing
            // untuk transaksi ini (dipakai LaporanMarketReport sebagai "amount"
            // utama, terpisah dari pasar_transaction.amount yang dipakai
            // SummaryPasarSummary untuk rekap jumlah/nominal per status).
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('pasar_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->dateTime('transaction_time');
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedBigInteger('toko_id')->nullable();
            // user_uid -- dipadankan ke users.username (bukan kolom user_uid
            // string terpisah seperti project lama) karena tabel users bersih
            // yang sudah ada memakai username sebagai identifier unik.
            $table->string('user_uid')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->string('card_no')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('no_resi')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "park_transaction" (2026-12-24) ===
        Schema::create('reff_park_type', function (Blueprint $table) {
            $table->unsignedInteger('park_type_id')->primary();
            $table->string('park_type_nm');
            $table->timestamps();
        });

        // Pelanggan berlangganan parkir (bulanan dkk) -- membership_period_id
        // mengacu ke park_membership_period yang sudah ada (id, period_count,
        // is_active). period_count dipakai modul untuk menyusun "period_desc"
        // tampilan (mis. "3 Bulan"), karena tabel yang sudah ada menyimpan
        // angka periode, bukan teks deskripsi siap pakai seperti project lama.
        Schema::create('park_membership', function (Blueprint $table) {
            $table->id();
            $table->string('member_name');
            $table->unsignedBigInteger('membership_period_id')->nullable();
            $table->timestamps();
        });

        // Padanan dari park_transaction di project lama -- dipakai
        // ParkirReportModule, ParkMembershipReportModule, ParkirSummaryModule.
        // member_id hanya dipakai transaksi langganan (ParkMembership);
        // nullable untuk transaksi parkir biasa.
        Schema::create('park_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->dateTime('transaction_time');
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedInteger('park_type')->nullable();
            $table->unsignedBigInteger('vehicle_type_id')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->dateTime('time_in')->nullable();
            $table->dateTime('time_out')->nullable();
            $table->decimal('penalty_amount', 15, 2)->default(0);
            $table->string('plat_no')->nullable();
            $table->string('card_no')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('no_resi')->nullable();
            $table->string('user_uid')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "epajak_transaction" (2026-12-24) ===
        // Padanan dari epajak_transaction di project lama -- transaksi e-pajak
        // daerah (SPTPD). kalteng_sync_status adalah flag sinkronisasi khusus
        // tenant KALTENG yang ternyata juga dipakai langsung di logic MASTER
        // (status "BERHASIL"/"TERTUNDA" dan filter SummaryEpajakSummary),
        // jadi kolomnya tetap dibawa di tabel generik ini.
        Schema::create('epajak_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->dateTime('transaction_time');
            $table->string('user_uid')->nullable();
            $table->string('resp_kode_pajak')->nullable();
            $table->string('tax_type_name')->nullable();
            $table->decimal('resp_pokok_pajak', 15, 2)->default(0);
            $table->decimal('resp_pokok_opsen', 15, 2)->default(0);
            $table->decimal('resp_jumlah_bayar', 15, 2)->default(0);
            $table->text('resp_inquiry_json')->nullable();
            $table->string('req_kode_daerah')->nullable();
            $table->string('req_kode_daerah_nm')->nullable();
            $table->string('bill_number')->nullable();
            $table->string('no_resi')->nullable();
            $table->unsignedInteger('kalteng_sync_status')->default(0);
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "general_retribusi_transaction"
        // (2026-12-24) ===
        // Katalog kategori/jenis retribusi. type_retribusi membedakan dua
        // kelompok laporan lama: 'common' (LaporanRetribusiCustomReport,
        // SummaryGeneralSummary) vs 'noncommon' (LaporanRetribusiHewanReport,
        // SummaryHewanSummary).
        Schema::create('reff_general', function (Blueprint $table) {
            $table->unsignedBigInteger('general_id')->primary();
            $table->string('keterangan');
            $table->string('type_retribusi');
            $table->timestamps();
        });

        Schema::create('reff_general_type', function (Blueprint $table) {
            $table->unsignedBigInteger('general_type_id')->primary();
            $table->string('keterangan');
            $table->timestamps();
        });

        // Dipakai khusus modul Summary (General/Hewan) dari project lama --
        // berbeda dari pola "name_brand via config_map id_brand_mobile" yang
        // dipakai modul lain di tier ini; di sini legacy source benar-benar
        // join ke reff_brand.name_brand secara langsung.
        Schema::create('reff_brand', function (Blueprint $table) {
            $table->unsignedBigInteger('id_brand')->primary();
            $table->string('name_brand');
            $table->timestamps();
        });

        Schema::create('merchant_general_retribusi_type', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('general_id')->nullable();
            $table->unsignedBigInteger('general_type_id')->nullable();
            $table->timestamps();
        });

        // Padanan dari general_retribusi_transaction di project lama --
        // transaksi retribusi umum (parkir pasar/kios, dsb -- 'common') dan
        // retribusi hewan/ternak ('noncommon'). nomor/nama dipakai khusus
        // laporan Hewan (nomor referensi ternak, nama juragan/pemilik).
        Schema::create('general_retribusi_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->dateTime('transaction_time');
            $table->string('user_uid')->nullable();
            $table->string('card_no')->nullable();
            $table->string('no_resi')->nullable();
            $table->string('nomor')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
        });

        Schema::create('general_retribusi_transaction_detail', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('merchant_general_retribusi_type_id')->nullable();
            $table->decimal('qty', 15, 2)->default(0);
            $table->decimal('harga', 15, 2)->default(0);
            $table->timestamps();
        });

        // Checkout tiket hewan (jumlah awal vs sisa belum terjual) -- hanya
        // dipakai laporan/summary Hewan.
        Schema::create('general_retribusi_transaction_checkout', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('merchant_general_retribusi_type_id')->nullable();
            $table->decimal('remaining_qty', 15, 2)->default(0);
            $table->decimal('original_qty', 15, 2)->default(0);
            $table->decimal('harga', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('general_retribusi_checkout_batch', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->string('no_resi_checkout')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "waste_transaction"/"waste_billing"
        // (2026-12-24) ===
        // billing_detail dan reff_billing_status dipakai ulang dari grup 5
        // (pasar_transaction/pasar_billing) -- skema sudah cocok, tidak
        // perlu kolom tambahan.
        Schema::create('waste_member', function (Blueprint $table) {
            $table->id();
            $table->string('member_nm');
            $table->string('member_kd')->nullable();
            $table->string('mid')->nullable();
            $table->timestamps();
        });

        // Padanan dari waste_transaction di project lama -- transaksi
        // pembayaran retribusi sampah.
        Schema::create('waste_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->dateTime('transaction_time');
            $table->string('user_uid')->nullable();
            $table->string('card_no')->nullable();
            $table->string('no_resi')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->unsignedBigInteger('waste_member_id')->nullable();
            $table->timestamps();
        });

        // Padanan dari waste_billing di project lama -- tagihan sampah
        // bulanan per anggota (waste_member), terpisah dari transaksi
        // pembayarannya sendiri (waste_transaction).
        Schema::create('waste_billing', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('billing_detail_id')->nullable();
            $table->unsignedBigInteger('waste_member_id')->nullable();
            $table->dateTime('create_billing_date');
            $table->unsignedInteger('billing_status_id')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "hunian_transaksi" (2026-12-24) ===
        // Padanan dari hunian_transaksi di project lama -- tabel laporan yang
        // sudah didenormalisasi sendiri (branch_code/rusun_name/petugas_name/
        // dst langsung tersimpan di baris transaksi, bukan lewat join ke
        // reff/merchant seperti grup lain di tier ini). status berupa string
        // ('SUCCESS'/'PENDING'/'FAILED'), bukan transaction_status_id integer.
        // Join ke merchant di project lama (BaseLaporanBillingHunianReport)
        // dikonfirmasi hanya dipakai untuk AdminScope (otorisasi baris, bukan
        // ditampilkan) -- tidak diporting, konsisten dengan prinsip
        // "drop presentation/access-control joins" di tier ini.
        Schema::create('hunian_transaksi', function (Blueprint $table) {
            $table->id();
            $table->dateTime('transaction_at');
            $table->string('branch_code')->nullable();
            $table->string('branch_name')->nullable();
            $table->string('merchant_id')->nullable();
            $table->string('kabupaten_code')->nullable();
            $table->string('rusun_name')->nullable();
            $table->string('tid')->nullable();
            $table->string('tid_qris')->nullable();
            $table->string('terminal_brand')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('transaction_category')->nullable();
            $table->decimal('amount_tagihan_baru', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->unsignedBigInteger('petugas_id')->nullable();
            $table->string('petugas_name')->nullable();
            $table->string('penghuni_name')->nullable();
            $table->string('unit_no')->nullable();
            $table->string('reference_no')->nullable();
            $table->string('catatan')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "ticket_transaction" (2026-12-24) ===
        // Padanan dari ticket_transaction/ticket_transaction_detail di project
        // lama -- laporan penjualan tiket (wisata/parkir dsb), dengan kategori
        // (reff_ticket) dan tipe tiket (reff_ticket_type) lewat tabel pivot
        // merchant_ticket_type. Legacy BaseLaporanTiketReport mengalias
        // rt.keterangan dan rtt.keterangan sama-sama sebagai "keterangan" (bug
        // duplikat kolom PHP yang sama seperti LaporanRetribusiHewanReport di
        // grup 8), tapi subclass MASTER (LaporanTiketReport::query())
        // menimpanya lewat addSelect() dengan dua key berbeda (ticket_cat,
        // ticket_type) -- jadi diporting langsung sebagai dua key terpisah
        // tanpa perlu reproduksi bug tersebut.
        Schema::create('reff_ticket', function (Blueprint $table) {
            $table->unsignedBigInteger('ticket_id')->primary();
            $table->string('keterangan');
            $table->timestamps();
        });
        Schema::create('reff_ticket_type', function (Blueprint $table) {
            $table->unsignedBigInteger('ticket_type_id')->primary();
            $table->string('keterangan');
            $table->timestamps();
        });
        Schema::create('merchant_ticket_type', function (Blueprint $table) {
            $table->id('mttid');
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->unsignedBigInteger('ticket_type_id')->nullable();
            $table->timestamps();
        });
        Schema::create('ticket_transaction', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('mid')->nullable();
            $table->string('tid')->nullable();
            $table->string('card_no')->nullable();
            $table->string('user_uid')->nullable();
            $table->string('no_resi')->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedInteger('payment_type_id')->nullable();
            $table->unsignedInteger('transaction_status_id')->default(0);
            $table->dateTime('transaction_time');
            $table->timestamps();
        });
        Schema::create('ticket_transaction_detail', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('mttid')->nullable();
            $table->decimal('qty', 10, 2)->default(0);
            $table->decimal('harga', 15, 2)->default(0);
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "pos_reward" (2026-12-24) ===
        // Padanan dari pos_reward (header per-bulan per-merchant) dan
        // pos_reward_detail (baris reward per kasir/parent) di project lama --
        // dipakai bersama oleh LaporanPumReport (reward_type_id=1, "PUM" level
        // merchant) dan LaporanPumPosCaReport (reward_type_id=2, "PUM POSCa"
        // level kasir). reward_percentage disimpan sebagai pecahan (0.0125 =
        // 1.25%), dikonversi ke persen (*100) saat query, mengikuti legacy.
        Schema::create('pos_reward', function (Blueprint $table) {
            $table->id();
            $table->string('mid')->nullable();
            $table->date('date')->nullable();
            $table->string('note')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->boolean('is_paid')->default(false);
            $table->unsignedInteger('reward_type_id')->nullable();
            $table->timestamps();
        });
        Schema::create('pos_reward_detail', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pos_reward_id')->nullable();
            $table->unsignedBigInteger('cashier_id')->nullable();
            $table->string('name')->nullable();
            $table->text('account_number')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('amount_accumulation', 15, 2)->default(0);
            $table->decimal('reward_percentage', 8, 4)->default(0);
            $table->decimal('reward_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('nett_reward', 15, 2)->default(0);
            $table->boolean('is_parent')->default(false);
            $table->timestamps();
        });

        // === Tier Report & Summary — grup "Monitoring" (2026-12-24) ===
        // Retrofit: close_at dipakai LaporanStatusMerchantMonitoring (tanggal
        // merchant ditutup) -- nullable, aditif.
        Schema::table('merchants', function (Blueprint $table) {
            $table->dateTime('close_at')->nullable();
        });
        // Retrofit: reason dipakai MonitoringEdcMonitoring (alasan unlink
        // device). Source lama punya App\Support\DeviceUnlinkReason, sebuah
        // shim introspeksi schema runtime untuk mendukung tenant lama yang
        // belum punya kolom ini -- di sini dipilih langsung satu schema
        // kanonik (kolom ada), konsisten dengan keputusan yang sama untuk
        // SamsatPaymentType::resolve() di grup 13 (tidak mem-port deteksi
        // schema lintas-tenant, cukup satu bentuk kanonik yang konsisten
        // dengan modul lain di tier ini).
        Schema::table('devices', function (Blueprint $table) {
            $table->string('reason')->nullable();
        });
        // Padanan dari device_ping di project lama -- log ping EDC/device,
        // dipakai MonitoringEdcMonitoring. Catatan: TIDAK dideduplikasi ke
        // "ping terakhir per device" -- source lama menampilkan setiap baris
        // ping apa adanya (log historis), diurutkan per cabang lalu per
        // waktu ping terbaru.
        Schema::create('device_ping', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->dateTime('last_ping')->nullable();
            $table->decimal('lat', 10, 6)->nullable();
            $table->decimal('lon', 10, 6)->nullable();
            $table->timestamps();
        });

        // === Subsistem rekonsiliasi dana Samsat (2026-12-25) ===
        // Padanan dari SamsatFundRemittanceService/SamsatSlipDepositService
        // di project lama -- dashboard distribusi dana pajak kendaraan (PKB,
        // BBNKB, SWDKLLJ, Opsen, Admin STNK/TNKB) ke instansi penerima
        // (Bapenda Provinsi, Bapenda per Kab/Kota, Jasa Raharja, Polda).
        //
        // devices.upt_samsat_id -- padanan device.upt_samsat_id, dipakai
        // getDistribusiProvinsiData() untuk mengelompokkan omzet per UPT
        // Samsat/kab-kota tempat transaksi dilakukan ("asal").
        Schema::table('devices', function (Blueprint $table) {
            $table->foreignId('upt_samsat_id')->nullable()->constrained('reff_upt_samsat');
        });

        // reff_instansi_receiver sudah ada (InstansiReceiverModule, tier Ref)
        // -- retrofit kolom tambahan khusus subsistem Samsat: `group`
        // mengklasifikasikan baris sebagai provinsi/jasaraharja/polda/kabkota,
        // `kota_id` cuma relevan untuk grup kabkota (satu Bapenda per
        // kab/kota). Source lama TIDAK punya kolom ini -- group disimpulkan
        // dari instansi_receiver_id yang di-hardcode (15/16/17) dan kabkota
        // dicocokkan lewat NORMALISASI NAMA ke reff_kota (lihat
        // normalizeKotaName() di source lama, yang komentarnya sendiri
        // mengakui ini "an id convention, not a constraint" dan rawan putus
        // kalau baris di-rename/renumber). Di sini kerapuhan itu diperbaiki
        // dengan kolom eksplisit -- bukan tebakan bisnis baru, melainkan
        // perbaikan atas desain yang source lama sendiri tandai salah.
        Schema::table('reff_instansi_receiver', function (Blueprint $table) {
            $table->string('group')->nullable();
            $table->foreignId('kota_id')->nullable()->constrained('reff_kota');
        });

        // users.instance_receiver_id -- mengunci sebuah akun ke SATU instansi
        // penerima (dan karenanya SATU kab/kota untuk grup kabkota). Padanan
        // users.instance_receiver_id di source lama. Berbeda dengan source
        // lama (yang pakai role===1 vs role===100 sebagai kode angka untuk
        // membedakan admin penuh vs akun ter-scope), proyek ini TIDAK punya
        // kode role numerik semacam itu (roles di sini cuma label/deskripsi,
        // mesin permission sesungguhnya tetap menu_permissions/role
        // middleware yang sudah ada) -- jadi scoping di sini murni dari ADA
        // TIDAKNYA instance_receiver_id: akun dengan kolom ini TERISI selalu
        // ter-scope ke instansi itu (apa pun role-nya), akun dengan kolom ini
        // KOSONG melihat semua instansi (asalkan menu_permissions mengizinkan
        // akses modulnya) -- pemetaan yang lebih sederhana dari aturan bisnis
        // yang sama, tanpa kode angka ajaib.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('instance_receiver_id')->nullable()->constrained('reff_instansi_receiver');
        });

        // samsat_tax_transaction_detail (sttd) -- padanan 1:1 dari tabel sama
        // di source lama: rincian komponen pajak kendaraan per transaksi yang
        // TIDAK muat di tax_transaction (kolom samsat_* generik yang sudah
        // ada dari grup laporan_samsat, grup 13). loket_kabupaten/opsen_kode
        // (kode BPS mentah di source lama, dicocokkan manual lewat
        // getKotaAxis()/getUptKotaAxis() yang berjalan di DUA ruang id
        // paralel -- city_code vs city_id) di sini disatukan jadi
        // loket_kota_id/opsen_kota_id, FK langsung ke reff_kota.id -- satu
        // ruang id kanonik, konsisten dengan reff_upt_samsat.kota_id yang
        // sudah ada. Setiap kolom moneter diporting apa adanya (nama & makna
        // sudah jelas dari formula pajak, bukan hal yang aman ditebak/
        // disederhanakan).
        Schema::create('samsat_tax_transaction_detail', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->nullable()->index();
            $table->string('jenis_kendaraan_alias')->nullable();
            $table->foreignId('loket_kota_id')->nullable()->constrained('reff_kota');
            $table->foreignId('opsen_kota_id')->nullable()->constrained('reff_kota');
            $table->decimal('pokok_bbnkb', 15, 2)->nullable();
            $table->decimal('denda_bbnkb', 15, 2)->nullable();
            $table->decimal('tunggakan_pokok_pkb', 15, 2)->nullable();
            $table->decimal('tunggakan_pokok_bbnkb', 15, 2)->nullable();
            $table->decimal('tunggakan_denda_bbnkb', 15, 2)->nullable();
            $table->decimal('denda_sp3', 15, 2)->nullable();
            $table->decimal('pokok_nilai_sp3', 15, 2)->nullable();
            $table->decimal('tunggakan_pokok_sp3', 15, 2)->nullable();
            $table->decimal('tunggakan_denda_sp3', 15, 2)->nullable();
            $table->decimal('prorata', 15, 2)->nullable();
            $table->decimal('discount_pokok_pkb', 15, 2)->nullable();
            $table->decimal('discount_denda_pkb', 15, 2)->nullable();
            $table->decimal('discount_tunggakan_pokok_pkb', 15, 2)->nullable();
            $table->decimal('discount_tunggakan_denda_pkb', 15, 2)->nullable();
            $table->decimal('discount_pokok_bbnkb', 15, 2)->nullable();
            $table->decimal('discount_denda_bbnkb', 15, 2)->nullable();
            $table->decimal('opsen_pokok_bbnkb', 15, 2)->nullable();
            $table->decimal('opsen_denda_bbnkb', 15, 2)->nullable();
            $table->decimal('opsen_tunggakan_pokok_bbnkb', 15, 2)->nullable();
            $table->decimal('opsen_tunggakan_denda_bbnkb', 15, 2)->nullable();
            $table->decimal('discount_pokok_swdkllj', 15, 2)->nullable();
            $table->decimal('discount_denda_swdkllj', 15, 2)->nullable();
            $table->decimal('discount_tunggakan_pokok_swdkllj', 15, 2)->nullable();
            $table->decimal('discount_tunggakan_denda_swdkllj', 15, 2)->nullable();
            $table->decimal('pokok_admstnk', 15, 2)->nullable();
            $table->decimal('denda_admstnk', 15, 2)->nullable();
            $table->decimal('pokok_admtnk', 15, 2)->nullable();
            $table->decimal('denda_admtnk', 15, 2)->nullable();
            $table->decimal('tunggakan_pokok_admstnk', 15, 2)->nullable();
            $table->decimal('tunggakan_denda_admstnk', 15, 2)->nullable();
            $table->decimal('tunggakan_pokok_admtnk', 15, 2)->nullable();
            $table->decimal('tunggakan_denda_admtnk', 15, 2)->nullable();
            $table->timestamps();
        });

        // Retrofit (Bank NTT, 2026-12-30): tiga tabel baru untuk batch Tier-C
        // (reff_retribution, reff_penalty, reff_self_assessment_whitelist) --
        // lihat PenaltyModule/PenaltyParkModule/SelfAssessmentModule. Nama
        // reff_retribution SENGAJA BERBEDA dari reff_general/ReffGeneral yang
        // sudah ada (RetribusiGeneralModule) -- skema on-prem asli memakai
        // reff_retribution khusus untuk join label kategori di reff_penalty
        // (retribution_id 1=parkir, 2/3=umum/hewan), terpisah dari katalog
        // reff_general yang sudah dibangun lebih dulu. Lihat catatan di
        // PenaltyModule untuk detail ketidaksesuaian nama ini.
        Schema::create('reff_retribution', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('reff_penalty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('retribution_id')->constrained('reff_retribution');
            $table->foreignId('cabang_id')->nullable()->constrained('reff_cabang');
            $table->boolean('is_percentage')->default(false);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('percentage', 8, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Typo "assesment" di project lama (reff_self_assesment_whitelist)
        // sengaja DIPERBAIKI di sini -- tabel baru milik package ini, bukan
        // tabel fisik lama yang harus disalin apa adanya (lihat konvensi
        // "padanan bersih" modul Ref lain).
        Schema::create('reff_self_assessment_whitelist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kota_id')->nullable()->constrained('reff_kota');
            $table->string('mid')->nullable();
            $table->boolean('is_market_active')->default(false);
            $table->boolean('is_waste_active')->default(false);
            $table->timestamps();
        });

        // Retrofit (Bank NTT, 2026-12-30): empat kolom tambahan dipakai
        // MerchantCloseModule/MerchantPassiveModule -- padanan dari
        // close_reason/reopen_at/reopen_by/reopen_reason di MerchantCloseHandler
        // project lama (lihat open_merchant case). Nullable, aditif, tidak
        // mengubah perilaku modul Merchant yang sudah ada -- pola sama persis
        // seperti retrofit cabang_id/nmid/kota_id/business_type_id/close_at
        // di atas. reopen_by disengaja string (bukan FK ke users) karena
        // skema lama menyimpan admin id mentah tanpa constraint.
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('close_reason')->nullable();
            $table->dateTime('reopen_at')->nullable();
            $table->string('reopen_by')->nullable();
            $table->string('reopen_reason')->nullable();
        });
    }

    // Retrofit (Task 8, plan 2026-12-24): defineRoutes() test-only DIHAPUS —
    // MasterServiceProvider::boot() sekarang mendaftarkan route produksi nyata
    // untuk /modules/merchant (dan setiap key lain terdaftar di Registry) dengan
    // middleware yang sama persis (web, module.feature:merchant, module.permission:merchant).
    // Mendaftarkan keduanya akan menduplikasi URI yang sama. Lihat ledger ruling:
    // semua test yang memukul /modules/merchant (CheckModuleFeatureGateTest,
    // CheckModulePermissionTest, EnforceSingleSessionTest, MerchantModuleContractTest)
    // hanya memeriksa status response (assertOk()/assertForbidden()/assertStatus()),
    // tidak pernah body-nya — jadi body yang sekarang berupa module-page.blade.php
    // sungguhan (bukan lagi string literal "OK") tidak mematahkan satupun assertion
    // yang sudah ada.
}
