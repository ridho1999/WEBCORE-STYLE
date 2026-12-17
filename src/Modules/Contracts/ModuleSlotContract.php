<?php

namespace CoreBank\Master\Modules\Contracts;

interface ModuleSlotContract
{
    /**
     * @return array<string, array>
     */
    public function slots(): array;
}
