<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Criteria;
use Breekacho0\EloquentRepository\Sorting;
use Breekacho0\EloquentRepository\WritableRepository;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends WritableRepository<CriteriaOrder, CriteriaOrderQuery, CriteriaOrderCriteria, CriteriaOrderSorting>
 */
class CriteriaOrderRepository extends WritableRepository
{
    /**
     * @return list<string>
     */
    protected function incrementableColumns(): array
    {
        return ['attempts', 'views'];
    }

    protected function newQuery(): CriteriaOrderQuery
    {
        return CriteriaOrder::query();
    }

    protected function makeCriteria(Builder $builder): Criteria
    {
        return new CriteriaOrderCriteria($builder);
    }

    public function baseQueryForTypeProof(): CriteriaOrderQuery
    {
        return $this->baseQuery();
    }

    public function withRelationsForTypeProof(): CriteriaOrderQuery
    {
        return $this->withRelations($this->baseQuery());
    }

    /**
     * @param  Closure(CriteriaOrderCriteria): mixed  $criteria
     * @return Builder<CriteriaOrder>
     */
    public function matchingForTypeProof(Closure $criteria): Builder
    {
        return $this->matching($criteria);
    }

    protected function makeSorting(Builder $builder): Sorting
    {
        return new CriteriaOrderSorting($builder);
    }
}
