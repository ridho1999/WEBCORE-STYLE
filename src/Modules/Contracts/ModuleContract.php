<?php

namespace CoreBank\Master\Modules\Contracts;

interface ModuleContract extends
    ColumnDefinitionContract,
    ModuleQueryContract,
    ModuleSlotContract,
    ModuleFormContract,
    ModuleFilterContract,
    ModuleActionsContract
{
    public function key(): string;
}
