<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Role;
use CoreBank\Master\Modules\Base\Models\User;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Services\CrudActionService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Modul bisnis kelima MASTER. Padanan bersih dari UserRef/users_admin di
 * project lama — mengelola akun staff bank (username, email, nama, role,
 * status), BUKAN mesin otentikasi/sesi login (itu di luar cakupan task ini).
 * User::class (lihat casts 'hashed') menangani hashing password sendiri,
 * jadi CrudActionService::create()/update() yang generik tidak perlu tahu
 * apa pun soal password secara khusus.
 *
 * Dua penyimpangan sengaja dari UserRef lama (per keputusan brainstorming
 * 2026-12-24): (1) tidak ada pengecekan role-id hardcoded untuk boleh
 * block/unblock user lain — keduanya lewat permission eksplisit
 * ('user.block'), persis seperti reset_status/unlink_device; (2) aksi
 * "reset password" menerima password baru lewat $payload
 * (CustomActionService::run(), parameter baru) alih-alih men-generate atau
 * menampilkan password — admin yang menentukan nilainya, hasil akhirnya
 * selalu sudah ter-hash, tidak pernah ditampilkan balik.
 *
 * Form reset-password/block di UI Livewire SENGAJA belum disambungkan di
 * task ini (sama seperti ruling export/import DeviceModule) — baru
 * terbukti di level service (CrudActionService/CustomActionService), bukan
 * tombol nyata di module-table.blade.php.
 */
class UserModule implements ModuleContract
{
    public function key(): string
    {
        return 'user';
    }

    public function columns(): array
    {
        return [
            ['key' => 'username', 'label' => 'Username', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'email', 'label' => 'Email', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'full_name', 'label' => 'Nama Lengkap', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'role_description', 'label' => 'Role', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 6, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return User::query()->with('role');
    }

    public function slots(): array
    {
        return [
            'header_actions' => [],
            'extra_columns' => [],
            'extra_filters' => [],
        ];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'username',
                'label' => 'Username',
                'type' => 'text',
                'order' => 1,
                'rules' => ['required', 'string', 'max:255', 'unique:users,username'],
            ],
            [
                'key' => 'email',
                'label' => 'Email',
                'type' => 'text',
                'order' => 2,
                'rules' => ['required', 'email', 'max:255', 'unique:users,email'],
            ],
            [
                'key' => 'full_name',
                'label' => 'Nama Lengkap',
                'type' => 'text',
                'order' => 3,
                'rules' => ['required', 'string', 'max:255'],
            ],
            [
                'key' => 'role_id',
                'label' => 'Role',
                'type' => 'select',
                'order' => 4,
                'source' => fn () => Role::query()->pluck('description', 'id')->all(),
                'rules' => ['nullable', 'exists:roles,id'],
            ],
            [
                'key' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'order' => 5,
                'source' => ['active' => 'Aktif', 'blocked' => 'Diblokir'],
                'rules' => ['required', 'in:active,blocked'],
            ],
            // Validasi 'required' di sini berlaku di create() (semua field
            // wajib tervalidasi sekaligus) MAUPUN update() kalau admin
            // memang mengirim 'password' — tapi CrudActionService::update()
            // hanya memvalidasi key yang BENAR-BENAR ada di $attributes
            // (partial: true), jadi mengedit user tanpa menyertakan
            // 'password' tidak pernah dipaksa mengisi ulang.
            [
                'key' => 'password',
                'label' => 'Password',
                'type' => 'password',
                'order' => 6,
                'rules' => ['required', 'string', 'min:8'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'source' => ['active' => 'Aktif', 'blocked' => 'Diblokir'],
            ],
        ];
    }

    public function actions(): array
    {
        return [
            'create' => true,
            'update' => true,
            'delete' => true,
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [
            'block' => [
                'label' => 'Block User',
                'permission' => 'user.block',
                'handler' => function (int|string $id, string $bankCode, string $role): void {
                    app(CrudActionService::class)->update($this, $id, ['status' => 'blocked'], $bankCode, $role);
                },
            ],
            'reset_password' => [
                'label' => 'Reset Password',
                'permission' => 'user.reset_password',
                'handler' => function (int|string $id, string $bankCode, string $role, array $payload = []): void {
                    app(CrudActionService::class)->update($this, $id, ['password' => $payload['password'] ?? null], $bankCode, $role);
                },
            ],
        ];
    }
}
