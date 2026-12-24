<?php

namespace CoreBank\Master\Tests\Core;

use CoreBank\Master\Http\Livewire\ModuleFilterBar;
use CoreBank\Master\Http\Livewire\ModuleForm;
use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Tests\TestCase;
use Livewire\Livewire;

/**
 * Regresi (ledger ruling, temuan reviewer akhir C2): sebelum fix, TIDAK ADA
 * Livewire::component() yang mendaftarkan alias apa pun — mounting lewat FQCN
 * langsung di @livewire() (ruling Task 5/6/8 sebelumnya) berhasil untuk render
 * PERTAMA (Livewire::getNameAndClass() menerima objek/class secara langsung),
 * tapi nama yang DISIMPAN ke snapshot dihasilkan lewat
 * ComponentRegistry::generateNameFromClass() (misal
 * "core-bank.master.http.livewire.module-table"). SETIAP request Livewire
 * berikutnya (update/aksi apa pun lewat endpoint AJAX-nya) mencari ulang
 * class dari nama tersimpan itu lewat generateClassFromName(), yang BUKAN
 * fungsi invers sejati dari generateNameFromClass() ketika konfigurasi
 * 'livewire.class_namespace' (default App\Livewire) tidak cocok dengan
 * namespace package ini — hasilnya class yang tidak pernah ada
 * ("App\Livewire\CoreBank\Master\Http\Livewire\ModuleTable"), dan Livewire
 * melempar ComponentNotFoundException di setiap interaksi SETELAH render
 * pertama. Livewire::test() tidak pernah menangkap ini karena ia memanggil
 * komponennya langsung lewat FQCN tanpa pernah lewat siklus
 * snapshot/update HTTP nyata yang dipakai browser sungguhan.
 */
class MasterServiceProviderTest extends TestCase
{
    public function test_module_table_is_resolvable_by_its_registered_alias(): void
    {
        $component = Livewire::new('master::livewire.module-table');

        $this->assertInstanceOf(ModuleTable::class, $component);
    }

    public function test_module_form_is_resolvable_by_its_registered_alias(): void
    {
        $component = Livewire::new('master::livewire.module-form');

        $this->assertInstanceOf(ModuleForm::class, $component);
    }

    public function test_module_filter_bar_is_resolvable_by_its_registered_alias(): void
    {
        $component = Livewire::new('master::livewire.module-filter-bar');

        $this->assertInstanceOf(ModuleFilterBar::class, $component);
    }

    /**
     * Ini persis apa yang dilakukan ComponentRegistry::getNameAndClass()
     * untuk SETIAP request Livewire setelah render pertama (update/aksi apa
     * pun) — mencari class dari nama yang tersimpan di snapshot. Dengan
     * alias terdaftar, nama yang DIHASILKAN dari FQCN SAAT render pertama
     * (classToName()) harus balik lagi ke FQCN yang sama (nameToClass()) —
     * sebelum fix ini, nama yang dihasilkan tanpa alias
     * ("core-bank.master.http.livewire.module-table") tidak pernah bisa
     * dibalik ke FQCN yang benar sama sekali.
     */
    public function test_module_table_class_to_name_round_trips_through_the_registered_alias(): void
    {
        $registry = app(\Livewire\Mechanisms\ComponentRegistry::class);

        $name = $registry->getName(ModuleTable::class);
        $class = $registry->getClass($name);

        $this->assertSame('master::livewire.module-table', $name);
        $this->assertSame(ModuleTable::class, $class);
    }
}
