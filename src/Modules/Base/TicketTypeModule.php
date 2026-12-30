<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffTicketType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari reff_ticket_type di project lama — katalog tipe tiket.
 * Terpisah dari TicketModule (reff_ticket) karena di schema lama keduanya
 * adalah dua tabel katalog berbeda, dihubungkan lewat merchant_ticket_type
 * (pivot, tidak dibangun modul CRUD-nya di batch ini).
 * ticket_type_id adalah primary key manual (bukan auto-increment).
 */
class TicketTypeModule implements ModuleContract
{
    public function key(): string
    {
        return 'ticket_type';
    }

    public function columns(): array
    {
        return [
            ['key' => 'ticket_type_id', 'label' => 'ID Tipe Tiket', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffTicketType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'ticket_type_id', 'label' => 'ID Tipe Tiket', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'integer', 'min:1', 'unique:reff_ticket_type,ticket_type_id']],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:255']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
        ];
    }

    public function actions(): array
    {
        return ['create' => true, 'update' => true, 'delete' => true, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
