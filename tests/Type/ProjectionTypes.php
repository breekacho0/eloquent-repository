<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Type;

use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderReadRepositoryInterface;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderRelations;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\BackendProjPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjAccountRelations;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPostRelations;
use Breekacho0\RelationPaths\RelationLoad;

use function PHPStan\Testing\assertType;

/*
 * Expected-pass usages for the contravariant Projection. Analysed only.
 * Expected failures: tests/TypeFailures (phpstan-failures.neon.dist).
 */

/**
 * @param  Projection<BackendProjPost>  $projection
 */
function backendRepositoryRead(Projection $projection): void {}

/**
 * @param  Projection<ProjPost>  $projection
 */
function postRepositoryRead(Projection $projection): void {}

function projectionTypes(CriteriaOrderReadRepositoryInterface $orders): void
{
    assertType('Breekacho0\EloquentRepository\Query\Projection<Illuminate\Database\Eloquent\Model>', Projection::all());

    $post = Projection::all()->with(ProjPostRelations::account());
    assertType('Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPost>', $post);

    $chained = $post->with(RelationLoad::of(ProjPostRelations::account()->then(ProjAccountRelations::posts()))->columns('id'));
    assertType('Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Projection\ProjPost>', $chained);

    $backend = $post->with(ProjPostRelations::backendAuditors());
    assertType('Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Projection\BackendProjPost>', $backend);

    // A parent projection on a subclass repository, and a projection without loads anywhere.
    postRepositoryRead($post);
    backendRepositoryRead($post);
    backendRepositoryRead($backend);
    backendRepositoryRead(Projection::all());
    postRepositoryRead(Projection::columns('id'));

    // Static model: a model method that builds its own projection.
    assertType('Breekacho0\EloquentRepository\Query\Projection<Breekacho0\EloquentRepository\Tests\Fixtures\Projection\BackendProjPost>', BackendProjPost::snippetProjection());
    backendRepositoryRead(BackendProjPost::snippetProjection());
    backendRepositoryRead(ProjPost::snippetProjection());
    backendRepositoryRead(Projection::all()->with(...ProjPost::snippetLoads()));

    // The existing repository fixture with a segment passed directly.
    $orders->matchingFor(
        static fn ($criteria) => $criteria,
        Projection::columns('id')->with(CriteriaOrderRelations::paymentAttempts()),
        static fn (CriteriaOrder $order): string => $order->status,
    );
}

/*
 * Known false positive: one with() call that mixes a segment with a RelationLoad of a subclass root.
 * TLoad is inferred from the segment (the parent), and the subclass load is rejected.
 * Workaround: wrap every argument in RelationLoad::of(), or split into two with() calls (both shown below).
 */
function knownFalsePositiveMixedWith(): void
{
    backendRepositoryRead(Projection::all()->with(ProjPostRelations::account(), RelationLoad::of(ProjPostRelations::backendAuditors()))); // @phpstan-ignore argument.type (known false positive: mixed classes with parent and subclass roots)
    backendRepositoryRead(Projection::all()->with(RelationLoad::of(ProjPostRelations::account()), RelationLoad::of(ProjPostRelations::backendAuditors())));
    backendRepositoryRead(Projection::all()->with(ProjPostRelations::account())->with(RelationLoad::of(ProjPostRelations::backendAuditors())));
}
