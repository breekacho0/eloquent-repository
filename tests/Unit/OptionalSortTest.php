<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\UnsortedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use LogicException;
use PHPUnit\Framework\TestCase;

final class OptionalSortTest extends TestCase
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

    public function test_sort_passed_to_repository_without_sorting_is_rejected_before_sql(): void
    {
        $repository = new UnsortedCriteriaOrderRepository;
        $criteria = static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7);
        $map = static fn (CriteriaOrder $o): int => 1;
        $calls = [
            'matchingFor' => static fn () => $repository->matchingFor($criteria, Projection::all(), $map, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'findFirstFor' => static fn () => $repository->findFirstFor($criteria, Projection::all(), $map, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'all' => static fn () => $repository->all(Projection::all(), $map, static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'listWithTotal' => static fn () => $repository->listWithTotal($criteria, Projection::all(), $map, Page::of(1, 10), static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc)), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
        ];

        foreach ($calls as $method => $call) {
            try {
                $call();
                self::fail($method.': LogicException expected.');
            } catch (LogicException $e) {
                self::assertSame(UnsortedCriteriaOrderRepository::class.' has no sorting', $e->getMessage(), $method);
            }
        }
    }
}
