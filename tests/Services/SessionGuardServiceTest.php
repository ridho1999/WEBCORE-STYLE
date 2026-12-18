<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;

class SessionGuardServiceTest extends TestCase
{
    public function test_claim_then_is_current_returns_true_for_same_token(): void
    {
        $token = app(SessionGuardService::class)->claim('bank-a', 1);

        $this->assertTrue(app(SessionGuardService::class)->isCurrent('bank-a', 1, $token));
    }

    public function test_second_claim_invalidates_first_token(): void
    {
        $firstToken = app(SessionGuardService::class)->claim('bank-a', 1);
        $secondToken = app(SessionGuardService::class)->claim('bank-a', 1);

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertFalse(app(SessionGuardService::class)->isCurrent('bank-a', 1, $firstToken));
        $this->assertTrue(app(SessionGuardService::class)->isCurrent('bank-a', 1, $secondToken));
    }

    public function test_is_current_fails_closed_when_no_row_exists(): void
    {
        $this->assertFalse(app(SessionGuardService::class)->isCurrent('bank-a', 999, 'token-acak-apa-saja'));
    }
}
