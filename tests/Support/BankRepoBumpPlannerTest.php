<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Support\BankRepoBumpPlanner;
use PHPUnit\Framework\TestCase;

class BankRepoBumpPlannerTest extends TestCase
{
    public function test_plans_a_bump_for_a_bank_on_an_older_version(): void
    {
        $plan = (new BankRepoBumpPlanner())->plan([
            ['code' => 'luar1', 'repo_url' => 'https://github.com/org/bank-luar1', 'master_version' => '1.2.0'],
        ], '1.3.0');

        $this->assertCount(1, $plan);
        $this->assertSame('luar1', $plan[0]['code']);
        $this->assertSame('bump-master-1.3.0', $plan[0]['branch']);
        $this->assertSame('bump master to 1.3.0', $plan[0]['pr_title']);
    }

    public function test_skips_a_bank_already_on_the_new_version(): void
    {
        $plan = (new BankRepoBumpPlanner())->plan([
            ['code' => 'luar1', 'repo_url' => 'https://github.com/org/bank-luar1', 'master_version' => '1.3.0'],
        ], '1.3.0');

        $this->assertSame([], $plan);
    }

    public function test_skips_a_bank_that_has_never_reported_a_version(): void
    {
        $plan = (new BankRepoBumpPlanner())->plan([
            ['code' => 'luar1', 'repo_url' => 'https://github.com/org/bank-luar1', 'master_version' => null],
        ], '1.3.0');

        $this->assertSame([], $plan);
    }

    public function test_ignores_a_leading_v_in_either_version_string(): void
    {
        $plan = (new BankRepoBumpPlanner())->plan([
            ['code' => 'luar1', 'repo_url' => 'https://github.com/org/bank-luar1', 'master_version' => 'v1.2.0'],
        ], 'v1.3.0');

        $this->assertCount(1, $plan);
        $this->assertSame('bump-master-1.3.0', $plan[0]['branch']);
    }

    public function test_plans_independently_for_several_banks(): void
    {
        $plan = (new BankRepoBumpPlanner())->plan([
            ['code' => 'luar1', 'repo_url' => 'https://github.com/org/bank-luar1', 'master_version' => '1.2.0'],
            ['code' => 'luar2', 'repo_url' => 'https://github.com/org/bank-luar2', 'master_version' => '1.3.0'],
            ['code' => 'luar3', 'repo_url' => 'https://github.com/org/bank-luar3', 'master_version' => null],
        ], '1.3.0');

        $codes = array_column($plan, 'code');
        $this->assertSame(['luar1'], $codes);
    }
}
