<?php

namespace CoreBank\Master\Modules\Support;

class ColumnOverrideResolver
{
    /**
     * @param  array<int, array{key:string,label:string,order:int,format:?string,source:?string}>  $baseColumns
     * @param  array{add?:array,remove?:array<int,string>,reorder?:array<int,string>,relabel?:array<string,string>}  $overrides
     * @return array<int, array{key:string,label:string,order:int,format:?string,source:?string}>
     */
    public function resolve(array $baseColumns, array $overrides): array
    {
        $columns = [];
        foreach ($baseColumns as $column) {
            $columns[$column['key']] = $column;
        }

        foreach ($overrides['remove'] ?? [] as $key) {
            unset($columns[$key]);
        }

        foreach ($overrides['add'] ?? [] as $column) {
            $columns[$column['key']] = $column;
        }

        foreach ($overrides['relabel'] ?? [] as $key => $label) {
            if (isset($columns[$key])) {
                $columns[$key]['label'] = $label;
            }
        }

        if (! empty($overrides['reorder'])) {
            $ordered = [];
            foreach ($overrides['reorder'] as $key) {
                if (isset($columns[$key])) {
                    $ordered[$key] = $columns[$key];
                    unset($columns[$key]);
                }
            }
            $columns = $ordered + $columns;
        }

        return array_values($columns);
    }
}
