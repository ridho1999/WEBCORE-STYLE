<?php

namespace CoreBank\Master\Modules\Contracts;

interface ModuleFormContract
{
    /**
     * @return array<int, array{key:string,label:string,type:string,order:int,source?:mixed,rules?:array}>
     */
    public function formFields(): array;
}
