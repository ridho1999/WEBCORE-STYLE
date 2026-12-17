<?php

namespace CoreBank\Master\Tests\Fixtures;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StubModule implements ModuleContract
{
    public function key(): string
    {
        return 'stub';
    }

    public function columns(): array
    {
        return [];
    }

    public function baseQuery(): Builder
    {
        return (new class extends Model {
            protected $table = 'stub_models';

            protected $guarded = [];
        })->newQuery();
    }

    public function slots(): array
    {
        return [];
    }

    public function formFields(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [];
    }

    public function actions(): array
    {
        return [
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [];
    }
}
