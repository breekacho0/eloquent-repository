<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

/**
 * The same table and $fillable as CriteriaOrder; the query is built from AuditedSoftCriteriaOrder.
 */
final class AuditedSoftCriteriaOrderRepository extends CriteriaOrderRepository
{
    protected function newQuery(): CriteriaOrderQuery
    {
        return AuditedSoftCriteriaOrder::query();
    }
}
