<div>
    {{--
        FQCN langsung (bukan string alias "master::livewire.module-*"): tidak ada
        Livewire::component() yang mendaftarkan alias apa pun di codebase ini, dan
        ModuleTable sebelumnya tidak pernah di-mount dari view produksi nyata mana
        pun (lihat ledger ruling, Task 5/6/8) — Livewire 3 resolve nama kelas
        lengkap secara langsung tanpa perlu registrasi alias.
    --}}
    @livewire(\CoreBank\Master\Http\Livewire\ModuleFilterBar::class, ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire(\CoreBank\Master\Http\Livewire\ModuleForm::class, ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
</div>
