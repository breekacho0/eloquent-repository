<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaBranch;
use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaGroup;
use Breekacho0\EloquentRepository\Support\QueryStateGuard;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderQuery;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\SoftCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;
use PHPUnit\Framework\TestCase;

final class CriteriaTest extends TestCase
{
    private Closure $restoreResolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restoreResolver = NoSqlModelConnection::install();
    }

    protected function tearDown(): void
    {
        ($this->restoreResolver)();

        parent::tearDown();
    }

    public function test_any_of_builds_id_and_grouped_account_or(): void
    {
        $outer = $this->query()->where('criteria_orders.id', 1);

        (new CriteriaOrderCriteria($outer))->anyOf(
            static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->accountId(2),
            static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->accountId(3),
        );

        self::assertSame(
            'select * from `criteria_orders` where `criteria_orders`.`id` = ? and ((`criteria_orders`.`account_id` = ?) or (`criteria_orders`.`account_id` = ?))',
            $outer->toSql(),
        );
        self::assertSame([1, 2, 3], $outer->getQuery()->getBindings());
    }

    public function test_empty_any_of_and_empty_branch_throw(): void
    {
        $outer = $this->query()->where('criteria_orders.id', 1);
        $sql = $outer->toSql();

        try {
            (new CriteriaOrderCriteria($outer))->anyOf();
            self::fail('Expected EmptyCriteriaGroup.');
        } catch (EmptyCriteriaGroup) {
            self::assertSame($sql, $outer->toSql());
        }

        try {
            (new CriteriaOrderCriteria($outer))->anyOf(
                static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->accountId(2),
                static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch,
            );
            self::fail('Expected EmptyCriteriaBranch.');
        } catch (EmptyCriteriaBranch $e) {
            self::assertStringContainsString('#1', $e->getMessage());
            self::assertSame($sql, $outer->toSql());
            self::assertSame([1], $outer->getQuery()->getBindings());
        }
    }

    public function test_criteria_cannot_change_non_where_state(): void
    {
        $operations = [
            'select' => static fn (CriteriaOrderQuery $b): mixed => $b->select('criteria_orders.id'),
            'orderBy' => static fn (CriteriaOrderQuery $b): mixed => $b->orderBy('criteria_orders.id'),
            'limit' => static fn (CriteriaOrderQuery $b): mixed => $b->limit(1),
            'distinct' => static fn (CriteriaOrderQuery $b): mixed => $b->distinct(),
            'groupBy' => static fn (CriteriaOrderQuery $b): mixed => $b->groupBy('criteria_orders.id'),
            'eagerLoad' => static fn (CriteriaOrderQuery $b): mixed => $b->with('paymentAttempts'),
            'join' => static fn (CriteriaOrderQuery $b): mixed => $b->join('payment_attempts', 'payment_attempts.order_id', '=', 'criteria_orders.id'),
            'from' => static fn (CriteriaOrderQuery $b): mixed => $b->from('payment_attempts'),
            'groupLimit' => static fn (CriteriaOrderQuery $b): mixed => $b->groupLimit(1, 'criteria_orders.account_id'),
            'lock' => static fn (CriteriaOrderQuery $b): mixed => $b->lockForUpdate(),
            'beforeQuery' => static fn (CriteriaOrderQuery $b): mixed => $b->beforeQuery(static fn (): null => null),
            'afterQuery' => static fn (CriteriaOrderQuery $b): mixed => $b->afterQuery(static fn (mixed $r): mixed => $r),
            'unionLimit' => static fn (CriteriaOrderQuery $b): mixed => $b->getQuery()->unionLimit = 1,
            'unionOffset' => static fn (CriteriaOrderQuery $b): mixed => $b->getQuery()->unionOffset = 1,
            'unionOrders' => static fn (CriteriaOrderQuery $b): mixed => $b->getQuery()->unionOrders = [['column' => 'id', 'direction' => 'asc']],
            'aggregate' => static fn (CriteriaOrderQuery $b): mixed => $b->getQuery()->aggregate = ['function' => 'count', 'columns' => ['*']],
            'binding_select' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'select'),
            'binding_join' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'join'),
            'binding_having' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'having'),
            'binding_groupBy' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'groupBy'),
            'binding_union' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'union'),
            'binding_unionOrder' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'unionOrder'),
            'orderByRaw_binding' => static fn (CriteriaOrderQuery $b): mixed => $b->orderByRaw('field(criteria_orders.id, ?)', [1]),
            'binding_order' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'order'),
        ];

        foreach ($operations as $name => $operation) {
            $outer = $this->query();
            $before = QueryStateGuard::snapshot($outer);
            $sql = $outer->toSql();

            try {
                (new CriteriaOrderCriteria($outer))->anyOf(
                    static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->accountId(2)->mutate($operation),
                );
                self::fail("Expected rejection for {$name}.");
            } catch (LogicException $e) {
                self::assertStringContainsString('non-WHERE', $e->getMessage(), $name);
            }

            self::assertEquals($before, QueryStateGuard::snapshot($outer), $name);
            self::assertSame([], $outer->getQuery()->wheres, $name);
            self::assertSame($sql, $outer->toSql(), $name);
        }
    }

    public function test_criteria_where_raw_with_bindings_is_allowed(): void
    {
        $outer = $this->query();

        (new CriteriaOrderCriteria($outer))->anyOf(
            static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->mutate(
                static fn (CriteriaOrderQuery $b): mixed => $b->whereRaw('criteria_orders.account_id = ?', [5]),
            ),
        );

        self::assertSame([5], $outer->getQuery()->getBindings());
    }

    public function test_criteria_cannot_change_global_scope_state(): void
    {
        $operations = [
            'withoutGlobalScopes' => static fn (CriteriaOrderQuery $b): mixed => $b->withoutGlobalScopes(),
            'withoutGlobalScope' => static fn (CriteriaOrderQuery $b): mixed => $b->withoutGlobalScope(SoftDeletingScope::class),
            'withGlobalScope' => static fn (CriteriaOrderQuery $b): mixed => $b->withGlobalScope('extra', static fn (Builder $q): mixed => $q->where('x', 1)),
            // @phpstan-ignore method.notFound (scope macros are resolved at runtime through the global scope)
            'withTrashed' => static fn (CriteriaOrderQuery $b): mixed => $b->withTrashed(),
            // @phpstan-ignore method.notFound (scope macros are resolved at runtime through the global scope)
            'onlyTrashed' => static fn (CriteriaOrderQuery $b): mixed => $b->onlyTrashed(),
        ];

        foreach ($operations as $name => $operation) {
            foreach (['direct', 'anyOf'] as $mode) {
                if ($mode === 'anyOf' && in_array($name, ['withoutGlobalScopes', 'withTrashed', 'onlyTrashed'], true)) {
                    continue; // In an anyOf branch (newModelQuery()) withoutGlobalScopes() is a harmless no-op when there are no scopes, while the SoftDeletes macros (withTrashed/onlyTrashed) do not exist and the call throws BadMethodCallException.
                }

                try {
                    (new SoftCriteriaOrderRepository)->matchingForTypeProof(
                        $mode === 'direct'
                            ? static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(2)->mutate($operation)
                            : static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->anyOf(
                                static fn (CriteriaOrderCriteria $branch): CriteriaOrderCriteria => $branch->accountId(2)->mutate($operation),
                            ),
                    );
                    self::fail("Expected rejection for {$name} ({$mode}).");
                } catch (LogicException $e) {
                    self::assertStringContainsString('non-WHERE', $e->getMessage(), "{$name} ({$mode})");
                }
            }
        }
    }

    public function test_matching_keeps_base_scope_and_repeated_calls_are_and(): void
    {
        $repository = new class extends CriteriaOrderRepository
        {
            /**
             * @return Builder<CriteriaOrder>
             */
            protected function baseQuery(): Builder
            {
                return parent::baseQuery()->where('criteria_orders.tenant_id', 7);
            }
        };

        $query = $repository->matchingForTypeProof(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c
                ->accountId(1)
                ->mutate(static fn (CriteriaOrderQuery $b): mixed => $b->orWhere('criteria_orders.account_id', 99))
                ->accountId(2),
        );

        self::assertSame(
            'select * from `criteria_orders` where `criteria_orders`.`tenant_id` = ? and (`criteria_orders`.`account_id` = ? or `criteria_orders`.`account_id` = ? and `criteria_orders`.`account_id` = ?)',
            $query->toSql(),
        );
        self::assertSame([7, 1, 99, 2], $query->getQuery()->getBindings());

        $empty = $repository->matchingForTypeProof(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->mutate(
                static fn (CriteriaOrderQuery $b): mixed => $b->whereIn('criteria_orders.id', [])->where('criteria_orders.flag', false),
            ),
        );

        self::assertSame(
            'select * from `criteria_orders` where `criteria_orders`.`tenant_id` = ? and (0 = 1 and `criteria_orders`.`flag` = ?)',
            $empty->toSql(),
        );
        self::assertSame([7, false], $empty->getQuery()->getBindings());
    }

    private function query(): CriteriaOrderQuery
    {
        $query = (new CriteriaOrder)->newModelQuery();
        self::assertInstanceOf(CriteriaOrderQuery::class, $query);

        return $query;
    }
}
