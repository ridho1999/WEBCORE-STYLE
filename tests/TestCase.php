<?php

namespace CoreBank\Master\Tests;

use CoreBank\Master\Core\MasterServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            MasterServiceProvider::class,
            LivewireServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Retrofit (ditemukan di Task 4): Livewire menandatangani/mengenkripsi checksum
        // komponen di setiap request test (Livewire::test()), jadi butuh app key yang valid
        // walau package ini tidak pernah mengenkripsi apa pun secara langsung sendiri.
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    // Retrofit (Task 8): bank_config_path default untuk semua test — fixture ini
    // overridesPath()-nya menunjuk ke direktori yang sengaja dikosongkan dari file
    // override apa pun, supaya resolusi modul lewat Registry::resolve() di
    // ModuleTable (retrofit kritis Task 8) tetap jatuh ke Base murni di semua test
    // yang tidak secara eksplisit menguji override.
    protected function defineEnvironment($app): void
    {
        $app['config']->set('master.bank_config_path', __DIR__.'/Fixtures/bank.config.sample.php');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('mid')->unique();
            $table->string('name');
            $table->string('status')->default('active');
            $table->string('nik')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
