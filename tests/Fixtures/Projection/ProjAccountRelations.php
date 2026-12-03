<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Projection;

use Breekacho0\RelationPaths\RelationSegment;

final class ProjAccountRelations
{
    /**
     * @return RelationSegment<ProjAccount, ProjPost>
     */
    public static function posts(): RelationSegment
    {
        return new RelationSegment(ProjAccount::class, 'posts', ProjPost::class);
    }
}
