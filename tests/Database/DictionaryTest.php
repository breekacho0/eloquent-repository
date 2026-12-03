<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRelations;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Breekacho0\RelationPaths\RelationLoad;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DictionaryTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('dictionary_sqlite');

        self::createCriteriaOrdersTable();

        DB::table('criteria_orders')->insert([
            ['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a'],
            ['id' => 2, 'account_id' => 1, 'status' => 'paid', 'type' => 'a'],
            ['id' => 3, 'account_id' => 1, 'status' => 'new', 'type' => 'hidden'],
            ['id' => 4, 'account_id' => 2, 'status' => 'new', 'type' => 'a'],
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

    public function test_all_maps_and_sorts_within_scope(): void
    {
        $map = static fn (CriteriaOrder $order): string => $order->status.$order->id;

        self::assertSame(['new1', 'paid2', 'new3', 'new4'], (new CriteriaOrderRepository)->all(Projection::columns('id', 'status'), $map));
        self::assertSame(['new4', 'new3', 'paid2', 'new1'], (new CriteriaOrderRepository)->all(Projection::columns('id', 'status'), $map, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Desc)));
        self::assertSame(['new1', 'paid2', 'new4'], (new ScopedCriteriaOrderRepository)->all(Projection::columns('id', 'status'), $map, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)));
    }

    public function test_all_loads_relations_without_lazy_loading(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
        });
        DB::table('payment_attempts')->insert(['id' => 1, 'order_id' => 1]);
        $projection = Projection::columns('id')->with(RelationLoad::of(CriteriaOrderRelations::paymentAttempts())->columns('id', 'order_id'));

        $counts = (new CriteriaOrderRepository)->all($projection, static fn (CriteriaOrder $o): int => $o->paymentAttempts->count(), static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc));

        self::assertSame([1, 0, 0, 0], $counts);
    }

    public function test_all_loads_a_segment_passed_directly(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
        });
        DB::table('payment_attempts')->insert([['id' => 1, 'order_id' => 1], ['id' => 2, 'order_id' => 1]]);
        $projection = Projection::columns('id')->with(CriteriaOrderRelations::paymentAttempts());

        $counts = (new CriteriaOrderRepository)->all($projection, static fn (CriteriaOrder $o): int => $o->paymentAttempts->count(), static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc));

        self::assertSame([2, 0, 0, 0], $counts);
    }
}
