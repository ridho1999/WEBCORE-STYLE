<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class AuthAuditTest extends TestCase
{
    private function fakeUser(int|string $id): Authenticatable
    {
        return new class($id) implements Authenticatable
        {
            public function __construct(private int|string $id) {}

            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return $this->id;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return 'hashed';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($value) {}

            public function getRememberTokenName()
            {
                return 'remember_token';
            }
        };
    }

    public function test_successful_login_is_recorded(): void
    {
        $user = $this->fakeUser(7);

        event(new Login('web', $user, false));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'login',
            'entity_type' => 'auth',
            'entity_id' => '7',
            'actor' => '7',
        ]);

        $row = DB::table('audit_logs')->where('action', 'login')->first();
        $after = json_decode($row->after, true);
        $this->assertArrayHasKey('ip', $after);

        // Retrofit (Task 16): listener Login yang sama sekarang juga
        // memanggil SessionGuardService::claim() — bukan cuma menulis audit.
        $this->assertDatabaseHas('active_sessions', [
            'user_id' => 7,
            'bank_code' => 'demo',
        ]);
    }

    public function test_logout_is_recorded(): void
    {
        $user = $this->fakeUser(9);

        event(new Logout('web', $user));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'logout',
            'entity_id' => '9',
            'actor' => '9',
        ]);
    }

    public function test_failed_login_is_recorded_without_password(): void
    {
        event(new Failed('web', null, ['email' => 'test@bank.co', 'password' => 'rahasia-salah']));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'login_failed',
            'entity_id' => 'test@bank.co',
        ]);

        $row = DB::table('audit_logs')->where('action', 'login_failed')->first();

        $this->assertNull($row->actor);
        $this->assertStringNotContainsString('rahasia-salah', (string) $row->before);
        $this->assertStringNotContainsString('rahasia-salah', (string) $row->after);
    }
}
