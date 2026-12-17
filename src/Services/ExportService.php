<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;

class ExportService
{
    /**
     * $output: resource stream (fopen()) — baris ditulis LANGSUNG ke stream ini
     * per baris per chunk, tidak pernah dikumpulkan jadi satu string/array di
     * memori (tabel ini tumbuh 800rb-1 juta baris/hari, lihat Global Constraints).
     */
    public function streamCsv(ModuleContract $module, $output): void
    {
        if (! ($module->actions()['export'] ?? false)) {
            throw ActionNotEnabledException::forAction('export', $module->key());
        }

        $columnKeys = array_column($module->columns(), 'key');
        $columnLabels = array_column($module->columns(), 'label');
        $sensitiveKeys = $this->sensitiveKeysFor($module);

        fputcsv($output, $columnLabels);

        $rowCount = 0;

        // chunkById (BUKAN get() sekaligus) — soft-deleted rows otomatis tidak
        // ikut ter-chunk karena baseQuery() adalah query Eloquent, global scope
        // SoftDeletes berlaku juga di sini, tidak perlu exclusion manual.
        $module->baseQuery()->chunkById(500, function ($rows) use ($output, $columnKeys, $sensitiveKeys, &$rowCount) {
            foreach ($rows as $row) {
                $attributes = $row->toArray();

                if (! empty($sensitiveKeys)) {
                    $attributes = app(SensitiveDataService::class)->mask($attributes, $sensitiveKeys);
                }

                fputcsv($output, array_map(
                    static fn (string $key) => $attributes[$key] ?? null,
                    $columnKeys
                ));

                $rowCount++;
            }
        });

        // Mencatat METADATA ekspor (jumlah baris, pelaku) — bukan isi file-nya.
        app(AuditService::class)->record(
            'exported',
            $module->key(),
            0,
            ['row_count' => $rowCount],
            [],
            auth()->id() !== null ? (string) auth()->id() : null,
        );
    }

    private function sensitiveKeysFor(ModuleContract $module): array
    {
        $model = $module->baseQuery()->getModel();

        return method_exists($model, 'sensitiveKeys') ? $model->sensitiveKeys() : [];
    }
}
