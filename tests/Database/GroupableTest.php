<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Query\Aggregate;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\GroupableCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ScopedGroupableCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class GroupableTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableStrictLazyLoading();

        $this->useInMemorySqlite('groupable');

        Schema::create('criteria_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('status')->nullable();
            $table->string('type');
            $table->string('created_at')->nullable();
        });

        DB::table('criteria_orders')->insert([
            ['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a', 'created_at' => '2026-01-03'],
            ['id' => 2, 'account_id' => 1, 'status' => 'new', 'type' => 'b', 'created_at' => '2026-01-02'],
            ['id' => 3, 'account_id' => 1, 'status' => 'new', 'type' => 'hidden', 'created_at' => '2026-01-01'],
            ['id' => 4, 'account_id' => 2, 'status' => 'paid', 'type' => 'a', 'created_at' => '2026-02-01'],
            ['id' => 5, 'account_id' => 1, 'status' => 'paid', 'type' => 'a', 'created_at' => '2026-03-01'],
            ['id' => 6, 'account_id' => 2, 'status' => 'paid', 'type' => 'a', 'created_at' => null],
            ['id' => 7, 'account_id' => 2, 'status' => null, 'type' => 'a', 'created_at' => '2026-04-01'],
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

    public function test_summary_report_shape_groups_by_two_columns_with_count(): void
    {
        $rows = (new GroupableCriteriaOrderRepository)->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->type('a'),
            Grouping::by('account_id', 'status')->aggregate(Aggregate::count('cnt')),
            static fn (GroupRow $row): string => sprintf('%d|%s|%d', $row->int('account_id'), $row->nullableString('status') ?? 'null', $row->int('cnt')),
        );

        sort($rows);
        self::assertSame(['1|new|1', '1|paid|1', '2|null|1', '2|paid|2'], $rows);
    }

    public function test_active_companies_report_shape_with_distinct_and_min(): void
    {
        $rows = (new GroupableCriteriaOrderRepository)->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->status('paid'),
            Grouping::by('account_id')
                ->aggregate(Aggregate::countOf('orders', 'id'))
                ->aggregate(Aggregate::countDistinct('types', 'type'))
                ->aggregate(Aggregate::min('first_at', 'created_at')),
            static fn (GroupRow $row): array => [
                $row->int('account_id'),
                $row->int('orders'),
                $row->int('types'),
                $row->nullableString('first_at'),
            ],
        );

        usort($rows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        self::assertSame([[1, 1, 1, '2026-03-01'], [2, 2, 1, '2026-02-01']], $rows);
    }

    public function test_scope_is_respected(): void
    {
        $rows = (new ScopedGroupableCriteriaOrderRepository)->groupFor(
            static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId(1),
            Grouping::by('account_id')->aggregate(Aggregate::count('cnt')),
            static fn (GroupRow $row): int => $row->int('cnt'),
        );

        self::assertSame([3], $rows);
    }
}
