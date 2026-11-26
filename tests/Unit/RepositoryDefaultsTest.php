<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\NonGroupableColumn;
use Breekacho0\EloquentRepository\Query\Aggregate;
use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Repository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderSorting;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\FindOnlyCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\UnsortedCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Breekacho0\EloquentRepository\WritableRepository;
use Closure;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class RepositoryDefaultsTest extends TestCase
{
    private Closure $restore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restore = NoSqlModelConnection::install();
    }

    protected function tearDown(): void
    {
        ($this->restore)();

        parent::tearDown();
    }

    public function test_reads_with_criteria_on_repository_without_criteria_throw_before_sql(): void
    {
        $repository = new FindOnlyCriteriaOrderRepository;
        $calls = [
            'countFor' => static fn () => $repository->countFor(static fn ($c) => $c),
            'matchingFor' => static fn () => $repository->matchingFor(static fn ($c) => $c, Projection::all(), static fn ($m) => $m),
            'chunkByCursor' => static fn () => $repository->chunkByCursor(static fn ($c) => $c, Projection::all(), static fn ($m) => $m),
        ];

        foreach ($calls as $method => $call) {
            try {
                $call();
                self::fail($method.': LogicException expected');
            } catch (LogicException $e) {
                self::assertSame(FindOnlyCriteriaOrderRepository::class.' has no criteria', $e->getMessage(), $method);
            }
        }
    }

    /**
     * The exact message proves the rejection happens before SQL: any query through NoSqlModelConnection would throw a different
     * exception. In listWithTotal the sorting is applied before the count.
     */
    public function test_sort_on_repository_without_sorting_throws_before_sql(): void
    {
        $repository = new UnsortedCriteriaOrderRepository;
        $sort = static fn (CriteriaOrderSorting $s): CriteriaOrderSorting => $s->id(Direction::Asc);
        $calls = [
            'matchingFor' => static fn () => $repository->matchingFor(static fn ($c) => $c, Projection::all(), static fn ($m) => $m, $sort), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'findFirstFor' => static fn () => $repository->findFirstFor(static fn ($c) => $c, Projection::all(), static fn ($m) => $m, $sort), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'listWithTotal' => static fn () => $repository->listWithTotal(static fn ($c) => $c, Projection::all(), static fn ($m) => $m, Page::of(1, 10), $sort), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
            'all' => static fn () => $repository->all(Projection::all(), static fn ($m) => $m, $sort), // @phpstan-ignore argument.type (a sort is passed on purpose to a repository without sorting)
        ];

        foreach ($calls as $method => $call) {
            try {
                $call();
                self::fail($method.': LogicException expected');
            } catch (LogicException $e) {
                self::assertSame(UnsortedCriteriaOrderRepository::class.' has no sorting', $e->getMessage(), $method);
            }
        }
    }

    public function test_group_for_without_whitelist_throws_before_sql(): void
    {
        $this->expectException(NonGroupableColumn::class);

        (new UnsortedCriteriaOrderRepository)->groupFor(static fn ($c) => $c, Grouping::by('status')->aggregate(Aggregate::count('n')), static fn (GroupRow $r) => $r);
    }

    public function test_repository_exposes_reads_and_no_writes(): void
    {
        $methods = self::publicMethods(Repository::class);

        foreach (['countFor', 'existFor', 'matchingFor', 'findFirstFor', 'findFor', 'chunkByCursor', 'listWithTotal', 'groupFor', 'all', 'find'] as $read) {
            self::assertContains($read, $methods);
        }

        foreach (['updateFor', 'incrementFor', 'decrementFor', 'deleteFor', 'create', 'update', 'delete', 'forceDelete'] as $write) {
            self::assertNotContains($write, $methods);
        }
    }

    public function test_writable_repository_adds_writes_to_reads(): void
    {
        $methods = self::publicMethods(WritableRepository::class);

        $reads = ['countFor', 'existFor', 'matchingFor', 'findFirstFor', 'findFor', 'chunkByCursor', 'listWithTotal', 'groupFor', 'all', 'find'];
        $writes = ['updateFor', 'incrementFor', 'decrementFor', 'deleteFor', 'create', 'update', 'delete', 'forceDelete'];

        foreach ([...$reads, ...$writes] as $method) {
            self::assertContains($method, $methods);
        }
    }

    /**
     * @param  class-string  $class
     * @return list<string>
     */
    private static function publicMethods(string $class): array
    {
        return array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
    }
}
