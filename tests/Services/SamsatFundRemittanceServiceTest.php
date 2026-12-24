<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use CoreBank\Master\Services\SamsatFundRemittanceService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SamsatFundRemittanceServiceTest extends TestCase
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

    /**
     * Satu kota (dengan UPT Samsat aktif), satu device terpasang ke UPT itu,
     * satu merchant, dan satu transaksi pajak lengkap dengan rincian sttd --
     * fixture dasar dipakai hampir semua test di file ini.
     */
    private function seedOneTransaction(array $sttdOverrides = [], array $txOverrides = []): array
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

        DB::table('tax_transaction')->insert(array_merge([
            'transaction_id' => 'TRX-001', 'device_id' => $deviceId, 'mid' => 'MID001',
            'transaction_time' => '2026-12-01 10:00:00', 'transaction_status_id' => 0,
            'samsat_pokok_pkb' => 100000, 'samsat_denda_pkb' => 5000,
            'samsat_bbpnkb' => 0, 'samsat_tunggakan_pkb' => 0, 'samsat_tunggakan_denda_pkb' => 0,
            'samsat_pokok_sp3' => 0,
            'samsat_opsen_pokok_pkb' => 20000, 'samsat_denda_opsen_pkb' => 1000,
            'samsat_tunggakan_opsen_pkb' => 0, 'samsat_denda_tunggakan_opsen_pkb' => 0,
            'samsat_pokok_swdkljj' => 35000, 'samsat_denda_swdkljj' => 0,
            'samsat_tunggakan_swdkljj' => 0, 'samsat_tunggakan_denda_swdkljj' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $txOverrides));

        DB::table('samsat_tax_transaction_detail')->insert(array_merge([
            'transaction_id' => 'TRX-001', 'jenis_kendaraan_alias' => 'R2',
            'loket_kota_id' => $kotaA, 'opsen_kota_id' => $kotaB,
            'pokok_admstnk' => 5000, 'denda_admstnk' => 0,
            'pokok_admtnk' => 2500, 'denda_admtnk' => 0,
            'discount_pokok_pkb' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ], $sttdOverrides));

        return ['kota_a' => $kotaA, 'kota_b' => $kotaB, 'upt_a' => $uptA];
    }

    public function test_instansi_map_declares_four_groups_with_prefixes(): void
    {
        $map = (new SamsatFundRemittanceService())->getInstansiMap();

        $this->assertSame(['provinsi', 'kabkota', 'jasaraharja', 'polda'], array_keys($map));
        $this->assertSame('PKB', $map['provinsi']['prefix']);
        $this->assertSame('Opsen', $map['kabkota']['prefix']);
        $this->assertSame('SWDKLLJ', $map['jasaraharja']['prefix']);
        $this->assertSame('Admin STNK', $map['polda']['prefix']);
    }

    public function test_receiver_scope_is_unrestricted_without_instance_receiver_id(): void
    {
        $this->actingAsReceiver(null);

        $this->assertSame(['group' => null, 'kota_id' => null], (new SamsatFundRemittanceService())->receiverScope());
    }

    public function test_receiver_scope_rejects_an_unauthenticated_caller(): void
    {
        // No actingAs() at all -- auth()->user() is null. An unauthenticated
        // caller must be refused, not silently treated as full-access: the
        // route middleware is the first line of defense, but this guard is
        // the one place that actually decides how much financial data a
        // caller sees, so it must not trust an absent session as "no scope
        // restriction needed".
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new SamsatFundRemittanceService())->receiverScope();
    }

    public function test_receiver_scope_resolves_group_and_kota_from_instansi_receiver(): void
    {
        $kotaId = DB::table('reff_kota')->insertGetId(['name_kota' => 'Kapuas', 'created_at' => now(), 'updated_at' => now()]);
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'Bapenda Kapuas', 'group' => 'kabkota', 'kota_id' => $kotaId]);

        $this->actingAsReceiver($receiver->id);

        $this->assertSame(['group' => 'kabkota', 'kota_id' => $kotaId], (new SamsatFundRemittanceService())->receiverScope());
    }

    public function test_receiver_scope_throws_when_instance_receiver_id_is_dangling(): void
    {
        $this->actingAsReceiver(99999);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        (new SamsatFundRemittanceService())->receiverScope();
    }

    public function test_summary_sums_pkb_and_opsen_components_for_unscoped_account(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $summary = (new SamsatFundRemittanceService())->getSummaryData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        // provinsi: 100000 pokok + 5000 denda - 1000 diskon = 104000
        $this->assertSame(104000.0, $summary['boxes']['provinsi']['nominal']);
        // kabkota (Opsen): 20000 + 1000 = 21000
        $this->assertSame(21000.0, $summary['boxes']['kabkota']['nominal']);
        // jasaraharja: 35000
        $this->assertSame(35000.0, $summary['boxes']['jasaraharja']['nominal']);
        // polda: 5000 + 2500 = 7500
        $this->assertSame(7500.0, $summary['boxes']['polda']['nominal']);
        $this->assertSame(1, $summary['boxes']['provinsi']['unit']);
        $this->assertSame('PKB - R2', $summary['boxes']['provinsi']['items'][0]['label']);
    }

    public function test_summary_excludes_failed_transactions(): void
    {
        $this->seedOneTransaction(txOverrides: ['transaction_status_id' => 1, 'transaction_id' => 'TRX-GAGAL']);
        DB::table('samsat_tax_transaction_detail')->where('transaction_id', 'TRX-001')->update(['transaction_id' => 'TRX-GAGAL']);
        $this->actingAsReceiver(null);

        $summary = (new SamsatFundRemittanceService())->getSummaryData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame([], $summary['boxes']['provinsi']['items']);
        $this->assertSame(0, $summary['boxes']['provinsi']['nominal']);
    }

    public function test_summary_is_restricted_to_scoped_instansi_group(): void
    {
        $this->seedOneTransaction();
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'PT Jasa Raharja', 'group' => 'jasaraharja']);
        $this->actingAsReceiver($receiver->id);

        $summary = (new SamsatFundRemittanceService())->getSummaryData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame(['jasaraharja'], array_keys($summary['boxes']));
    }

    public function test_summary_scoped_to_kabkota_filters_by_opsen_kota_id(): void
    {
        $ids = $this->seedOneTransaction();
        $receiver = InstansiReceiver::create(['instansi_receiver_name' => 'Bapenda Kota A', 'group' => 'kabkota', 'kota_id' => $ids['kota_a']]);
        $this->actingAsReceiver($receiver->id);

        // sttd.opsen_kota_id is kota_b, not kota_a (the scoped receiver's own kota) -> no rows match.
        $summary = (new SamsatFundRemittanceService())->getSummaryData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame([], $summary['boxes']['kabkota']['items']);
    }

    public function test_distribusi_provinsi_groups_by_device_upt_kota(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $result = (new SamsatFundRemittanceService())->getDistribusiProvinsiData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame(['provinsi', 'jasaraharja', 'polda'], array_column($result['columns'], 'key'));
        $row = $result['rows'][0];
        $this->assertSame('Kota A', $row['label']);
        $this->assertSame(104000.0, $row['values']['provinsi']);
    }

    public function test_distribusi_opsen_matrix_places_nominal_at_asal_tujuan_cell(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $result = (new SamsatFundRemittanceService())->getDistribusiOpsenData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $rowA = collect($result['rows'])->firstWhere('label', 'Kota A');
        $kotaBColumn = collect($result['columns'])->firstWhere('label', 'Kota B');

        $this->assertSame(21000.0, $rowA['values'][$kotaBColumn['key']]);
    }

    public function test_rincian_pelimpahan_is_balanced_when_every_component_is_distributed(): void
    {
        $this->seedOneTransaction();
        $this->actingAsReceiver(null);

        $result = (new SamsatFundRemittanceService())->getRincianPelimpahanData(
            Request::create('/', 'GET', ['startDate' => '2026-12-01', 'endDate' => '2026-12-02'])
        );

        $this->assertSame('seimbang', $result['status']);
        $this->assertEqualsWithDelta($result['total_dana_tertampung'], $result['total_nominal_pelimpahan'], 0.01);
        $this->assertSame('IA Dana Talangan EDC E-Samsat', $result['rows'][0]['keterangan']);
    }
}
