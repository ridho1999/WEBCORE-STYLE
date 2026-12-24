<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use CoreBank\Master\Services\SamsatSlipDepositService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SamsatSlipDepositServiceTest extends TestCase
{
    private function actingAsReceiver(?int $instanceReceiverId): void
    {
        $user = new class($instanceReceiverId) implements Authenticatable
        {
            public function __construct(public ?int $instance_receiver_id) {}

            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return 1;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return 'hashed';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($value) {}

            public function getRememberTokenName()
            {
                return 'remember_token';
            }
        };

        $this->actingAs($user);
    }

    private function seedOneTransaction(): array
    {
        $kotaA = DB::table('reff_kota')->insertGetId(['name_kota' => 'Kota A', 'created_at' => now(), 'updated_at' => now()]);
        $kotaB = DB::table('reff_kota')->insertGetId(['name_kota' => 'Kota B', 'created_at' => now(), 'updated_at' => now()]);

        $uptA = DB::table('reff_upt_samsat')->insertGetId([
            'upt_samsat_name' => 'UPT A', 'upt_code' => 'UPTA', 'kota_id' => $kotaA, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('reff_upt_samsat')->insertGetId([
            'upt_samsat_name' => 'UPT B', 'upt_code' => 'UPTB', 'kota_id' => $kotaB, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $deviceId = DB::table('devices')->insertGetId([
            'serial_number' => 'SN-001', 'imei' => 'IMEI-001', 'merchant_mid' => 'MID001', 'upt_samsat_id' => $uptA,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('merchants')->insert([
            'mid' => 'MID001', 'name' => 'Merchant Satu', 'kota_id' => $kotaA,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tax_transaction')->insert([
            'transaction_id' => 'TRX-001', 'device_id' => $deviceId, 'mid' => 'MID001',
            'transaction_time' => '2026-12-01 10:00:00', 'transaction_status_id' => 0,
            'samsat_pokok_pkb' => 100000, 'samsat_denda_pkb' => 5000,
            'samsat_opsen_pokok_pkb' => 20000, 'samsat_denda_opsen_pkb' => 1000,
            'samsat_pokok_swdkljj' => 35000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('samsat_tax_transaction_detail')->insert([
            'transaction_id' => 'TRX-001', 'jenis_kendaraan_alias' => 'R2',
            'loket_kota_id' => $kotaA, 'opsen_kota_id' => $kotaB,
            'discount_pokok_pkb' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['kota_a' => $kotaA, 'kota_b' => $kotaB];
    }

    public function test_full_access_defaults_to_provinsi_and_offers_every_tab(): void
    {
        $this->actingAsReceiver(null);

        $context = (new SamsatSlipDepositService())->resolveContext(Request::create('/', 'GET'));

        $this->assertTrue($context['full_access']);
        $this->assertSame('provinsi', $context['group']);
        $this->assertCount(4, $context['tabs']);
    }

    public function test_full_access_can_pick_a_different_recipient_group(): void
    {
        $this->actingAsReceiver(null);

        $context = (new SamsatSlipDepositService())->resolveContext(
            Request::create('/', 'GET', ['recipient' => 'jasaraharja'])
        );

        $this->assertSame('jasaraharja', $context['group']);
    }

    public function test_scoped_account_ignores_recipient_param_from_request(): void
    {
        $kotaId = DB::table('reff_kota')->insertGetId(['name_kota' => 'Kapuas', 'created_at' => now(), 'updated_at' => now()]);
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'Bapenda Kapuas', 'group' => 'kabkota', 'kota_id' => $kotaId]);
        $this->actingAsReceiver($receiver->id);

        // Posting a different recipient must not widen a scoped account's view.
        $context = (new SamsatSlipDepositService())->resolveContext(
            Request::create('/', 'GET', ['recipient' => 'provinsi'])
        );

        $this->assertFalse($context['full_access']);
        $this->assertSame('kabkota', $context['group']);
        $this->assertSame($kotaId, $context['kota_id']);
        $this->assertSame('Bapenda Kapuas', $context['instansi_label']);
    }

    public function test_scoped_kabkota_receiver_without_kota_id_resolves_to_no_context(): void
    {
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'Bapenda Tanpa Kota', 'group' => 'kabkota']);
        $this->actingAsReceiver($receiver->id);

        $this->assertNull((new SamsatSlipDepositService())->resolveContext(Request::create('/', 'GET')));
    }

    public function test_kategori_breakdown_hides_discount_columns_but_nets_them_into_row_total(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $service = new SamsatSlipDepositService();
        $context = $service->resolveContext(Request::create('/', 'GET'));
        $result = $service->getKategoriBreakdown(Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02']), $context);

        $this->assertNotContains('DISKON POKOK PKB', array_column($result['columns'], 'label'));
        // 100000 pokok + 5000 denda - 1000 diskon = 104000, netted into row_total.
        $this->assertSame(104000.0, $result['rows'][0]['values']['row_total']);
        $this->assertSame(104000.0, $result['total_nominal']);
    }

    public function test_asal_breakdown_is_a_matrix_for_kabkota_and_a_single_row_otherwise(): void
    {
        $ids = $this->seedOneTransaction();
        $this->actingAsReceiver(null);
        $service = new SamsatSlipDepositService();
        $period = Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02']);

        $provinsiContext = $service->resolveContext(Request::create('/', 'GET'));
        $provinsiAsal = $service->getAsalBreakdown($period, $provinsiContext);
        $this->assertFalse($provinsiAsal['is_matrix']);
        $this->assertSame(104000.0, $provinsiAsal['rows'][0]['values'][(string) $ids['kota_a']]);

        $kabkotaContext = $service->resolveContext(Request::create('/', 'GET', ['recipient' => 'kabkota']));
        $kabkotaAsal = $service->getAsalBreakdown($period, $kabkotaContext);
        $this->assertTrue($kabkotaAsal['is_matrix']);
        $rowA = collect($kabkotaAsal['rows'])->firstWhere('key', (string) $ids['kota_a']);
        $this->assertSame(21000.0, $rowA['values'][(string) $ids['kota_b']]);
    }

    public function test_get_page_data_returns_403_shaped_payload_when_context_is_unresolvable(): void
    {
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'Bapenda Tanpa Kota', 'group' => 'kabkota']);
        $this->actingAsReceiver($receiver->id);

        $result = (new SamsatSlipDepositService())->getPageData(Request::create('/', 'GET'));

        $this->assertSame(403, $result['rc']);
    }

    public function test_get_page_data_bundles_context_summary_and_both_tables_consistently(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $result = (new SamsatSlipDepositService())->getPageData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame(0, $result['rc']);
        $this->assertSame(104000.0, $result['summary']['nominal']);
        $this->assertSame($result['kategori']['total_nominal'], $result['summary']['nominal']);
    }
}
