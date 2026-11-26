<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\PaginatedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use PHPUnit\Framework\TestCase;

final class PaginatesReadsTest extends TestCase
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

    public function test_count_and_page_queries_are_shaped(): void
    {
        /** @var list<array{query: string, bindings: array<array-key, mixed>, time: float|int}> $queries */
        $queries = (new CriteriaOrder)->getConnection()->pretend(fn () => (new PaginatedCriteriaOrderRepository)->listWithTotal(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
            Projection::columns('id', 'status'),
            static fn (CriteriaOrder $o): int => $o->id,
            Page::of(3, 10),
            static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Desc),
        ));

        self::assertCount(2, $queries);
        self::assertSame(
            'select count(*) as aggregate from `criteria_orders` where (`criteria_orders`.`account_id` = 7)',
            // Newer Laravel versions quote the aggregate alias; the test must hold across the supported range.
            str_replace('`aggregate`', 'aggregate', $queries[0]['query']),
        );
        self::assertSame(
            'select `id`, `status` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) order by `criteria_orders`.`id` desc limit 10 offset 20',
            $queries[1]['query'],
        );
    }
}
