<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widens `nik`/`account_number` columns ahead of the 2026-12-25 security
 * review: Merchant::nik and TransferTransaction/PurchaseTransaction/
 * PosRewardDetail/TaxTransaction/PaymentPlnTransaction/PaymentUnivTransaction
 * ::account_number moved from masking-only (plaintext in the database,
 * scrubbed only for log/export display) to real encryption at rest via
 * SensitiveCast. Laravel's encrypt() output for a short value (a 16-digit
 * NIK or account number) runs ~230 characters -- comfortably inside the
 * TEXT this migration sets, but likely too long for whatever narrower
 * VARCHAR these legacy columns were originally given (sized for a raw
 * NIK/account number, not ciphertext).
 *
 * These tables are NOT created by this package (see the design doc's
 * "Batasan": the tenant database keeps its old schema; MASTER does not
 * redesign it) -- they're assumed to already exist, in whatever exact
 * shape, on each bank's real tenant database. Every change here is
 * additive and guarded (hasTable/hasColumn, matching
 * 2026_01_01_000003_add_deleted_at_to_merchants_table's own precedent):
 * a bank missing one of these tables (e.g. one that was never given the
 * Samsat-related tax_transaction usage) is left alone rather than failing
 * the whole migration.
 *
 * SQLite (this package's own Testbench-based test suite) has no enforced
 * column length -- a VARCHAR here already accepts a 230+ character string
 * without any ALTER, and SQLite's ALTER TABLE cannot change a column's
 * declared type in place regardless -- so this migration is a deliberate
 * no-op there; real-driver verification is this migration's own job when
 * it actually runs against a bank's MySQL/MariaDB tenant database.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const COLUMNS = [
        'merchants' => 'nik',
        'pos_reward_detail' => 'account_number',
        'transfer_transaction' => 'account_number',
        'payment_pln_transaction' => 'account_number',
        'payment_univ_transaction' => 'account_number',
        'purchase_transaction' => 'account_number',
        'tax_transaction' => 'account_number',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TEXT NULL");
            }
        }
    }

    /**
     * Deliberately not reversed to the original VARCHAR: by the time this
     * would run, the column may already hold ciphertext far longer than
     * any sane VARCHAR, and re-narrowing it would silently truncate real
     * data. Rolling back SensitiveCast itself (casts() in the model) is
     * the safe order of operations; the column staying TEXT afterwards is
     * harmless.
     */
    public function down(): void {}
};
