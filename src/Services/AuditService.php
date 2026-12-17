<?php

namespace CoreBank\Master\Services;

use Illuminate\Support\Facades\DB;

class AuditService
{
    public function record(
        string $action,
        string $entityType,
        int|string $entityId,
        array $before,
        array $after,
        ?string $actor,
    ): void {
        DB::table('audit_logs')->insert([
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'actor' => $actor,
            'before' => json_encode($before),
            'after' => json_encode($after),
            'created_at' => now(),
        ]);
    }
}
