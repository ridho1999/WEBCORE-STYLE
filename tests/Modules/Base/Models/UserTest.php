<?php

namespace CoreBank\Master\Tests\Modules\Base\Models;

use CoreBank\Master\Modules\Base\Models\Role;
use CoreBank\Master\Modules\Base\Models\User;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Hash;

class UserTest extends TestCase
{
    public function test_password_is_hashed_automatically_on_create(): void
    {
        $user = User::create([
            'username' => 'budi',
            'email' => 'budi@example.test',
            'full_name' => 'Budi',
            'password' => 'plain-text-secret',
        ]);

        $this->assertNotSame('plain-text-secret', $user->fresh()->password);
        $this->assertTrue(Hash::check('plain-text-secret', $user->fresh()->password));
    }

    public function test_role_description_resolves_via_relation(): void
    {
        $role = Role::create(['description' => 'Admin', 'is_active' => true]);

        $user = User::create([
            'username' => 'ani',
            'email' => 'ani@example.test',
            'full_name' => 'Ani',
            'password' => 'secret',
            'role_id' => $role->id,
        ]);

        $this->assertSame('Admin', $user->fresh()->role_description);
    }

    public function test_role_description_defaults_to_dash_when_unassigned(): void
    {
        $user = User::create([
            'username' => 'cici',
            'email' => 'cici@example.test',
            'full_name' => 'Cici',
            'password' => 'secret',
        ]);

        $this->assertSame('-', $user->fresh()->role_description);
    }
}
