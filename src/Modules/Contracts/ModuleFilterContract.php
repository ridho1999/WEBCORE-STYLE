<?php

namespace CoreBank\Master\Modules\Contracts;

interface ModuleFilterContract
{
    /**
     * @return array<int, array{key:string,label:string,type:string,source?:mixed}>
     */
    public function filters(): array;
}
