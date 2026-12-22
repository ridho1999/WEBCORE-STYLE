<?php

namespace CoreBank\Master\Modules;

class ModuleCatalog
{
    /**
     * Modules shipped with this master package, keyed by module key.
     *
     * @return array<string,string>
     */
    public static function registered(): array
    {
        return [
            'merchant' => 'Merchant',
        ];
    }
}
