<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedPaginatedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Support\Facades\DB;

final class PaginatesReadsTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('paginates_reads');

        self::createCriteriaOrdersTable();

        DB::table('criteria_orders')->insert([
            ['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a'],
            ['id' => 2, 'account_id' => 1, 'status' => 'paid', 'type' => 'a'],
            ['id' => 3, 'account_id' => 1, 'status' => 'new', 'type' => 'hidden'],
            ['id' => 4, 'account_id' => 2, 'status' => 'new', 'type' => 'a'],
            ['id' => 5, 'account_id' => 1, 'status' => 'new', 'type' => 'a'],
            ['id' => 6, 'account_id' => 1, 'status' => 'paid', 'type' => 'a'],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            $this->restoreStrictLazyLoading();
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    public function test_returns_page_items_and_real_total_respecting_scope(): void
    {
        $result = (new ScopedPaginatedCriteriaOrderRepository)->listWithTotal(
            self::account(1),
            Projection::columns('id'),
            static fn (CriteriaOrder $o): int => $o->id,
            Page::of(2, 2),
            static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc),
        );

        self::assertSame(4, $result->total);
        self::assertSame([5, 6], $result->items);
        self::assertSame(2, $result->page->page);

        $beyond = (new ScopedPaginatedCriteriaOrderRepository)->listWithTotal(
            self::account(1),
            Projection::all(),
            static fn (CriteriaOrder $o): int => $o->id,
            Page::of(9, 2),
            static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc),
        );

        self::assertSame([], $beyond->items);
        self::assertSame(4, $beyond->total);
    }

    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }
}
