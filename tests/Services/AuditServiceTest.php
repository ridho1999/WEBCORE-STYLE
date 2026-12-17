<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Tests\TestCase;

class AuditServiceTest extends TestCase
{
    public function test_record_persists_audit_log_row(): void
    {
        (new AuditService())->record('created', 'merchant', 1, [], ['name' => 'Toko'], '7');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'created',
            'entity_type' => 'merchant',
            'entity_id' => '1',
            'actor' => '7',
        ]);
    }
}
