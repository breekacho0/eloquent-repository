<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Type;

use Breekacho0\EloquentRepository\Query\Column;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColBackendPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPostColumns;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColStatus;

use function PHPStan\Testing\assertType;

/*
 * Expected-pass usages for typed columns. Analysed only.
 * Expected failures: tests/TypeFailures (phpstan-failures.neon.dist).
 */

function columnFactoryTypes(): void
{
    $post = ColPost::class;
    $col = 'Breekacho0\EloquentRepository\Query\Column<Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost, ';

    assertType($col.'int>', Column::int($post, 'id'));
    assertType($col.'int|null>', Column::nullableInt($post, 'id'));
    assertType($col.'string>', Column::string($post, 'title'));
    assertType($col.'string|null>', Column::nullableString($post, 'title'));
    assertType($col.'bool>', Column::bool($post, 'is_pinned'));
    assertType($col.'bool|null>', Column::nullableBool($post, 'is_pinned'));
    assertType($col.'float>', Column::float($post, 'rating'));
    assertType($col.'float|null>', Column::nullableFloat($post, 'rating'));
    assertType($col.'float|string>', Column::floatOrString($post, 'rating'));
    assertType($col.'Carbon\CarbonInterface>', Column::dateTime($post, 'published_at'));
    assertType($col.'Carbon\CarbonInterface|null>', Column::nullableDateTime($post, 'published_at'));
    assertType($col.'array<mixed>|null>', Column::nullableArray($post, 'meta'));
    assertType($col.'Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColStatus>', Column::enum($post, 'status', ColStatus::class));
    assertType($col.'Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColStatus|null>', Column::nullableEnum($post, 'status', ColStatus::class));
}

function columnProjectionTypes(): void
{
    assertType(
        'Breekacho0\EloquentRepository\Query\ColumnProjection<Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost>',
        Projection::forModel(ColPost::class),
    );
    assertType(
        'Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost>',
        Projection::forModel(ColPost::class)->columns(ColPostColumns::id(), ColPostColumns::status()),
    );
    assertType(
        'Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost>',
        Projection::forModel(ColPost::class)->columns(),
    );
}

function columnReadTypes(ColPost $post): void
{
    assertType('int', ColPostColumns::id()->from($post));
    assertType('bool', ColPostColumns::isPinned()->from($post));
    assertType('array<mixed>|null', ColPostColumns::meta()->from($post));
    assertType('Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColStatus', ColPostColumns::status()->from($post));
}

function parentColumnAppliesToSubclass(ColBackendPost $post): void
{
    assertType(
        'Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColBackendPost>',
        Projection::forModel(ColBackendPost::class)->columns(ColPostColumns::id(), Column::int(ColBackendPost::class, 'id')),
    );
    assertType('int', ColPostColumns::id()->from($post));
}
