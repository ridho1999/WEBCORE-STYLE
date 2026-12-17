<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Tests\Fixtures\SensitiveAuditableMerchant;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class AuditableMasksSensitiveDataTest extends TestCase
{
    public function test_audit_snapshot_masks_sensitive_keys(): void
    {
        SensitiveAuditableMerchant::create([
            'mid' => 'M801',
            'name' => 'Budi',
            'status' => 'active',
            'nik' => '3171xxxx',
        ]);

        $row = DB::table('audit_logs')->where('action', 'created')->first();

        $this->assertNotNull($row);
        $this->assertStringNotContainsString('3171xxxx', $row->after);

        $after = json_decode($row->after, true);
        $this->assertSame('********', $after['nik']);
        $this->assertSame('Budi', $after['name']);
    }
}
