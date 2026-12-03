<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Projection;

use Breekacho0\RelationPaths\RelationSegment;

final class ProjPostRelations
{
    /**
     * @return RelationSegment<ProjPost, ProjAccount>
     */
    public static function account(): RelationSegment
    {
        return new RelationSegment(ProjPost::class, 'account', ProjAccount::class);
    }

    /**
     * @return RelationSegment<ProjPost, ProjAccount>
     */
    public static function watchers(): RelationSegment
    {
        return new RelationSegment(ProjPost::class, 'watchers', ProjAccount::class);
    }

    /**
     * @return RelationSegment<BackendProjPost, ProjAccount>
     */
    public static function backendAuditors(): RelationSegment
    {
        return new RelationSegment(BackendProjPost::class, 'auditors', ProjAccount::class);
    }
}
