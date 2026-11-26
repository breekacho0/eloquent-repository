<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Services;

use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderGroupReadRepositoryInterface;

/**
 * @mixin CriteriaOrderGroupReadRepositoryInterface
 */
final class CriteriaOrderGroupReadService
{
    use DelegatesToContract;

    public function __construct(private readonly CriteriaOrderGroupReadRepositoryInterface $orders) {}

    protected function repository(): CriteriaOrderGroupReadRepositoryInterface
    {
        return $this->orders;
    }

    protected function delegatedContract(): string
    {
        return CriteriaOrderGroupReadRepositoryInterface::class;
    }
}
