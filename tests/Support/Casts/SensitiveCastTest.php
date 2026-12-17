<?php

namespace CoreBank\Master\Tests\Support\Casts;

use CoreBank\Master\Tests\Fixtures\SensitiveCastMerchant;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class SensitiveCastTest extends TestCase
{
    public function test_cast_encrypts_on_set_and_decrypts_on_get(): void
    {
        $model = SensitiveCastMerchant::create([
            'mid' => 'M800',
            'name' => 'Toko',
            'status' => 'active',
            'nik' => '3171000000000099',
        ]);

        $raw = DB::table('merchants')->where('id', $model->id)->value('nik');
        $this->assertNotSame('3171000000000099', $raw);

        $fresh = SensitiveCastMerchant::find($model->id);
        $this->assertSame('3171000000000099', $fresh->nik);
    }
}
