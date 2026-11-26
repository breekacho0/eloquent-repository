<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Services;

use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderStatusReadRepositoryInterface;

/**
 * Named operations and shared reads go through one delegated interface.
 *
 * @mixin CriteriaOrderStatusReadRepositoryInterface
 */
final class CriteriaOrderStatusReadService
{
    use DelegatesToContract;

    public function __construct(private readonly CriteriaOrderStatusReadRepositoryInterface $orders) {}

    protected function repository(): CriteriaOrderStatusReadRepositoryInterface
    {
        return $this->orders;
    }

    protected function delegatedContract(): string
    {
        return CriteriaOrderStatusReadRepositoryInterface::class;
    }
}
