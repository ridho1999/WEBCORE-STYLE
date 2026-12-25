@extends('master::layouts.app')

@section('title', $moduleKey)

@section('content')
    {{--
        Shell HTML minimal (temuan reviewer akhir I7): Livewire hanya
        menyuntikkan asetnya sendiri (@livewireStyles/@livewireScripts)
        lewat deteksi </head>/</html> di layout (resources/views/layouts/app.blade.php)
        — package ini sengaja tidak memaksakan layout host (bank bisa
        override view ini dan layout-nya), tapi perlu shell default yang
        benar-benar bisa dipakai apa adanya, termasuk tampilan (UI restyle
        2026-12-25, mengikuti pola topbar+sidebar+card dari core-bank).
    --}}
    {{--
        Alias terdaftar (Livewire::component(), lihat MasterServiceProvider::boot(),
        RULING Task 8 — menimpa ruling Task 5/6/8 sebelumnya yang memakai FQCN
        langsung): FQCN hanya bekerja untuk render pertama, request Livewire
        berikutnya (update/aksi) mencari komponen lewat nama hasil-generate dari
        namespace package, bukan FQCN, dan gagal tanpa alias eksplisit ini.
    --}}
    <div class="space-y-4">
        @livewire('master::livewire.module-filter-bar', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
        @livewire('master::livewire.module-table', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
        @livewire('master::livewire.module-form', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    </div>
@endsection
