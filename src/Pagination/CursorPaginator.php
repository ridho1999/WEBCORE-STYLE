<?php

namespace CoreBank\Master\Pagination;

use Illuminate\Database\Eloquent\Builder;

class CursorPaginator
{
    public function paginate(Builder $query, ?int $cursor, int $perPage = 25): CursorPage
    {
        if ($cursor !== null) {
            $query->where('id', '>', $cursor);
        }

        $rows = $query->orderBy('id')->limit($perPage + 1)->get();

        $hasMore = $rows->count() > $perPage;

        $items = $hasMore ? $rows->slice(0, $perPage)->values() : $rows;

        $nextCursor = $hasMore ? $items->last()->id : null;

        return new CursorPage($items->all(), $nextCursor, $hasMore);
    }
}
