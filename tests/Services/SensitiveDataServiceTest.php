<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Services\SensitiveDataService;
use CoreBank\Master\Tests\TestCase;

class SensitiveDataServiceTest extends TestCase
{
    public function test_encrypt_decrypt_round_trip(): void
    {
        $service = new SensitiveDataService();

        $cipher = $service->encrypt('123456789');

        $this->assertNotSame('123456789', $cipher);
        $this->assertSame('123456789', $service->decrypt($cipher));
    }

    public function test_mask_replaces_only_listed_keys(): void
    {
        $service = new SensitiveDataService();

        $this->assertSame(
            ['nik' => '********', 'name' => 'Budi'],
            $service->mask(['nik' => '123', 'name' => 'Budi'], ['nik'])
        );
    }
}
