<?php

namespace CoreBank\Master\Core;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use Illuminate\Support\ServiceProvider;

class MasterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Registry::class, function () {
            $registry = new Registry();
            $registry->register('merchant', MerchantModule::class);

            return $registry;
        });

        // Dipindah lebih awal dari rencana semula di Task 12 (lihat Task 8 Interfaces):
        // OverrideLocator butuh BankConfig::overridesPath() dan adalah konsumen PERTAMA
        // yang benar-benar memerlukan BankConfig lewat container.
        $this->app->singleton(BankConfig::class, fn ($app) => BankConfig::load(config('master.bank_config_path')));

        $this->app->singleton(
            OverrideLocator::class,
            fn ($app) => new OverrideLocator($app->make(BankConfig::class)->overridesPath())
        );
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');
    }
}
