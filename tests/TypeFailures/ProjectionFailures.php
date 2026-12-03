<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\TypeFailures;

use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderReadRepositoryInterface;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjAccountRelations;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPostRelations;
use Breekacho0\RelationPaths\RelationLoad;

/*
 * Expected failures, analysed with phpstan-failures.neon.dist. Every ignore must match an error: PHPStan reports an
 * unmatched ignore, so a clean run proves that each error is raised.
 */

/**
 * @param  Projection<ProjPost>  $projection
 */
function postRepositoryRead(Projection $projection): void {}

function failures(CriteriaOrderReadRepositoryInterface $orders): void
{
    // P1. Mixed roots: Projection<Model>->with(Post)->with(Account) is rejected by a Post repository.
    postRepositoryRead(Projection::all()->with(ProjPostRelations::account())->with(ProjAccountRelations::posts())); // @phpstan-ignore method.unresolvableReturnType

    // P2. A subclass load on a parent repository.
    postRepositoryRead(Projection::all()->with(ProjPostRelations::backendAuditors())); // @phpstan-ignore argument.type

    // P3. A foreign root on the real repository fixture.
    $orders->matchingFor(static fn ($c) => $c, Projection::all()->with(ProjPostRelations::account()), static fn (CriteriaOrder $o): string => $o->status); // @phpstan-ignore argument.type

    // P4. Mixed roots in one with() call.
    postRepositoryRead(Projection::all()->with(ProjPostRelations::account(), ProjAccountRelations::posts())); // @phpstan-ignore argument.type, argument.type
}

// P5. Static model returns a projection with a subclass-only load.
final class BrokenProjPost extends ProjPost
{
    /**
     * @return Projection<static>
     */
    public static function brokenProjection(): Projection
    {
        return Projection::all()->with(RelationLoad::of(ProjPostRelations::backendAuditors())); // @phpstan-ignore return.type
    }
}
