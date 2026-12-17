<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ModuleTableTest extends TestCase
{
    private function seedMerchants(int $count): void
    {
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'mid' => sprintf('M%03d', $i),
                'name' => "Toko {$i}",
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('merchants')->insert($rows);
    }

    public function test_mounts_with_first_page_of_rows(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', fn ($rows) => count($rows) === 25)
            ->assertSet('hasMore', true);
    }

    public function test_next_page_replaces_rows_with_next_batch_instead_of_appending(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('nextPage')
            ->assertSet('rows', fn ($rows) => count($rows) === 5)
            ->assertSet('hasMore', false);
    }

    public function test_previous_page_returns_to_prior_batch(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('nextPage')
            ->call('previousPage')
            ->assertSet('rows', fn ($rows) => count($rows) === 25);
    }

    public function test_rendered_view_contains_no_html_form_element(): void
    {
        $this->seedMerchants(5);

        $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_rendered_view_escapes_stored_xss_payload_in_row_data(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M1',
            'name' => '<script>alert(1)</script>',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * Retrofit kritis (Task 8): bukti bahwa override bank sekarang benar-benar
     * berefek lewat ModuleTable, bukan cuma lolos saat resolver diuji manual.
     * Jika ModuleTable::loadPage() masih memakai Registry::resolveBase() (jalur
     * lama, Task 4-7), test ini GAGAL (count === 2, bukan 1) karena file
     * overrides/queries/merchant.php tidak pernah dibaca sama sekali.
     */
    public function test_mount_reflects_query_override_end_to_end(): void
    {
        config(['master.bank_config_path' => __DIR__.'/../../Fixtures/bank.config.query-override.php']);

        DB::table('merchants')->insert([
            ['mid' => 'M001', 'name' => 'Toko Aktif', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['mid' => 'M002', 'name' => 'Toko Nonaktif', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', fn ($rows) => count($rows) === 1);
    }

    /**
     * Retrofit (Task 11 — celah PDP): sebelum ini, kolom sensitif (nik) hanya
     * tersamar di audit log/export, TETAP PLAINTEXT di $rows yang benar-benar
     * sampai ke layar (dan ke payload Livewire sisi klien).
     */
    public function test_rendered_rows_mask_sensitive_columns(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M999',
            'name' => 'Toko Sensitif',
            'status' => 'active',
            'nik' => '3171000000000001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', function ($rows) {
                return $rows[0]['nik'] === '********' && $rows[0]['nik'] !== '3171000000000001';
            });
    }
}
