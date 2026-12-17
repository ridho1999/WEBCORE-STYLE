<?php

namespace CoreBank\Master\Tests\Fixtures;

use CoreBank\Master\Support\Casts\SensitiveCast;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan: rencana semula menyebut atribut PHP `#[Cast('nik', SensitiveCast::class)]`
 * untuk Laravel 13 — atribut itu TIDAK ADA di vendored laravel/framework v13.48.0
 * (hanya Table/Guarded/Hidden/dst. yang ada di Illuminate\Database\Eloquent\Attributes).
 * Mekanisme cast yang sebenarnya ada dan setara: method `protected function casts(): array`
 * (konvensi Laravel 11+), dipakai di sini — hasil akhirnya (encrypt on set, decrypt on
 * get) persis sama dengan yang dimaksud rencana.
 */
#[Table('merchants')]
#[Guarded([])]
class SensitiveCastMerchant extends Model
{
    protected function casts(): array
    {
        return ['nik' => SensitiveCast::class];
    }
}
