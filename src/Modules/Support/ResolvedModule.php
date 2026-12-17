<?php

namespace CoreBank\Master\Modules\Support;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Base module + column/query override, merged into one ModuleContract
 * instance. Field/filter/actions/customActions are passed through from
 * the base module as-is — they are not overridable at the granular level
 * in this plan (see Global Constraints).
 */
final class ResolvedModule implements ModuleContract
{
    public function __construct(
        private readonly string $key,
        private readonly array $columns,
        private readonly Builder $query,
        private readonly array $slots,
        private readonly array $formFields,
        private readonly array $filters,
        private readonly array $actions,
        private readonly array $customActions,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function baseQuery(): Builder
    {
        return $this->query;
    }

    public function slots(): array
    {
        return $this->slots;
    }

    public function formFields(): array
    {
        return $this->formFields;
    }

    public function filters(): array
    {
        return $this->filters;
    }

    public function actions(): array
    {
        return $this->actions;
    }

    public function customActions(): array
    {
        return $this->customActions;
    }
}
