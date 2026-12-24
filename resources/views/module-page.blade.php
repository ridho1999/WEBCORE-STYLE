<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $moduleKey }}</title>
    {{--
        Shell HTML minimal (temuan reviewer akhir I7): Livewire hanya
        menyuntikkan asetnya sendiri (@livewireStyles/@livewireScripts)
        lewat deteksi </head>/</html> — sebelum fix ini, module-page.blade.php
        hanyalah fragmen <div> tanpa <head>/<body> sama sekali, jadi TIDAK
        ADA JavaScript Livewire yang pernah dikirim ke browser nyata:
        wire:click/wire:model tidak akan pernah bekerja. Package ini
        sengaja tidak memaksakan layout host (bank bisa override view ini),
        tapi perlu shell default yang benar-benar bisa dipakai apa adanya.
    --}}
    @livewireStyles
</head>
<body>
    {{--
        Alias terdaftar (Livewire::component(), lihat MasterServiceProvider::boot(),
        RULING Task 8 — menimpa ruling Task 5/6/8 sebelumnya yang memakai FQCN
        langsung): FQCN hanya bekerja untuk render pertama, request Livewire
        berikutnya (update/aksi) mencari komponen lewat nama hasil-generate dari
        namespace package, bukan FQCN, dan gagal tanpa alias eksplisit ini.
    --}}
    @livewire('master::livewire.module-filter-bar', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire('master::livewire.module-table', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire('master::livewire.module-form', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])

    @livewireScripts
</body>
</html>
