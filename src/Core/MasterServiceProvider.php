<?php

namespace CoreBank\Master\Core;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Registry;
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
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');
    }
}
