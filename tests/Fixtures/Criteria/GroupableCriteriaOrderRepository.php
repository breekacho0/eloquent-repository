<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

class GroupableCriteriaOrderRepository extends CriteriaOrderRepository implements CriteriaOrderGroupReadRepositoryInterface
{
    /**
     * @return list<string>
     */
    protected function groupableColumns(): array
    {
        return ['id', 'account_id', 'status', 'type', 'created_at'];
    }
}
