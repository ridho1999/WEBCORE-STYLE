<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Base\Models\PosRewardDetail;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

/**
 * 2026-12-26: covers the gap flagged when SensitiveCast was added to
 * nik/account_number — the cast only encrypts data written *after* that
 * change. A bank already live with these tables has existing plaintext
 * rows that a model save() never touches until something edits them, so a
 * one-time backfill command is needed to bring them up to the same
 * protection: read the raw column directly (bypassing the cast, since
 * decrypting a plaintext legacy value would throw), and either leave an
 * already-encrypted value alone or encrypt a plaintext one.
 */
class EncryptLegacyPiiTest extends TestCase
{
    public function test_encrypts_legacy_plaintext_rows_in_place(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M700', 'name' => 'Toko Legacy', 'status' => 'active',
            'nik' => '3171000000000077', // plaintext, as if written before SensitiveCast existed
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);

        $raw = DB::table('merchants')->where('mid', 'M700')->value('nik');
        $this->assertNotSame('3171000000000077', $raw);
        $this->assertStringNotContainsString('3171000000000077', (string) $raw);

        $this->assertSame('3171000000000077', Merchant::where('mid', 'M700')->first()->nik);
    }

    public function test_leaves_already_encrypted_rows_decryptable(): void
    {
        // Written through the model, so nik is already real ciphertext.
        Merchant::create(['mid' => 'M701', 'name' => 'Toko Baru', 'status' => 'active', 'nik' => '3171000000000078']);

        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);

        $this->assertSame('3171000000000078', Merchant::where('mid', 'M701')->first()->nik);
    }

    public function test_skips_null_values_without_error(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M702', 'name' => 'Toko Tanpa NIK', 'status' => 'active', 'nik' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);

        $this->assertNull(Merchant::where('mid', 'M702')->first()->nik);
    }

    public function test_dry_run_leaves_the_database_untouched(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M703', 'name' => 'Toko Dry Run', 'status' => 'active',
            'nik' => '3171000000000079',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:encrypt-legacy-pii', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame('3171000000000079', DB::table('merchants')->where('mid', 'M703')->value('nik'));
    }

    public function test_running_twice_is_safe_and_value_survives(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M704', 'name' => 'Toko Dua Kali', 'status' => 'active',
            'nik' => '3171000000000080',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);
        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);

        $this->assertSame('3171000000000080', Merchant::where('mid', 'M704')->first()->nik);
    }

    public function test_covers_a_non_merchant_table_too(): void
    {
        DB::table('pos_reward_detail')->insert([
            'account_number' => '9988776655', // plaintext legacy value
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:encrypt-legacy-pii')->assertExitCode(0);

        $raw = DB::table('pos_reward_detail')->value('account_number');
        $this->assertNotSame('9988776655', $raw);
        $this->assertSame('9988776655', PosRewardDetail::first()->account_number);
    }
}
