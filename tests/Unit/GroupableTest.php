<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\GroupRowKeyMissing;
use Breekacho0\EloquentRepository\Exceptions\GroupRowTypeMismatch;
use Breekacho0\EloquentRepository\Exceptions\InvalidGrouping;
use Breekacho0\EloquentRepository\Exceptions\NonGroupableColumn;
use Breekacho0\EloquentRepository\Query\Aggregate;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderQuery;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\GroupableCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class GroupableTest extends TestCase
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

    /**
     * @return list<array{query: string, bindings: array<array-key, mixed>, time: float|int}>
     */
    private function pretend(Grouping $grouping): array
    {
        $repository = new GroupableCriteriaOrderRepository;

        /** @var list<array{query: string, bindings: array<array-key, mixed>, time: float|int}> */
        return (new CriteriaOrder)->getConnection()->pretend(fn () => $repository->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
            $grouping,
            static fn (GroupRow $row): array => [],
        ));
    }

    public function test_count_groups_by_qualified_columns(): void
    {
        $queries = $this->pretend(Grouping::by('account_id', 'status')->aggregate(Aggregate::count('cnt')));

        self::assertSame(
            'select `criteria_orders`.`account_id`, `criteria_orders`.`status`, COUNT(*) as `cnt` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) group by `criteria_orders`.`account_id`, `criteria_orders`.`status`',
            $queries[0]['query'],
        );
    }

    public function test_aggregate_functions_map_to_sql(): void
    {
        $queries = $this->pretend(Grouping::by('account_id')->aggregate(
            Aggregate::countOf('orders', 'id'),
            Aggregate::countDistinct('types', 'type'),
            Aggregate::min('first_at', 'created_at'),
            Aggregate::max('a', 'id'),
            Aggregate::sum('b', 'id'),
            Aggregate::avg('c', 'id'),
        ));

        self::assertSame(
            'select `criteria_orders`.`account_id`, COUNT(`criteria_orders`.`id`) as `orders`, COUNT(DISTINCT `criteria_orders`.`type`) as `types`, MIN(`criteria_orders`.`created_at`) as `first_at`, MAX(`criteria_orders`.`id`) as `a`, SUM(`criteria_orders`.`id`) as `b`, AVG(`criteria_orders`.`id`) as `c` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) group by `criteria_orders`.`account_id`',
            $queries[0]['query'],
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function injectedColumns(): array
    {
        return [
            'unknown' => ['nope'],
            'injection' => ['id); drop table x; --'],
            'qualified' => ['other.id'],
        ];
    }

    #[DataProvider('injectedColumns')]
    public function test_unknown_group_column_throws_before_sql(string $column): void
    {
        $this->expectException(NonGroupableColumn::class);

        $this->pretend(Grouping::by($column)->aggregate(Aggregate::count('cnt')));
    }

    #[DataProvider('injectedColumns')]
    public function test_unknown_aggregate_column_throws_before_sql(string $column): void
    {
        $this->expectException(NonGroupableColumn::class);

        $this->pretend(Grouping::by('status')->aggregate(Aggregate::countOf('cnt', $column)));
    }

    public function test_default_whitelist_is_empty(): void
    {
        $repository = new CriteriaOrderRepository;

        $this->expectException(NonGroupableColumn::class);

        $repository->groupFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(1), Grouping::by('status'), static fn (GroupRow $r): int => 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badAliases(): array
    {
        return [
            'injection' => ['cnt`; drop table x; --'],
            'space' => ['a b'],
            'uppercase' => ['Cnt'],
            'digit first' => ['1a'],
            'empty' => [''],
            'trailing newline' => ["cnt\n"],
        ];
    }

    #[DataProvider('badAliases')]
    public function test_bad_alias_is_rejected(string $alias): void
    {
        $this->expectException(InvalidGrouping::class);

        Aggregate::count($alias);
    }

    /**
     * @return array<string, array{Closure(): mixed}>
     */
    public static function invalidGroupings(): array
    {
        return [
            'duplicate alias' => [static fn (): Grouping => Grouping::by('status')->aggregate(Aggregate::count('cnt'), Aggregate::countOf('cnt', 'id'))],
            'alias equal to group column' => [static fn (): Grouping => Grouping::by('status')->aggregate(Aggregate::count('status'))],
            'empty group columns' => [static fn (): Grouping => Grouping::by()],
            'duplicate group columns' => [static fn (): Grouping => Grouping::by('status', 'status')],
        ];
    }

    /**
     * @param  Closure(): mixed  $build
     */
    #[DataProvider('invalidGroupings')]
    public function test_invalid_grouping_is_rejected(Closure $build): void
    {
        $this->expectException(InvalidGrouping::class);

        $build();
    }

    public function test_order_from_base_query_is_dropped_before_grouping(): void
    {
        $repository = new class extends GroupableCriteriaOrderRepository
        {
            protected function baseQuery(): CriteriaOrderQuery
            {
                return $this->newQuery()->orderBy('created_at');
            }
        };

        /** @var list<array{query: string}> $queries */
        $queries = (new CriteriaOrder)->getConnection()->pretend(fn () => $repository->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
            Grouping::by('status')->aggregate(Aggregate::count('cnt')),
            static fn (GroupRow $row): array => [],
        ));

        self::assertSame(
            'select `criteria_orders`.`status`, COUNT(*) as `cnt` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) group by `criteria_orders`.`status`',
            $queries[0]['query'],
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function overflowingIntegers(): array
    {
        return [
            'above max' => ['9223372036854775808'],
            'below min' => ['-9223372036854775809'],
            'huge' => ['123456789012345678901234567890'],
        ];
    }

    #[DataProvider('overflowingIntegers')]
    public function test_group_row_int_rejects_overflowing_integer_string(string $value): void
    {
        $this->expectException(GroupRowTypeMismatch::class);

        (new GroupRow(['v' => $value]))->int('v');
    }

    public function test_group_row_int_accepts_integer_string_bounds(): void
    {
        $row = new GroupRow(['max' => '9223372036854775807', 'min' => '-9223372036854775808', 'zeros' => '007']);

        self::assertSame(PHP_INT_MAX, $row->int('max'));
        self::assertSame(PHP_INT_MIN, $row->int('min'));
        self::assertSame(7, $row->nullableInt('zeros'));
    }

    public function test_group_row_nullable_float(): void
    {
        $row = new GroupRow(['null' => null, 'int' => 3, 'str' => '2.5', 'bad' => 'x']);

        self::assertNull($row->nullableFloat('null'));
        self::assertSame(3.0, $row->nullableFloat('int'));
        self::assertSame(2.5, $row->nullableFloat('str'));

        $this->expectException(GroupRowTypeMismatch::class);

        $row->nullableFloat('bad');
    }

    public function test_group_row_typed_accessors(): void
    {
        $row = new GroupRow(['i' => 5, 'is' => '7', 'f' => '1.5', 'n' => null, 's' => 'x']);

        self::assertSame(5, $row->int('i'));
        self::assertSame(7, $row->int('is'));
        self::assertSame(1.5, $row->float('f'));
        self::assertSame(5.0, $row->float('i'));
        self::assertNull($row->nullableInt('n'));
        self::assertNull($row->nullableString('n'));
        self::assertSame('x', $row->string('s'));
        self::assertSame(5, $row->nullableInt('i'));
    }

    /**
     * @return array<string, array{class-string<Throwable>, Closure(): mixed}>
     */
    public static function invalidGroupRowReads(): array
    {
        return [
            'missing key' => [GroupRowKeyMissing::class, static fn (): int => (new GroupRow([]))->int('cnt')],
            'type mismatch' => [GroupRowTypeMismatch::class, static fn (): int => (new GroupRow(['s' => 'abc']))->int('s')],
            'null for non-nullable' => [GroupRowTypeMismatch::class, static fn (): string => (new GroupRow(['s' => null]))->string('s')],
        ];
    }

    /**
     * @param  class-string<Throwable>  $exception
     * @param  Closure(): mixed  $read
     */
    #[DataProvider('invalidGroupRowReads')]
    public function test_group_row_invalid_read_throws(string $exception, Closure $read): void
    {
        $this->expectException($exception);

        $read();
    }
}
