<?php

namespace CoreBank\Master\Modules\Contracts;

interface ModuleActionsContract
{
    /**
     * @return array{create:bool,update:bool,delete:bool,export:bool,import:bool}
     */
    public function actions(): array;

    /**
     * @return array<string, array{label:string,permission:string,handler:callable}>
     */
    public function customActions(): array;
}
