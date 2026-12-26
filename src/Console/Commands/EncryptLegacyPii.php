<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Services\SensitiveDataService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time backfill for the 2026-12-25 security review's SensitiveCast
 * rollout: the cast only encrypts data written *after* it was added to the
 * model, so a bank already live with these tables has existing plaintext
 * nik/account_number rows that nothing touches until they're next saved.
 * This reads each affected column's raw value directly (DB::table, not the
 * Eloquent model — decrypting a legacy plaintext value through the cast
 * would throw DecryptException before this command even got a chance to
 * fix it) and either leaves an already-encrypted value alone or encrypts a
 * plaintext one, in place.
 *
 * Safe to run more than once (a value that already decrypts is left as-is,
 * so re-running changes nothing) and safe to run before or after
 * 2026_12_25_000003_widen_sensitive_pii_columns_to_text (if the real column
 * is still too narrow for ciphertext, the per-row update below fails loudly
 * on that row rather than silently truncating, since MySQL raises a data
 * truncation error for a value longer than the column allows).
 */
class EncryptLegacyPii extends Command
{
    protected $signature = 'master:encrypt-legacy-pii {--chunk=500} {--dry-run}';

    protected $description = 'Backfill: encrypt at rest any legacy plaintext nik/account_number rows left over from before SensitiveCast was added';

    /**
     * @var array<int, array{table: string, column: string}>
     */
    private const COLUMNS = [
        ['table' => 'merchants', 'column' => 'nik'],
        ['table' => 'pos_reward_detail', 'column' => 'account_number'],
        ['table' => 'transfer_transaction', 'column' => 'account_number'],
        ['table' => 'payment_pln_transaction', 'column' => 'account_number'],
        ['table' => 'tax_transaction', 'column' => 'account_number'],
        ['table' => 'payment_univ_transaction', 'column' => 'account_number'],
        ['table' => 'purchase_transaction', 'column' => 'account_number'],
    ];

    public function handle(SensitiveDataService $sensitiveData): int
    {
        $chunk = (int) $this->option('chunk');
        $dryRun = (bool) $this->option('dry-run');

        if ($chunk < 1) {
            $this->error('--chunk must be a positive integer.');

            return self::FAILURE;
        }

        foreach (self::COLUMNS as ['table' => $table, 'column' => $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                $this->line("[{$table}.{$column}] table/column not present here, skipping.");

                continue;
            }

            $encrypted = 0;
            $alreadyEncrypted = 0;
            $blank = 0;

            DB::table($table)->orderBy('id')->chunkById($chunk, function ($rows) use (
                $table, $column, $sensitiveData, $dryRun, &$encrypted, &$alreadyEncrypted, &$blank
            ) {
                foreach ($rows as $row) {
                    $raw = $row->{$column};

                    if ($raw === null) {
                        $blank++;

                        continue;
                    }

                    try {
                        // Already valid ciphertext -- written through the model
                        // since SensitiveCast was added, or by an earlier run of
                        // this same command. Leave it exactly as it is.
                        $sensitiveData->decrypt($raw);
                        $alreadyEncrypted++;

                        continue;
                    } catch (DecryptException) {
                        // Not valid ciphertext -- a legacy plaintext value.
                    }

                    $encrypted++;

                    if (! $dryRun) {
                        DB::table($table)->where('id', $row->id)->update([
                            $column => $sensitiveData->encrypt($raw),
                        ]);
                    }
                }
            });

            $verb = $dryRun ? 'would encrypt' : 'encrypted';
            $this->info("[{$table}.{$column}] {$verb} {$encrypted}, already encrypted {$alreadyEncrypted}, null {$blank}.");
        }

        return self::SUCCESS;
    }
}
