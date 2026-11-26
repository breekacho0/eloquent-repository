<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Exceptions\NonFillableColumns;
use Breekacho0\EloquentRepository\Exceptions\ProjectionMissingPrimaryKey;
use Breekacho0\EloquentRepository\Exceptions\WriteEscapesScope;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\AltConnectionCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\SoftCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class InstanceTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('instance_sqlite');

        self::createTable();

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

    private static function createTable(?string $connection = null): void
    {
        self::createCriteriaOrdersTable($connection, static function (Blueprint $table): void {
            $table->integer('attempts')->default(0);
            $table->timestamp('deleted_at')->nullable();
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function column(string $name): array
    {
        return DB::table('criteria_orders')->orderBy('id')->pluck($name)->all();
    }

    public function test_create_persists_model_passes_it_to_callback_and_commits(): void
    {
        $seen = null;

        $order = (new CriteriaOrderRepository)->create(['account_id' => 7, 'status' => 'fresh', 'type' => 'a'], function (CriteriaOrder $model) use (&$seen): void {
            $seen = $model->id;
        });

        self::assertInstanceOf(CriteriaOrder::class, $order);
        self::assertSame(5, $order->id);
        self::assertSame(5, $seen);
        self::assertSame(['new', 'paid', 'new', 'new', 'fresh'], self::column('status'));
    }

    public function test_create_callback_false_rolls_back_and_returns_null(): void
    {
        $order = (new CriteriaOrderRepository)->create(['account_id' => 7, 'status' => 'fresh', 'type' => 'a'], static fn (CriteriaOrder $m): bool => false);

        self::assertNull($order);
        self::assertSame([1, 2, 3, 4], self::column('id'));
    }

    public function test_callback_exception_rolls_back_and_propagates(): void
    {
        $repository = new CriteriaOrderRepository;
        $boom = static function (CriteriaOrder $m): never {
            throw new RuntimeException('boom');
        };
        $calls = [
            fn () => $repository->create(['account_id' => 7, 'status' => 'fresh', 'type' => 'a'], $boom),
            fn () => $repository->update(1, ['status' => 'done'], $boom),
            fn () => $repository->delete(1, $boom),
            fn () => $repository->forceDelete(1, $boom),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Exception expected.');
            } catch (RuntimeException) {
                self::assertSame([1, 2, 3, 4], self::column('id'));
                self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
                self::assertSame(0, DB::transactionLevel());
            }
        }
    }

    public function test_non_fillable_attributes_throw_before_any_sql(): void
    {
        $repository = new CriteriaOrderRepository;
        $calls = [
            fn () => $repository->create(['status' => 'x', 'id' => 99]),
            fn () => $repository->update(1, ['status' => 'x', 'id' => 99]),
            fn () => $repository->update(1, ['deleted_at' => null]),
        ];

        foreach ($calls as $call) {
            DB::enableQueryLog();

            try {
                $call();
                self::fail('Non-fillable column must throw.');
            } catch (NonFillableColumns) {
                self::assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        self::assertSame([1, 2, 3, 4], self::column('id'));
    }

    public function test_find_returns_projected_model_through_scope(): void
    {
        $order = (new CriteriaOrderRepository)->find(2, Projection::columns('id', 'status'));

        self::assertInstanceOf(CriteriaOrder::class, $order);
        self::assertSame('paid', $order->status);
        self::assertArrayNotHasKey('type', $order->getAttributes());
        self::assertNull((new CriteriaOrderRepository)->find(99, Projection::all()));
        self::assertNull((new ScopedCriteriaOrderRepository)->find(3, Projection::all()));
        self::assertSame(1, (new ScopedCriteriaOrderRepository)->find(1, Projection::all())?->id);
    }

    public function test_find_requires_primary_key_in_restricted_projection_before_sql(): void
    {
        DB::enableQueryLog();

        try {
            (new CriteriaOrderRepository)->find(1, Projection::columns('status'));
            self::fail('Missing key must throw.');
        } catch (ProjectionMissingPrimaryKey) {
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame(1, (new CriteriaOrderRepository)->find(1, Projection::columns('criteria_orders.*'))?->id);
    }

    public function test_update_changes_the_record_and_runs_callback(): void
    {
        $seen = null;

        $updated = (new CriteriaOrderRepository)->update(1, ['status' => 'done'], function (CriteriaOrder $m) use (&$seen): void {
            $seen = $m->status;
        });

        self::assertTrue($updated);
        self::assertSame('done', $seen);
        self::assertSame(['done', 'paid', 'new', 'new'], self::column('status'));
        self::assertFalse((new CriteriaOrderRepository)->update(99, ['status' => 'done']));
    }

    public function test_update_callback_false_keeps_old_values(): void
    {
        $updated = (new CriteriaOrderRepository)->update(1, ['status' => 'done'], static fn (CriteriaOrder $m): bool => false);

        self::assertFalse($updated);
        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
    }

    public function test_delete_removes_the_record_and_callback_false_keeps_it(): void
    {
        $repository = new CriteriaOrderRepository;

        self::assertFalse($repository->delete(1, static fn (CriteriaOrder $m): bool => false));
        self::assertSame([1, 2, 3, 4], self::column('id'));

        $seen = null;
        self::assertTrue($repository->delete(1, function (CriteriaOrder $m) use (&$seen): void {
            $seen = $m->id;
        }));
        self::assertSame(1, $seen);
        self::assertSame([2, 3, 4], self::column('id'));
        self::assertFalse($repository->delete(99));
    }

    public function test_force_delete_removes_the_record_and_callback_false_keeps_it(): void
    {
        $repository = new CriteriaOrderRepository;

        self::assertFalse($repository->forceDelete(1, static fn (CriteriaOrder $m): bool => false));
        self::assertSame([1, 2, 3, 4], self::column('id'));

        self::assertTrue($repository->forceDelete(1));
        self::assertSame([2, 3, 4], self::column('id'));
        self::assertFalse($repository->forceDelete(99));
    }

    public function test_scope_makes_foreign_records_not_found_for_every_operation(): void
    {
        $repository = new ScopedCriteriaOrderRepository;

        self::assertFalse($repository->update(3, ['status' => 'done']));
        self::assertFalse($repository->delete(3));
        self::assertFalse($repository->forceDelete(3));
        self::assertSame([1, 2, 3, 4], self::column('id'));
        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));

        self::assertTrue($repository->update(1, ['status' => 'done']));
        self::assertTrue($repository->delete(2));
        self::assertTrue($repository->forceDelete(4));
        self::assertSame([1, 3], self::column('id'));
    }

    public function test_force_delete_finds_soft_deleted_records(): void
    {
        DB::table('criteria_orders')->whereIn('id', [1, 3])->update(['deleted_at' => '2020-01-01 00:00:00']);
        $repository = new SoftCriteriaOrderRepository;

        self::assertTrue($repository->forceDelete(1));
        self::assertSame([2, 3, 4], self::column('id'));
    }

    public function test_delete_is_soft_and_force_delete_is_permanent_for_soft_deleting_models(): void
    {
        $repository = new SoftCriteriaOrderRepository;

        self::assertTrue($repository->delete(1));
        self::assertSame([1, 2, 3, 4], self::column('id'));
        self::assertNotNull(self::column('deleted_at')[0]);
        self::assertNull($repository->find(1, Projection::all()));
        self::assertFalse($repository->delete(1));
        self::assertFalse($repository->update(1, ['status' => 'x']));

        self::assertTrue($repository->forceDelete(1));
        self::assertSame([2, 3, 4], self::column('id'));

        self::assertTrue($repository->forceDelete(2));
        self::assertSame([3, 4], self::column('id'));
    }

    public function test_transaction_runs_on_the_model_connection(): void
    {
        $alt = AltConnectionCriteriaOrderRepository::CONNECTION;
        $this->useInMemorySqlite($alt, false);
        self::createTable($alt);
        $conn = DB::connection($alt);
        $conn->table('criteria_orders')->insert(['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a']);
        $repository = new AltConnectionCriteriaOrderRepository;
        $reject = static fn (CriteriaOrder $m): bool => false;

        self::assertNull($repository->create(['account_id' => 1, 'status' => 'x', 'type' => 'a'], $reject));
        self::assertFalse($repository->update(1, ['status' => 'x'], $reject));
        self::assertFalse($repository->delete(1, $reject));
        self::assertFalse($repository->forceDelete(1, $reject));
        self::assertSame(['new'], $conn->table('criteria_orders')->pluck('status')->all());
        self::assertSame(0, $conn->transactionLevel());
        self::assertSame(0, DB::connection('instance_sqlite')->transactionLevel());

        self::assertTrue($repository->create(['account_id' => 1, 'status' => 'x', 'type' => 'a'])->exists ?? false);
        self::assertSame(['new', 'x'], $conn->table('criteria_orders')->pluck('status')->all());
        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
    }

    public function test_writes_that_leave_the_scope_roll_back_and_throw(): void
    {
        $repository = new ScopedCriteriaOrderRepository;
        $calls = [
            fn () => $repository->create(['account_id' => 1, 'status' => 'x', 'type' => 'hidden']),
            fn () => $repository->update(1, ['type' => 'hidden']),
        ];
        $called = false;

        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Scope escape must throw.');
            } catch (WriteEscapesScope) {
                self::assertSame([1, 2, 3, 4], self::column('id'));
                self::assertSame(['a', 'a', 'hidden', 'a'], self::column('type'));
                self::assertSame(0, DB::transactionLevel());
            }
        }

        try {
            $repository->update(1, ['type' => 'hidden'], function () use (&$called): void {
                $called = true;
            });
        } catch (WriteEscapesScope) {
        }

        self::assertFalse($called);

        self::assertTrue($repository->create(['account_id' => 1, 'status' => 'x', 'type' => 'a'])->exists ?? false);
        self::assertTrue($repository->update(1, ['type' => 'b']));
    }

    public function test_cancelled_model_events_roll_back_without_callback(): void
    {
        $called = false;
        $callback = function () use (&$called): void {
            $called = true;
        };
        $repository = new CriteriaOrderRepository;

        CriteriaOrder::saving(static fn (): bool => false);
        CriteriaOrder::deleting(static fn (): bool => false);

        try {
            self::assertNull($repository->create(['account_id' => 1, 'status' => 'x', 'type' => 'a'], $callback));
            self::assertFalse($repository->update(1, ['status' => 'x'], $callback));
            self::assertFalse($repository->delete(1, $callback));
            self::assertFalse($repository->forceDelete(1, $callback));
        } finally {
            CriteriaOrder::flushEventListeners();
        }

        self::assertFalse($called);
        self::assertSame(0, DB::transactionLevel());
        self::assertSame([1, 2, 3, 4], self::column('id'));
        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
    }
}
