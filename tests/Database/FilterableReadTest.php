<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Exceptions\MultipleRecordsFound;
use Breekacho0\EloquentRepository\Exceptions\ProjectionMissingPrimaryKey;
use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Support\Facades\DB;

final class FilterableReadTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('filterable_read');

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

    public function test_matching_maps_models_through_closure_with_sort_and_page(): void
    {
        $rows = (new CriteriaOrderRepository)->matchingFor(
            self::account(1),
            Projection::columns('id', 'status'),
            static fn (CriteriaOrder $o): array => ['id' => $o->id, 'status' => $o->status],
            static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Desc),
            Page::of(2, 2),
        );

        self::assertSame([['id' => 3, 'status' => 'new'], ['id' => 2, 'status' => 'paid']], $rows);
    }

    public function test_find_first_returns_first_by_sort_or_null(): void
    {
        $repository = new CriteriaOrderRepository;
        $id = static fn (CriteriaOrder $o): int => $o->id;

        self::assertSame(6, $repository->findFirstFor(self::account(1), Projection::all(), $id, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Desc)));
        self::assertNull($repository->findFirstFor(self::account(99), Projection::all(), $id));
    }

    public function test_find_returns_single_row_null_or_throws_on_many(): void
    {
        $repository = new CriteriaOrderRepository;
        $id = static fn (CriteriaOrder $o): int => $o->id;

        self::assertSame(4, $repository->findFor(self::account(2), Projection::all(), $id));
        self::assertNull($repository->findFor(self::account(99), Projection::all(), $id));

        $this->expectException(MultipleRecordsFound::class);
        $repository->findFor(self::account(1), Projection::all(), $id);
    }

    public function test_count_and_exist(): void
    {
        $repository = new CriteriaOrderRepository;

        self::assertSame(5, $repository->countFor(self::account(1)));
        self::assertTrue($repository->existFor(self::account(2)));
        self::assertFalse($repository->existFor(self::account(99)));
    }

    public function test_base_query_scope_applies_to_every_read(): void
    {
        $repository = new ScopedCriteriaOrderRepository;
        $id = static fn (CriteriaOrder $o): int => $o->id;

        self::assertSame(4, $repository->countFor(self::account(1)));
        self::assertSame([1, 2, 5, 6], $repository->matchingFor(self::account(1), Projection::all(), $id, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)));
        self::assertNull($repository->findFirstFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->type('hidden'), Projection::all(), $id));
        self::assertFalse($repository->existFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->type('hidden')));
        self::assertSame([1, 2, 5, 6], array_merge(...iterator_to_array($repository->chunkByCursor(self::account(1), Projection::all(), $id, 3), false)));
    }

    public function test_chunk_by_cursor_iterates_every_row_once_and_extracts_key_before_mapping(): void
    {
        $repository = new CriteriaOrderRepository;

        $chunks = iterator_to_array($repository->chunkByCursor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->status('new')->accountId(1),
            Projection::columns('id'),
            static fn (CriteriaOrder $o): string => 'order-'.$o->id,
            2,
        ), false);

        self::assertSame([['order-1', 'order-3'], ['order-5']], $chunks);

        $seen = [];
        $mutated = $repository->chunkByCursor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->type('a'),
            Projection::columns('id'),
            static function (CriteriaOrder $o) use (&$seen): int {
                $seen[] = $o->id;
                $o->id = 0;

                return $o->id;
            },
            2,
        );

        self::assertSame([2, 2, 1], array_map('count', iterator_to_array($mutated, false)));
        self::assertSame([1, 2, 4, 5, 6], $seen);
    }

    public function test_second_keyset_query_uses_qualified_primary_key(): void
    {
        DB::enableQueryLog();

        iterator_to_array((new CriteriaOrderRepository)->chunkByCursor(
            self::account(1),
            Projection::columns('id'),
            static fn (CriteriaOrder $o): int => $o->id,
            2,
        ), false);

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        self::assertGreaterThanOrEqual(2, count($log));
        self::assertStringContainsString('order by "criteria_orders"."id" asc limit 2', $log[0]['query']);
        self::assertStringContainsString('"criteria_orders"."id" > ?', $log[1]['query']);
        self::assertSame([1, 2], $log[1]['bindings']);
    }

    public function test_chunk_accepts_star_and_aliased_key_projections(): void
    {
        $repository = new CriteriaOrderRepository;
        $id = static fn (CriteriaOrder $o): int => $o->id;

        foreach (['*', 'criteria_orders.*', 'criteria_orders.id as id'] as $column) {
            $chunks = iterator_to_array($repository->chunkByCursor(self::account(2), Projection::columns($column), $id), false);
            self::assertSame([[4]], $chunks, $column);
        }
    }

    public function test_chunk_rejects_key_aliased_to_another_name(): void
    {
        $this->expectException(ProjectionMissingPrimaryKey::class);

        iterator_to_array((new CriteriaOrderRepository)->chunkByCursor(self::account(1), Projection::columns('id as key'), static fn (CriteriaOrder $o): int => 1), false);
    }

    /**
     * @return Closure(CriteriaOrderCriteria): mixed
     */
    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }
}
