<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\RelationPaths\RelationSegment;

final class CriteriaOrderRelations
{
    /**
     * @return RelationSegment<CriteriaOrder, PaymentAttempt>
     */
    public static function paymentAttempts(): RelationSegment
    {
        return new RelationSegment(CriteriaOrder::class, 'paymentAttempts', PaymentAttempt::class);
    }
}
