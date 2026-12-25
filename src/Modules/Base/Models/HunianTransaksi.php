<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari hunian_transaksi di project lama -- tabel laporan billing
 * hunian/rusun yang sudah didenormalisasi sendiri (branch_code, branch_name,
 * rusun_name, petugas_name, dst langsung tersimpan di baris transaksi).
 * Dipakai BillingHunianReportModule, BillingHunianSummaryModule.
 */
#[Table('hunian_transaksi')]
#[Guarded([])]
class HunianTransaksi extends Model
{
    use Auditable;
}
