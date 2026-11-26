<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Closure;

/**
 * Narrow read interface of a reporting service; implemented by the inherited Repository::groupFor().
 */
interface CriteriaOrderGroupReadRepositoryInterface
{
    /**
     * @template TResult
     *
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @param  Closure(GroupRow): TResult  $map
     * @return list<TResult>
     */
    public function groupFor(Closure $criteria, Grouping $grouping, Closure $map): array;
}
