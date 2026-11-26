<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Sorting;
use Breekacho0\EloquentRepository\Support\QueryStateGuard;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderQuery;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\SoftCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every public method of every sorting class must change only ORDER BY; Repository applies
 * the sorting under QueryStateGuard. A new public method without an entry in the argument map fails the test.
 */
final class SortingOrderOnlyCoverageTest extends TestCase
{
    /** Methods that are not sorting: the fixture's test escape hatch. */
    private const array EXCLUDED = ['mutate'];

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

    /**
     * To cover a new sorting class, add it here: the class, a Builder factory and arguments for each
     * public method.
     *
     * @return array<string, array{class-string<Sorting<*>>, Closure(): Builder<*>, array<string, list<mixed>>}>
     */
    public static function sortingClasses(): array
    {
        return [
            'CriteriaOrderSorting' => [
                CriteriaOrderSorting::class,
                static fn (): Builder => (new CriteriaOrder)->newModelQuery(),
                ['id' => [Direction::Desc]],
            ],
        ];
    }

    /**
     * @param  class-string<Sorting<*>>  $class
     * @param  Closure(): Builder<*>  $makeBuilder
     * @param  array<string, list<mixed>>  $arguments
     */
    #[DataProvider('sortingClasses')]
    public function test_every_public_method_changes_only_orders(string $class, Closure $makeBuilder, array $arguments): void
    {
        self::assertSame([], array_values(array_diff(self::publicMethods($class), array_keys($arguments))), "Uncovered public methods of {$class}.");
        self::assertSame([], array_values(array_diff(array_keys($arguments), self::publicMethods($class))), "Stale argument map keys for {$class}.");

        foreach (self::publicMethods($class) as $method) {
            $builder = $makeBuilder();
            $before = QueryStateGuard::snapshot($builder);

            (new $class($builder))->{$method}(...$arguments[$method]);

            QueryStateGuard::assertOnlyOrdersChanged($before, $builder);
            self::assertNotEmpty(QueryStateGuard::snapshot($builder)['orders'], "{$class}::{$method}() added no ORDER BY.");
        }
    }

    public function test_sorting_changing_non_order_state_is_rejected_before_sql(): void
    {
        $operations = [
            'where' => static fn (CriteriaOrderQuery $b): mixed => $b->where('criteria_orders.status', 'new'),
            'join' => static fn (CriteriaOrderQuery $b): mixed => $b->join('payment_attempts', 'payment_attempts.order_id', '=', 'criteria_orders.id'),
            'select' => static fn (CriteriaOrderQuery $b): mixed => $b->select('criteria_orders.id'),
            'limit' => static fn (CriteriaOrderQuery $b): mixed => $b->limit(1),
            'binding_select' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'select'),
            'binding_join' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'join'),
            'binding_having' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'having'),
            'binding_groupBy' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'groupBy'),
            'binding_union' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'union'),
            'binding_unionOrder' => static fn (CriteriaOrderQuery $b): mixed => $b->addBinding(1, 'unionOrder'),
            'eagerLoad' => static fn (CriteriaOrderQuery $b): mixed => $b->with('paymentAttempts'),
        ];

        foreach ($operations as $name => $operation) {
            try {
                (new CriteriaOrderRepository)->matchingFor(
                    static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
                    Projection::all(),
                    static fn (CriteriaOrder $o): int => $o->id,
                    static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)->mutate($operation),
                );
                self::fail("Expected rejection for {$name}.");
            } catch (LogicException $e) {
                self::assertStringStartsWith('Sorting changed non-ORDER query state', $e->getMessage(), $name);
            }
        }
    }

    public function test_sorting_order_by_raw_with_bindings_is_allowed(): void
    {
        $builder = (new CriteriaOrder)->newModelQuery();
        $before = QueryStateGuard::snapshot($builder);

        (new CriteriaOrderSorting($builder))->mutate(
            static fn (CriteriaOrderQuery $b): mixed => $b->orderByRaw('field(status, ?, ?)', ['a', 'b']),
        );

        QueryStateGuard::assertOnlyOrdersChanged($before, $builder);
        self::assertSame(['a', 'b'], $builder->getQuery()->getBindings());
    }

    public function test_sorting_cannot_change_global_scope_state(): void
    {
        $operations = [
            'withoutGlobalScopes' => static fn (CriteriaOrderQuery $b): mixed => $b->withoutGlobalScopes(),
            'withoutGlobalScope' => static fn (CriteriaOrderQuery $b): mixed => $b->withoutGlobalScope(SoftDeletingScope::class),
            'withGlobalScope' => static fn (CriteriaOrderQuery $b): mixed => $b->withGlobalScope('extra', static fn (Builder $q): mixed => $q->where('x', 1)),
            // @phpstan-ignore method.notFound (scope macros are resolved at runtime through the global scope)
            'withTrashed' => static fn (CriteriaOrderQuery $b): mixed => $b->withTrashed(),
            // @phpstan-ignore method.notFound (scope macros are resolved at runtime through the global scope)
            'onlyTrashed' => static fn (CriteriaOrderQuery $b): mixed => $b->onlyTrashed(),
            'unionOrders' => static fn (CriteriaOrderQuery $b): mixed => $b->getQuery()->unionOrders = [['column' => 'id', 'direction' => 'asc']],
        ];

        foreach ($operations as $name => $operation) {
            try {
                (new SoftCriteriaOrderRepository)->matchingFor(
                    static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
                    Projection::all(),
                    static fn (CriteriaOrder $o): int => $o->id,
                    static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)->mutate($operation),
                );
                self::fail("Expected rejection for {$name}.");
            } catch (LogicException $e) {
                self::assertStringStartsWith('Sorting changed non-ORDER query state', $e->getMessage(), $name);
            }
        }
    }

    public function test_order_bindings_are_allowed(): void
    {
        /** @var list<array{query: string, bindings: array<array-key, mixed>, time: float|int}> $queries */
        $queries = (new CriteriaOrder)->getConnection()->pretend(static fn () => (new CriteriaOrderRepository)->matchingFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
            Projection::columns('id'),
            static fn (CriteriaOrder $o): int => $o->id,
            static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->mutate(static fn (CriteriaOrderQuery $b): mixed => $b->orderByRaw('field(`criteria_orders`.`id`, ?)', [3]))->id(Direction::Desc),
        ));

        self::assertCount(1, $queries);
        self::assertSame(
            'select `id` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) order by field(`criteria_orders`.`id`, 3), `criteria_orders`.`id` desc',
            $queries[0]['query'],
        );
    }

    /**
     * @param  class-string  $class
     * @return list<string>
     */
    private static function publicMethods(string $class): array
    {
        $names = [];

        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()
                || $method->isStatic()
                || $method->getDeclaringClass()->getName() === Sorting::class
                || in_array($method->getName(), self::EXCLUDED, true)) {
                continue;
            }

            $names[] = $method->getName();
        }

        return $names;
    }
}
