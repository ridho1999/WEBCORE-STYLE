<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;

class ImportService
{
    /**
     * $input: resource stream (fopen()) — dibaca baris per baris lewat
     * fgetcsv(), bukan string CSV utuh (alasan sama dengan streamCsv()).
     *
     * @return array{imported:int,skipped:int}
     */
    public function importFromStream(ModuleContract $module, $input, string $bankCode, string $role): array
    {
        if (! ($module->actions()['import'] ?? false)) {
            throw ActionNotEnabledException::forAction('import', $module->key());
        }

        $header = fgetcsv($input);

        if ($header === false) {
            return ['imported' => 0, 'skipped' => 0];
        }

        $imported = 0;
        $skipped = 0;
        $crud = app(CrudActionService::class);

        while (($line = fgetcsv($input)) !== false) {
            $row = array_combine($header, $line);

            // ModuleAccessDeniedException SENGAJA TIDAK ditangkap di sini — kalau
            // bank/role sama sekali tidak berhak, itu bukan soal satu baris data
            // yang tidak valid, jadi dibiarkan menyebar dan menghentikan seluruh
            // import (bukan diulang-ulang per baris untuk hasil yang sudah pasti
            // sama, dan bukan dihitung sebagai $skipped).
            try {
                $crud->create($module, $row, $bankCode, $role);
                $imported++;
            } catch (ModuleValidationException) {
                $skipped++;
            }
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }
}
