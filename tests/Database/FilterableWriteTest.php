<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaForWrite;
use Breekacho0\EloquentRepository\Exceptions\NonFillableColumns;
use Breekacho0\EloquentRepository\Exceptions\NonIncrementableColumn;
use Breekacho0\EloquentRepository\Exceptions\WriteEscapesScope;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\AltConnectionCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\GlobalScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\SoftCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\TrashedScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class FilterableWriteTest extends TestCase
{
    use InMemorySqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useInMemorySqlite('filterable_write');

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
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    private static function createTable(?string $connection = null): void
    {
        self::createCriteriaOrdersTable($connection, static function (Blueprint $table): void {
            $table->integer('attempts')->default(0);
            $table->integer('views')->default(0);
            $table->timestamp('deleted_at')->nullable();
        });
    }

    public function test_transaction_runs_on_the_query_connection(): void
    {
        $this->useInMemorySqlite(AltConnectionCriteriaOrderRepository::CONNECTION, false);
        self::createTable(AltConnectionCriteriaOrderRepository::CONNECTION);
        $alt = DB::connection(AltConnectionCriteriaOrderRepository::CONNECTION);
        $alt->table('criteria_orders')->insert(['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a']);
        $repository = new AltConnectionCriteriaOrderRepository;

        self::assertFalse($repository->updateFor(self::account(1), ['status' => 'done'], static fn (int $n): bool => false));
        self::assertSame('new', $alt->table('criteria_orders')->value('status'));
        self::assertSame(0, DB::connection('filterable_write')->transactionLevel());
        self::assertSame(0, $alt->transactionLevel());

        self::assertSame(1, $repository->updateFor(self::account(1), ['status' => 'done']));
        self::assertSame('done', $alt->table('criteria_orders')->value('status'));
    }

    public function test_unguarded_model_does_not_make_columns_fillable(): void
    {
        Model::unguarded(function (): void {
            $this->expectException(NonFillableColumns::class);

            (new CriteriaOrderRepository)->updateFor(self::account(1), ['id' => 99]);
        });
    }

    public function test_update_changes_only_criteria_rows(): void
    {
        self::assertSame(3, (new CriteriaOrderRepository)->updateFor(self::account(1), ['status' => 'done']));

        self::assertSame(['done', 'done', 'done', 'new'], self::column('status'));
    }

    public function test_scope_limits_every_write(): void
    {
        $repository = new ScopedCriteriaOrderRepository;

        self::assertSame(2, $repository->updateFor(self::account(1), ['status' => 'done']));
        self::assertSame(['done', 'done', 'new', 'new'], self::column('status'));

        self::assertSame(2, $repository->incrementFor(self::account(1), 'attempts', 3, ['status' => 'x']));
        self::assertSame([3, 3, 0, 0], self::column('attempts'));

        self::assertSame(2, $repository->decrementFor(self::account(1), 'attempts', 1));
        self::assertSame([2, 2, 0, 0], self::column('attempts'));

        self::assertSame(2, $repository->deleteFor(self::account(1)));
        self::assertSame([3, 4], self::column('id'));
    }

    public function test_or_where_cannot_escape_scope(): void
    {
        $affected = (new ScopedCriteriaOrderRepository)->updateFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->mutate(
                static fn ($b) => $b->where('criteria_orders.account_id', 2)->orWhere('criteria_orders.account_id', 1),
            ),
            ['status' => 'done'],
        );

        self::assertSame(3, $affected);
        self::assertSame(['done', 'done', 'new', 'done'], self::column('status'));
    }

    public function test_increment_and_decrement_apply_step_and_extra(): void
    {
        $repository = new CriteriaOrderRepository;

        self::assertSame(1, $repository->incrementFor(self::account(2), 'attempts', 5, ['status' => 'retry']));
        self::assertSame(1, $repository->decrementFor(self::account(2), 'attempts', 2));
        self::assertSame([0, 0, 0, 3], self::column('attempts'));
        self::assertSame('retry', self::column('status')[3]);

        self::assertSame(1, $repository->incrementFor(self::account(2), 'views', 4));
        self::assertSame(1, $repository->decrementFor(self::account(2), 'views', 1));
        /** @var int|string $views */
        $views = DB::table('criteria_orders')->where('id', 4)->value('views');
        self::assertSame(3, (int) $views);
    }

    public function test_step_must_be_positive_and_issues_no_sql(): void
    {
        foreach (['incrementFor', 'decrementFor'] as $method) {
            DB::enableQueryLog();

            try {
                (new CriteriaOrderRepository)->{$method}(self::account(1), 'attempts', 0);
                self::fail($method);
            } catch (InvalidArgumentException) {
                self::assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_empty_criteria_throws_before_any_sql(): void
    {
        $repository = new ScopedCriteriaOrderRepository;
        $empty = static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c;
        $calls = [
            fn () => $repository->updateFor($empty, ['status' => 'x']),
            fn () => $repository->incrementFor($empty, 'attempts'),
            fn () => $repository->decrementFor($empty, 'attempts'),
            fn () => $repository->deleteFor($empty),
        ];

        foreach ($calls as $call) {
            DB::enableQueryLog();

            try {
                $call();
                self::fail('Empty criteria must throw.');
            } catch (EmptyCriteriaForWrite) {
                self::assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
    }

    public function test_non_fillable_keys_and_empty_values_throw_before_any_sql(): void
    {
        $repository = new CriteriaOrderRepository;
        $calls = [
            [NonFillableColumns::class, fn () => $repository->updateFor(self::account(1), ['status' => 'x', 'id' => 99])],
            [NonFillableColumns::class, fn () => $repository->incrementFor(self::account(1), 'attempts', 1, ['bogus' => 1])],
            [NonFillableColumns::class, fn () => $repository->incrementFor(self::account(1), 'attempts', 1, ['views' => 1])],
            [NonFillableColumns::class, fn () => $repository->decrementFor(self::account(1), 'attempts', 1, ['bogus' => 1])],
            [InvalidArgumentException::class, fn () => $repository->updateFor(self::account(1), [])],
        ];

        foreach ($calls as [$expected, $call]) {
            DB::enableQueryLog();

            try {
                $call();
                self::fail($expected.' expected.');
            } catch (NonFillableColumns|InvalidArgumentException $e) {
                self::assertInstanceOf($expected, $e);
                self::assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_non_incrementable_column_throws_before_any_sql(): void
    {
        $repository = new CriteriaOrderRepository;
        $calls = [
            fn () => $repository->incrementFor(self::account(1), 'status'),
            fn () => $repository->incrementFor(self::account(1), 'id'),
            fn () => $repository->decrementFor(self::account(1), 'status'),
            fn () => $repository->decrementFor(self::account(1), 'bogus'),
        ];

        foreach ($calls as $call) {
            DB::enableQueryLog();

            try {
                $call();
                self::fail('Non-incrementable column must throw.');
            } catch (NonIncrementableColumn) {
                self::assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_callback_receives_affected_count_and_commits_by_default(): void
    {
        $seen = [];
        $repository = new CriteriaOrderRepository;

        $affected = $repository->updateFor(self::account(1), ['status' => 'done'], function (int $n) use (&$seen): void {
            $seen[] = $n;
        });
        $repository->incrementFor(self::account(2), 'attempts', 1, [], function (int $n) use (&$seen): bool {
            $seen[] = $n;

            return true;
        });
        $repository->deleteFor(self::account(2), function (int $n) use (&$seen): void {
            $seen[] = $n;
        });

        self::assertSame(3, $affected);
        self::assertSame([3, 1, 1], $seen);
        self::assertSame([1, 2, 3], self::column('id'));
    }

    public function test_callback_false_rolls_back_every_write(): void
    {
        $repository = new CriteriaOrderRepository;
        $reject = static fn (int $n): bool => false;
        $results = [
            $repository->updateFor(self::account(1), ['status' => 'done'], $reject),
            $repository->incrementFor(self::account(1), 'attempts', 1, ['status' => 'done'], $reject),
            $repository->decrementFor(self::account(1), 'attempts', 1, ['status' => 'done'], $reject),
            $repository->deleteFor(self::account(1), $reject),
        ];

        self::assertSame([false, false, false, false], $results);
        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
        self::assertSame([0, 0, 0, 0], self::column('attempts'));
        self::assertSame([1, 2, 3, 4], self::column('id'));
    }

    public function test_callback_exception_rolls_back_and_propagates(): void
    {
        try {
            (new CriteriaOrderRepository)->updateFor(self::account(1), ['status' => 'done'], static function (int $n): never {
                throw new RuntimeException('boom');
            });
            self::fail('Exception expected.');
        } catch (RuntimeException) {
            self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
        }
    }

    public function test_delete_is_soft_for_soft_deleting_models_and_skips_trashed(): void
    {
        DB::table('criteria_orders')->where('id', 2)->update(['deleted_at' => '2020-01-01 00:00:00']);

        self::assertSame(2, (new SoftCriteriaOrderRepository)->deleteFor(self::account(1)));

        self::assertSame([1, 2, 3, 4], self::column('id'));
        $deleted = self::column('deleted_at');
        self::assertNotNull($deleted[0]);
        self::assertSame('2020-01-01 00:00:00', $deleted[1]);
        self::assertNotNull($deleted[2]);
        self::assertNull($deleted[3]);
    }

    public function test_writes_that_leave_the_scope_roll_back_and_throw(): void
    {
        $repository = new ScopedCriteriaOrderRepository;
        $calls = [
            fn () => $repository->updateFor(self::account(1), ['type' => 'hidden']),
            fn () => $repository->incrementFor(self::account(1), 'attempts', 1, ['type' => 'hidden']),
            fn () => $repository->decrementFor(self::account(1), 'attempts', 1, ['type' => 'hidden']),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Scope escape must throw.');
            } catch (WriteEscapesScope) {
                self::assertSame(['a', 'a', 'hidden', 'a'], self::column('type'));
                self::assertSame([0, 0, 0, 0], self::column('attempts'));
                self::assertSame(0, DB::transactionLevel());
            }
        }

        self::assertSame(2, $repository->updateFor(self::account(1), ['type' => 'b']));
        self::assertSame(0, $repository->updateFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(99), ['type' => 'b']));
    }

    public function test_scoped_update_uses_literal_integer_keys_without_per_key_placeholders(): void
    {
        DB::table('criteria_orders')->insert(array_map(
            static fn (int $i): array => ['account_id' => 5, 'status' => 'new', 'type' => 'a'],
            range(1, 60),
        ));
        DB::enableQueryLog();

        try {
            $affected = (new ScopedCriteriaOrderRepository)->updateFor(self::account(5), ['status' => 'done']);
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame(60, $affected);
        $updates = array_values(array_filter($log, static fn (array $q): bool => str_starts_with($q['query'], 'update')));
        self::assertCount(1, $updates);
        self::assertLessThanOrEqual(4, count($updates[0]['bindings']));
        self::assertStringContainsString('in (', $updates[0]['query']);
        self::assertStringNotContainsString('in (?', $updates[0]['query']);
    }

    public function test_global_scope_added_in_base_query_is_detected_as_scope(): void
    {
        $repository = new GlobalScopedCriteriaOrderRepository;

        try {
            $repository->updateFor(self::account(1), ['type' => 'hidden']);
            self::fail('Scope escape must throw.');
        } catch (WriteEscapesScope) {
            self::assertSame(['a', 'a', 'hidden', 'a'], self::column('type'));
            self::assertSame(0, DB::transactionLevel());
        }

        self::assertSame(2, $repository->updateFor(self::account(1), ['status' => 'done']));
        self::assertSame(['done', 'done', 'new', 'new'], self::column('status'));
    }

    public function test_removed_soft_delete_scope_replaced_by_where_is_still_detected_as_scope(): void
    {
        $repository = new TrashedScopedCriteriaOrderRepository;

        foreach ([
            fn () => $repository->updateFor(self::account(1), ['type' => 'hidden']),
            fn () => $repository->incrementFor(self::account(1), 'attempts', 1, ['type' => 'hidden']),
        ] as $call) {
            try {
                $call();
                self::fail('Scope escape must throw.');
            } catch (WriteEscapesScope) {
                self::assertSame(['a', 'a', 'hidden', 'a'], self::column('type'));
                self::assertSame([0, 0, 0, 0], self::column('attempts'));
                self::assertSame(0, DB::transactionLevel());
            }
        }

        self::assertSame(2, $repository->updateFor(self::account(1), ['status' => 'done']));
        self::assertSame(['done', 'done', 'new', 'new'], self::column('status'));
    }

    public function test_scoped_update_targets_scope_and_captured_keys_without_criteria(): void
    {
        DB::enableQueryLog();

        try {
            (new ScopedCriteriaOrderRepository)->updateFor(self::account(1), ['status' => 'done']);
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $updates = array_values(array_filter($log, static fn (array $q): bool => str_starts_with($q['query'], 'update')));
        self::assertCount(1, $updates);
        self::assertStringContainsString('"criteria_orders"."type" != ?', $updates[0]['query']);
        self::assertStringNotContainsString('account_id', $updates[0]['query']);
        self::assertSame(['done', 'done', 'new', 'new'], self::column('status'));
    }

    public function test_unscoped_writes_capture_keys_and_target_them_without_criteria(): void
    {
        $repository = new CriteriaOrderRepository;
        DB::enableQueryLog();

        try {
            $updated = $repository->updateFor(self::account(1), ['status' => 'done']);
            $deleted = $repository->deleteFor(self::account(2));
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame([3, 1], [$updated, $deleted]);
        $writes = array_values(array_filter($log, static fn (array $q): bool => ! str_starts_with($q['query'], 'select')));
        self::assertCount(2, $writes);
        self::assertStringStartsWith('update', $writes[0]['query']);
        self::assertStringStartsWith('delete', $writes[1]['query']);

        foreach ($writes as $write) {
            self::assertStringNotContainsString('account_id', $write['query']);
            self::assertStringContainsString('"criteria_orders"."id" in (', $write['query']);
        }

        self::assertSame(['done', 'done', 'done'], self::column('status'));
    }

    public function test_empty_captured_key_set_issues_no_write_statement_and_reports_zero(): void
    {
        $repository = new ScopedCriteriaOrderRepository;
        $none = self::account(99);
        $seen = [];
        $callback = static function (int $n) use (&$seen): void {
            $seen[] = $n;
        };
        DB::enableQueryLog();

        try {
            $results = [
                $repository->updateFor($none, ['status' => 'done'], $callback),
                $repository->incrementFor($none, 'attempts', 1, [], $callback),
                $repository->decrementFor($none, 'attempts', 1, [], $callback),
                $repository->deleteFor($none, $callback),
                (new CriteriaOrderRepository)->updateFor($none, ['status' => 'done'], $callback),
            ];
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame([0, 0, 0, 0, 0], $results);
        self::assertSame([0, 0, 0, 0, 0], $seen);
        self::assertCount(5, $log);
        self::assertSame([], array_filter($log, static fn (array $q): bool => ! str_starts_with($q['query'], 'select')));
    }

    public function test_nested_write_rolls_back_to_savepoint_and_keeps_outer_transaction(): void
    {
        DB::beginTransaction();

        try {
            self::assertFalse((new CriteriaOrderRepository)->updateFor(self::account(1), ['status' => 'done'], static fn (int $n): bool => false));
            self::assertSame(1, DB::transactionLevel());
            self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));

            self::assertSame(1, (new CriteriaOrderRepository)->updateFor(self::account(2), ['status' => 'done']));
            self::assertSame(1, DB::transactionLevel());
        } finally {
            DB::rollBack();
        }

        self::assertSame(['new', 'paid', 'new', 'new'], self::column('status'));
    }

    /**
     * @return Closure(CriteriaOrderCriteria): mixed
     */
    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function column(string $name): array
    {
        return DB::table('criteria_orders')->orderBy('id')->pluck($name)->all();
    }
}
