<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Criteria;
use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Sorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

enum HelperStatus: string
{
    case Paid = 'paid';
}

final class CriteriaSortingHelpersTest extends TestCase
{
    /** @var \Closure(): void */
    private \Closure $restoreResolver;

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

    public function test_where_qualifies_column_and_two_argument_form_is_equality(): void
    {
        $query = $this->query();
        $this->criteria($query)->apply(static fn (object $c) => $c->callWhere('status', 'new'));

        self::assertSame('select * from `criteria_orders` where `criteria_orders`.`status` = ?', $query->toSql());
        self::assertSame(['new'], $query->getQuery()->getBindings());
    }

    public function test_where_accepts_explicit_operator(): void
    {
        $query = $this->query();
        $criteria = $this->criteria($query);
        $criteria->apply(static fn (object $c) => $c->callWhere('number', 'like', 'a%'));

        self::assertSame('select * from `criteria_orders` where `criteria_orders`.`number` like ?', $query->toSql());
        self::assertSame(['a%'], $query->getQuery()->getBindings());
    }

    public function test_where_with_null_follows_laravel_is_null_semantics(): void
    {
        $cases = [
            ['x', null, 'is null'],
            ['x', '=', 'is null'],
            ['x', '!=', 'is not null'],
        ];

        foreach ($cases as $case) {
            $query = $this->query();
            $args = $case[0] === 'x' && $case[1] === null ? ['x', null] : ['x', $case[1], null];
            $this->criteria($query)->apply(static fn (object $c) => $c->callWhere(...$args));

            self::assertSame('select * from `criteria_orders` where `criteria_orders`.`x` '.$case[2], $query->toSql());
            self::assertSame([], $query->getQuery()->getBindings());
        }
    }

    public function test_where_and_where_in_bind_backed_enum_value(): void
    {
        $query = $this->query();
        $criteria = $this->criteria($query);
        $criteria->apply(static fn (object $c) => $c->callWhere('status', HelperStatus::Paid));
        $criteria->apply(static fn (object $c) => $c->callWhereIn('type', [HelperStatus::Paid, 'x']));

        self::assertSame(
            'select * from `criteria_orders` where `criteria_orders`.`status` = ? and `criteria_orders`.`type` in (?, ?)',
            $query->toSql(),
        );
        self::assertSame(['paid', 'paid', 'x'], $query->getQuery()->getBindings());
    }

    public function test_if_set_skips_null_but_applies_falsy_values(): void
    {
        foreach ([0, '', false] as $value) {
            $query = $this->query();
            $this->criteria($query)->apply(static fn (object $c) => $c->callIfSet($value));

            self::assertSame('select * from `criteria_orders` where `criteria_orders`.`flag` = ?', $query->toSql());
            self::assertSame([$value], $query->getQuery()->getBindings());
        }

        $query = $this->query();
        $this->criteria($query)->apply(static fn (object $c) => $c->callIfSet(null));

        self::assertSame('select * from `criteria_orders`', $query->toSql());
    }

    public function test_sorting_by_orders_by_qualified_column_with_direction(): void
    {
        $query = $this->query();
        $sorting = new class($query) extends Sorting
        {
            public function callBy(string $column, Direction $direction): static
            {
                return $this->by($column, $direction)->by('id', Direction::Desc);
            }

            public function callColumn(string $name): string
            {
                return $this->column($name);
            }
        };
        $sorting->callBy('created_at', Direction::Asc);

        self::assertSame(
            'select * from `criteria_orders` order by `criteria_orders`.`created_at` asc, `criteria_orders`.`id` desc',
            $query->toSql(),
        );
        self::assertSame('criteria_orders.name', $sorting->callColumn('name'));
    }

    public function test_helpers_are_protected(): void
    {
        foreach ([[Criteria::class, ['column', 'where', 'whereIn', 'ifSet']], [Sorting::class, ['column', 'by']]] as [$class, $methods]) {
            foreach ($methods as $method) {
                self::assertTrue((new ReflectionMethod($class, $method))->isProtected(), "{$class}::{$method}");
            }
        }
    }

    /**
     * @return Builder<CriteriaOrder>
     */
    private function query(): Builder
    {
        return (new CriteriaOrder)->newModelQuery();
    }

    /**
     * @param  Builder<CriteriaOrder>  $query
     */
    private function criteria(Builder $query): object
    {
        return new class($query) extends Criteria
        {
            public function apply(\Closure $callback): static
            {
                $callback($this);

                return $this;
            }

            public function callWhere(string $column, mixed $operatorOrValue, mixed $value = null): static
            {
                return func_num_args() === 2
                    ? $this->where($column, $operatorOrValue)
                    : $this->where($column, $operatorOrValue, $value);
            }

            /** @param list<int|string|\BackedEnum> $values */
            public function callWhereIn(string $column, array $values): static
            {
                return $this->whereIn($column, $values);
            }

            public function callIfSet(mixed $value): static
            {
                return $this->ifSet($value, fn (mixed $v) => $this->where('flag', $v));
            }
        };
    }
}
