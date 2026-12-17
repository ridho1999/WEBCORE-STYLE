<?php

namespace CoreBank\Master\Tests\Modules\Support;

use CoreBank\Master\Modules\Support\ColumnOverrideResolver;
use CoreBank\Master\Tests\TestCase;

class ColumnOverrideResolverTest extends TestCase
{
    private function baseColumns(): array
    {
        return [
            ['key' => 'mid', 'label' => 'MID', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name', 'label' => 'Nama', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function test_add_appends_new_column(): void
    {
        $resolved = (new ColumnOverrideResolver())->resolve($this->baseColumns(), [
            'add' => [
                ['key' => 'extra', 'label' => 'Extra', 'order' => 5, 'format' => null, 'source' => null],
            ],
        ]);

        $this->assertSame(['mid', 'name', 'status', 'created_at', 'extra'], array_column($resolved, 'key'));
    }

    public function test_remove_drops_column_by_key(): void
    {
        $resolved = (new ColumnOverrideResolver())->resolve($this->baseColumns(), [
            'remove' => ['status'],
        ]);

        $this->assertSame(['mid', 'name', 'created_at'], array_column($resolved, 'key'));
    }

    public function test_relabel_changes_label_keeps_position(): void
    {
        $resolved = (new ColumnOverrideResolver())->resolve($this->baseColumns(), [
            'relabel' => ['name' => 'Nama Merchant'],
        ]);

        $this->assertSame(['mid', 'name', 'status', 'created_at'], array_column($resolved, 'key'));
        $this->assertSame('Nama Merchant', array_column($resolved, 'label', 'key')['name']);
    }

    public function test_reorder_changes_column_sequence(): void
    {
        $resolved = (new ColumnOverrideResolver())->resolve($this->baseColumns(), [
            'reorder' => ['created_at', 'mid', 'name'],
        ]);

        $this->assertSame(['created_at', 'mid', 'name', 'status'], array_column($resolved, 'key'));
    }
}
