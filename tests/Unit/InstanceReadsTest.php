<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\ProjectionMissingPrimaryKey;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\ReadOnlyCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use PHPUnit\Framework\TestCase;

final class InstanceReadsTest extends TestCase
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

    public function test_find_rejects_projection_without_primary_key_before_sql(): void
    {
        $this->expectException(ProjectionMissingPrimaryKey::class);

        (new ReadOnlyCriteriaOrderRepository)->find(1, Projection::columns('status'));
    }
}
