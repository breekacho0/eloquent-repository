<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Query\Aggregate;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\SoftReportingCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * The global SoftDeletingScope survives toBase(): count, total and grouping do not see deleted rows.
 */
final class SoftDeleteReadsTest extends TestCase
{
    use InMemorySqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useInMemorySqlite('soft_delete_reads');

        self::createCriteriaOrdersTable(null, static function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable();
        });

        DB::table('criteria_orders')->insert([
            ['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a', 'deleted_at' => null],
            ['id' => 2, 'account_id' => 1, 'status' => 'new', 'type' => 'a', 'deleted_at' => '2020-01-01 00:00:00'],
            ['id' => 3, 'account_id' => 1, 'status' => 'new', 'type' => 'a', 'deleted_at' => null],
            ['id' => 4, 'account_id' => 2, 'status' => 'new', 'type' => 'a', 'deleted_at' => '2020-01-01 00:00:00'],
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

    public function test_list_with_total_excludes_trashed_rows(): void
    {
        $result = (new SoftReportingCriteriaOrderRepository)->listWithTotal(
            self::account(1),
            Projection::columns('id'),
            static fn (Model $o): mixed => $o->getKey(),
            Page::of(1, 10),
        );

        self::assertSame(2, $result->total);
        self::assertSame([1, 3], $result->items);
    }

    public function test_group_excludes_trashed_rows(): void
    {
        $rows = (new SoftReportingCriteriaOrderRepository)->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->status('new'),
            Grouping::by('account_id')->aggregate(Aggregate::count('cnt')),
            static fn (GroupRow $row): array => [$row->int('account_id'), $row->int('cnt')],
        );

        self::assertSame([[1, 2]], $rows);
    }

    /**
     * @return Closure(CriteriaOrderCriteria): mixed
     */
    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }
}
