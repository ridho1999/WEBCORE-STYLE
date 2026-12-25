<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Tests\TestCase;
use ReflectionClass;

/**
 * Base class murni infrastruktur test (tidak ada kode produksi di sini) —
 * dipakai ulang oleh test kontrak di repo banks-internal/bank-<kode> pada
 * plan-plan berikutnya (CI test kontrak, lihat Build & Versioning di spec).
 */
abstract class ModuleContractTestCase extends TestCase
{
    /**
     * Membuktikan $class benar-benar mengimplementasikan SETIAP method yang
     * dideklarasikan ModuleContract (lewat semua sub-contract-nya, lihat
     * ReflectionClass di bawah) DAN setiap method itu bisa benar-benar
     * dipanggil tanpa fatal error — bukan cuma pengecekan tipe statis.
     *
     * Batasan yang diketahui (belum perlu ditutup di task ini): hanya
     * berfungsi untuk kelas yang bisa di-instansiasi tanpa argumen
     * constructor — cukup untuk semua pemanggil task ini (MerchantModule,
     * subclass-nya, dan modul lain yang mengikuti pola yang sama). Kelas
     * seperti ResolvedModule (constructor-nya butuh banyak argumen) perlu
     * helper terpisah kalau nanti ada test yang butuh menguji kontraknya.
     */
    protected function assertImplementsModuleContract(string $class): void
    {
        $this->assertContains(
            ModuleContract::class,
            class_implements($class) ?: [],
            "Expected {$class} to implement ".ModuleContract::class.'.'
        );

        $instance = new $class();

        foreach ((new ReflectionClass(ModuleContract::class))->getMethods() as $method) {
            $this->assertTrue(
                method_exists($instance, $method->getName()),
                "Expected {$class} to implement {$method->getName()}()."
            );
        }

        $this->assertIsString($instance->key());
        $this->assertIsArray($instance->columns());
        $this->assertIsArray($instance->slots());
        $this->assertIsArray($instance->formFields());
        $this->assertIsArray($instance->filters());
        $this->assertIsArray($instance->actions());
        $this->assertIsArray($instance->customActions());
        $instance->baseQuery();
    }

    /**
     * @param  array<int, array{key:string}>  $columns
     * @param  array<int, string>  $expectedKeys
     */
    protected function assertColumnsAreOrdered(array $columns, array $expectedKeys): void
    {
        $this->assertSame($expectedKeys, array_column($columns, 'key'));
    }
}
