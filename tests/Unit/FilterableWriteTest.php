<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\MySqlConnection;
use LogicException;
use PHPUnit\Framework\TestCase;

final class FilterableWriteTest extends TestCase
{
    private Closure $restoreResolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restoreResolver = NoSqlModelConnection::install(new class(static fn () => throw new LogicException('Unexpected SQL in no-SQL fixture')) extends MySqlConnection
        {
            public function beginTransaction(): void {}

            public function commit(): void {}

            public function rollBack($toLevel = null): void {}

            public function escape($value, $binary = false): string
            {
                return is_string($value) ? "'{$value}'" : (string) $value;
            }
        });
    }

    protected function tearDown(): void
    {
        ($this->restoreResolver)();

        parent::tearDown();
    }

    public function test_scoped_update_first_locks_keys_by_scope_and_criteria_group(): void
    {
        /** @var list<array{query: string}> $queries */
        $queries = (new CriteriaOrder)->getConnection()->pretend(
            fn () => (new ScopedCriteriaOrderRepository)->updateFor(
                static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7),
                ['status' => 'paid'],
            ),
        );

        self::assertCount(1, $queries);
        self::assertSame(
            "select `criteria_orders`.`id` from `criteria_orders` where `criteria_orders`.`type` != 'hidden' and (`criteria_orders`.`account_id` = 7) for update",
            $queries[0]['query'],
        );
    }

    public function test_unscoped_writes_first_lock_keys_by_criteria_and_skip_statement_without_keys(): void
    {
        $repository = new CriteriaOrderRepository;
        $criteria = static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(7);
        $writes = [
            'update' => static fn (): int|false => $repository->updateFor($criteria, ['status' => 'paid']),
            'increment' => static fn (): int|false => $repository->incrementFor($criteria, 'attempts'),
            'decrement' => static fn (): int|false => $repository->decrementFor($criteria, 'attempts'),
            'delete' => static fn (): int|false => $repository->deleteFor($criteria),
        ];

        foreach ($writes as $operation => $write) {
            /** @var list<array{query: string}> $queries */
            $queries = (new CriteriaOrder)->getConnection()->pretend($write);

            self::assertCount(1, $queries, $operation);
            self::assertSame(
                'select `criteria_orders`.`id` from `criteria_orders` where (`criteria_orders`.`account_id` = 7) for update',
                $queries[0]['query'],
                $operation,
            );
        }
    }
}
