<?php

namespace CoreBank\Master\Modules;

class ModuleCatalog
{
    /**
     * Modules shipped with this master package, keyed by module key.
     *
     * Portal (portal-provisioning) reads this list to know which modules
     * exist and can be toggled per bank, via FeatureEnablementService and
     * the `master:set-feature` command's own validation. Portal never boots
     * MasterServiceProvider (it opts out via composer.json's
     * "dont-discover"), so it has no way to reach Registry::keys()
     * directly — this hand-maintained list is the only bridge.
     *
     * IMPORTANT: this list must be kept in sync with every
     * $registry->register(...) call in MasterServiceProvider::register().
     * tests/Modules/ModuleCatalogTest.php asserts the two match exactly,
     * so a module registered here without being added to the Registry (or
     * vice versa) fails the test suite rather than silently drifting.
     *
     * @return array<string,string>
     */
    public static function registered(): array
    {
        return [
            'merchant' => 'Merchant',
            'device' => 'Device',
            'brand' => 'Device Brand',
            'role' => 'Role',
            'user' => 'User',
            'business_type' => 'Business Type',
            'feebased' => 'Fee-Based',
            'reward' => 'Reward',
            'reward_tax' => 'Reward Tax',
            'transaksi_parameter' => 'Parameter Transaksi',
            'type_toko' => 'Tipe Toko',
            'vehicle_type' => 'Tipe Kendaraan',
            'waste_type' => 'Tipe Sampah',
            'reason_merchant' => 'Alasan Merchant',
            'reason_unlink_device' => 'Alasan Unlink Device',
            'membership_period' => 'Periode Membership',
            'merchant_category' => 'Kategori Merchant',
            'product' => 'Produk',
            'instansi_receiver' => 'Instansi Penerima',
            'reason_billing_waiver' => 'Alasan Waiver Billing',
            'kota' => 'Kota',
            'kode_cabang' => 'Kode Cabang',
            'pajak' => 'Pajak',
            'upt_samsat' => 'UPT Samsat',
            'limit_lakupandai' => 'Limit Lakupandai',
            'audit_trail' => 'Audit Trail',
            'laporan_transaction' => 'Laporan Transaksi',
            'laporan_rekap_trx' => 'Laporan Rekap Transaksi',
            'summary_lakupandai' => 'Ringkasan Lakupandai',
            'laporan_payment' => 'Laporan Payment',
            'laporan_feebased_mdr' => 'Laporan Fee-Based MDR',
            'summary_feebased_mdr' => 'Ringkasan Fee-Based MDR',
            'laporan_sale' => 'Laporan Sale',
            'laporan_samsat_v2' => 'Laporan Samsat V2',
            'laporan_transfer' => 'Laporan Transfer',
            'summary_merchant' => 'Ringkasan Merchant',
            'summary_penjualan' => 'Ringkasan Penjualan',
            'laporan_pinpad' => 'Laporan Pinpad',
            'laporan_pinpad_v2' => 'Laporan Pinpad V2',
            'laporan_feebased_agent' => 'Laporan Fee-Based Agent',
            'laporan_purchase' => 'Laporan Purchase',
            'laporan_market' => 'Laporan Pasar',
            'laporan_billing_market' => 'Laporan Billing Pasar',
            'summary_pasar' => 'Ringkasan Pasar',
            'laporan_parkir' => 'Laporan Parkir',
            'laporan_park_membership' => 'Laporan Membership Parkir',
            'summary_parkir' => 'Ringkasan Parkir',
            'laporan_epajak' => 'Laporan e-Pajak',
            'summary_epajak' => 'Ringkasan e-Pajak',
            'laporan_retribusi_custom' => 'Laporan Retribusi Custom',
            'laporan_retribusi_hewan' => 'Laporan Retribusi Hewan',
            'summary_general' => 'Ringkasan Umum',
            'summary_hewan' => 'Ringkasan Retribusi Hewan',
            'laporan_sampah' => 'Laporan Sampah',
            'laporan_billing_sampah' => 'Laporan Billing Sampah',
            'summary_sampah' => 'Ringkasan Sampah',
            'laporan_billing_hunian' => 'Laporan Billing Hunian',
            'summary_billing_hunian' => 'Ringkasan Billing Hunian',
            'laporan_tiket' => 'Laporan Tiket',
            'summary_tiket' => 'Ringkasan Tiket',
            'laporan_pum' => 'Laporan PUM',
            'laporan_pum_posca' => 'Laporan PUM PosCA',
            'summary_pum_posca' => 'Ringkasan PUM PosCA',
            'laporan_samsat' => 'Laporan Samsat',
            'summary_samsat' => 'Ringkasan Samsat',
            'laporan_status_trx' => 'Laporan Status Transaksi',
            'summary_rekap' => 'Ringkasan Rekap',
            'monitoring_edc' => 'Monitoring EDC',
            'laporan_status_merchant' => 'Laporan Status Merchant',
            'laporan_inventory' => 'Laporan Inventory',
            'bank' => 'Bank Tujuan Transfer',
            'ticket' => 'Kategori Tiket',
            'ticket_type' => 'Tipe Tiket',
            'retribusi_general' => 'Kategori Retribusi Umum',
            'retribusi_general_type' => 'Tipe Retribusi Umum',
            'feebased_product' => 'Produk Fee-Based',
            'park_membership' => 'Membership Parkir',
            'toko' => 'Toko',
            'waste_member' => 'Member Retribusi Sampah',
            'penalty' => 'Denda Retribusi',
            'penalty_park' => 'Denda Parkir',
            'self_assessment' => 'Self Assessment',
            'merchant_close' => 'Merchant Tutup',
            'merchant_passive' => 'Merchant Pasif',
        ];
    }
}
