<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\ProjectionMissingPrimaryKey;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRelations;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Breekacho0\RelationPaths\Exceptions\MissingRelationKey;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationPath;
use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FilterableReadTest extends TestCase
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

    public function test_projection_with_missing_relation_key_throws_before_sql(): void
    {
        $projection = Projection::columns('status')->with(
            RelationLoad::of(RelationPath::from(CriteriaOrder::class, CriteriaOrderRelations::paymentAttempts()))->columns('order_id'),
        );

        $this->expectException(MissingRelationKey::class);

        (new CriteriaOrderRepository)->matchingFor(self::account(7), $projection, static fn (CriteriaOrder $o): int => 1);
    }

    public function test_chunk_validates_on_call_without_iterating(): void
    {
        $repository = new CriteriaOrderRepository;
        $map = static fn (CriteriaOrder $o): int => 1;
        $calls = [
            InvalidArgumentException::class => static fn () => $repository->chunkByCursor(self::account(7), Projection::all(), $map, 0),
            ProjectionMissingPrimaryKey::class => static fn () => $repository->chunkByCursor(self::account(7), Projection::columns('status'), $map),
        ];

        foreach ($calls as $expected => $call) {
            try {
                $call();
                self::fail($expected.' expected on call.');
            } catch (InvalidArgumentException|ProjectionMissingPrimaryKey $e) {
                self::assertInstanceOf($expected, $e);
            }
        }
    }

    public function test_chunk_rejects_foreign_table_wildcard_as_primary_key(): void
    {
        $this->expectException(ProjectionMissingPrimaryKey::class);

        (new CriteriaOrderRepository)->chunkByCursor(self::account(7), Projection::columns('payment_attempts.*'), static fn (CriteriaOrder $o): int => 1);
    }

    public function test_page_computes_offset_and_limit(): void
    {
        self::assertSame(20, Page::of(3, 10)->offset());
        self::assertSame(10, Page::of(3, 10)->limit());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function invalidPages(): array
    {
        return [
            'page' => [0, 10],
            'perPage' => [1, 0],
        ];
    }

    #[DataProvider('invalidPages')]
    public function test_page_rejects_non_positive_arguments(int $page, int $perPage): void
    {
        $this->expectException(InvalidArgumentException::class);
        Page::of($page, $perPage);
    }

    /**
     * @return Closure(CriteriaOrderCriteria): mixed
     */
    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }
}
