<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\TypeFailures;

use Breekacho0\EloquentRepository\Query\Column;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColAccount;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColBackendPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPostColumns;

/*
 * Expected failures for typed columns, analysed with phpstan-failures.neon.dist. Each ignore must match an error.
 */

function foreignColumnInProjection(): void
{
    // C1. A column of a foreign model, alone.
    Projection::forModel(ColPost::class)->columns(Column::int(ColAccount::class, 'id')); // @phpstan-ignore argument.type
}

function foreignColumnAmongOwnColumns(): void
{
    // C2. A column of a foreign model among own columns.
    Projection::forModel(ColPost::class)->columns(ColPostColumns::id(), Column::int(ColAccount::class, 'id')); // @phpstan-ignore argument.type
}

function subclassColumnReadFromParent(ColPost $post): void
{
    // C3. A subclass column read from a parent: from() checks its parameter without variance.
    Column::int(ColBackendPost::class, 'id')->from($post); // @phpstan-ignore argument.type
}

function foreignColumnRead(ColAccount $account): void
{
    // C4. A column read from a foreign model.
    ColPostColumns::id()->from($account); // @phpstan-ignore argument.type
}

function subclassColumnInParentProjection(): void
{
    // C5. A subclass column in a parent projection. Level 7 and up reject it. Level 6 and below
    // let it pass, and ForeignColumn then rejects it at runtime.
    Projection::forModel(ColPost::class)->columns(Column::int(ColBackendPost::class, 'id')); // @phpstan-ignore argument.type
}
