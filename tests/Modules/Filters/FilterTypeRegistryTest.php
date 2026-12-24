<?php

namespace CoreBank\Master\Tests\Modules\Filters;

use CoreBank\Master\Modules\Filters\Exceptions\UnknownFilterTypeException;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class FilterTypeRegistryTest extends TestCase
{
    public function test_unknown_filter_type_throws(): void
    {
        $this->expectException(UnknownFilterTypeException::class);

        (new FilterTypeRegistry())->applierFor('does-not-exist');
    }

    /**
     * Sebelum fix ini (Task 4, plan 2026-12-24-master-second-business-module),
     * metode ini mengembalikan list sekuensial apa adanya. resolveSource()
     * baru pertama kali benar-benar dipakai oleh ModuleForm/ModuleFilterBar
     * di plan itu, dan field partial select.blade.php sudah mengasumsikan
     * $options berbentuk value=>label (lihat resources/views/fields/select.blade.php)
     * — jadi list sekuensial dinormalisasi jadi value==label di sini, bukan
     * di setiap pemanggil.
     */
    public function test_resolve_source_normalizes_a_sequential_list_to_value_equals_label(): void
    {
        $this->assertSame(
            ['active' => 'active', 'inactive' => 'inactive'],
            (new FilterTypeRegistry())->resolveSource(['active', 'inactive']),
        );
    }

    public function test_resolve_source_leaves_an_associative_array_untouched(): void
    {
        $this->assertSame(
            ['1' => 'Ingenico'],
            (new FilterTypeRegistry())->resolveSource(['1' => 'Ingenico']),
        );
    }

    public function test_resolve_source_invokes_closure_for_dynamic_lookup(): void
    {
        $resolved = (new FilterTypeRegistry())->resolveSource(fn () => ['jakarta' => 'Jakarta', 'bandung' => 'Bandung']);

        $this->assertSame(['jakarta' => 'Jakarta', 'bandung' => 'Bandung'], $resolved);
    }
}
