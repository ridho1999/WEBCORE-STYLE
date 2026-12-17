<?php

namespace CoreBank\Master\Tests\Pagination;

use CoreBank\Master\Pagination\CursorPaginator;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CursorPaginatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('cursor_items', function ($table) {
            $table->id();
        });

        for ($i = 0; $i < 3; $i++) {
            CursorPaginatorTestItem::query()->create([]);
        }
    }

    public function test_first_page_returns_items_ordered_by_id_with_cursor_for_next_page(): void
    {
        $page = (new CursorPaginator())->paginate(CursorPaginatorTestItem::query(), null, 2);

        $this->assertCount(2, $page->items());
        $this->assertTrue($page->hasMore());
        $this->assertSame(2, $page->nextCursor());
    }

    public function test_next_page_starts_after_cursor_without_offset(): void
    {
        $page = (new CursorPaginator())->paginate(CursorPaginatorTestItem::query(), 2, 2);

        $this->assertSame([3], array_column($page->items(), 'id'));
    }

    public function test_last_page_has_no_more_and_null_cursor(): void
    {
        $page = (new CursorPaginator())->paginate(CursorPaginatorTestItem::query(), 2, 2);

        $this->assertFalse($page->hasMore());
        $this->assertNull($page->nextCursor());
    }
}

class CursorPaginatorTestItem extends Model
{
    protected $table = 'cursor_items';

    protected $guarded = [];

    public $timestamps = false;
}
