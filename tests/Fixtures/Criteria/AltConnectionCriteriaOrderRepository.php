<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

final class AltConnectionCriteriaOrderRepository extends CriteriaOrderRepository
{
    public const string CONNECTION = 'filterable_write_alt';

    protected function newQuery(): CriteriaOrderQuery
    {
        return CriteriaOrder::on(self::CONNECTION);
    }
}
