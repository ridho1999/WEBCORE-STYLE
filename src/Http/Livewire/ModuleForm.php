<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Services\MenuPermissionService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ModuleForm extends Component
{
    // Terkunci (temuan reviewer akhir C3): lihat catatan di ModuleTable.
    // editingId ikut dikunci — tanpa ini klien bisa menimpa id yang sedang
    // diedit lewat payload "updates" dan memaksa save() menulis ke record
    // lain, melewati alur openEdit() yang semestinya mengisi $values dari
    // data yang sudah diverifikasi lebih dulu.
    #[Locked]
    public string $moduleKey;

    #[Locked]
    public string $bankCode;

    #[Locked]
    public string $role;

    #[Locked]
    public int|string|null $editingId = null;

    public array $values = [];

    public function mount(string $moduleKey, string $bankCode, string $role): void
    {
        $this->moduleKey = $moduleKey;
        $this->bankCode = $bankCode;
        $this->role = $role;

        // Sama seperti ModuleTable::mount() — lihat komentar di sana: middleware
        // route hanya membungkus request HTTP pertama, bukan setiap panggilan
        // Livewire berikutnya (openCreate/openEdit/save lewat endpoint internal
        // Livewire).
        $this->ensureAccessible();
    }

    private function ensureAccessible(): void
    {
        if (! app(Registry::class)->isAccessible($this->moduleKey, app(FeatureGate::class))) {
            $this->denyAccess('feature_inactive');
        }

        if (! app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, $this->moduleKey)) {
            $this->denyAccess('permission_denied');
        }
    }

    private function denyAccess(string $reason): void
    {
        app(AuditService::class)->record(
            'access_denied',
            'module',
            $this->moduleKey,
            [],
            ['reason' => $reason, 'bank_code' => $this->bankCode, 'role' => $this->role],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        throw ModuleAccessDeniedException::forReason($this->moduleKey, $reason);
    }

    #[On('module-form:open-create')]
    public function openCreate(): void
    {
        $this->editingId = null;
        $this->values = [];
    }

    #[On('module-form:open-edit')]
    public function openEdit(int|string $id, array $row): void
    {
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));
        $formKeys = array_column($module->formFields(), 'key');

        $this->editingId = $id;
        $this->values = array_intersect_key($row, array_flip($formKeys));
    }

    public function save(): void
    {
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        // Fix review finding I5: field yang dikosongkan lewat UI (misal
        // Merchant MID, atau device_brand_id setelah fix I3 menambahkan
        // opsi kosong) sebelumnya dikirim ke CrudActionService sebagai
        // string kosong ('') apa adanya, bukan null — tidak konsisten
        // dengan handler unlink_device yang sudah benar memakai null
        // (lihat DeviceModule::customActions()), dan berpotensi gagal di
        // kolom integer (device_brand_id) di bawah mode strict MySQL.
        $values = $this->normalizeEmptyStringsToNull($this->values);

        try {
            if ($this->editingId === null) {
                app(CrudActionService::class)->create($module, $values, $this->bankCode, $this->role);
            } else {
                app(CrudActionService::class)->update($module, $this->editingId, $values, $this->bankCode, $this->role);
            }
        } catch (ModuleValidationException $e) {
            // Fix review finding I2: addError() sebelumnya dipanggil dengan
            // key MENTAH field ($field, misal "serial_number"), padahal
            // setiap field di module-form.blade.php di-bind lewat
            // "values.{$field['key']}" (lihat binding yang dikirim ke
            // @include di bawah). Error bag Livewire dicocokkan BERDASARKAN
            // KEY PERSIS itu — @error('values.serial_number') di partial
            // field tidak akan pernah cocok dengan error yang disimpan di
            // bawah key 'serial_number' telanjang, jadi pesan validasi
            // TIDAK PERNAH muncul di UI nyata meskipun assertHasErrors() di
            // level servis terlihat lolos.
            foreach ($e->errors() as $field => $messages) {
                $this->addError("values.{$field}", $messages[0]);
            }

            return;
        }

        $this->dispatch('module-table:refresh');
        $this->openCreate();
    }

    public function render(): View
    {
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        return view('master::livewire.module-form', [
            'formFields' => $module->formFields(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function normalizeEmptyStringsToNull(array $values): array
    {
        return array_map(static fn ($value) => $value === '' ? null : $value, $values);
    }
}
