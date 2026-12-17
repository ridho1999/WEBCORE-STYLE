<?php

namespace CoreBank\Master\Modules\Contracts;

interface ColumnDefinitionContract
{
    /**
     * @return array<int, array{key:string,label:string,order:int,format:?string,source:?string}>
     */
    public function columns(): array;
}
