<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Services;

use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderReadRepositoryInterface;

/**
 * @mixin CriteriaOrderReadRepositoryInterface
 */
final class CriteriaOrderReadService
{
    use DelegatesToContract;

    public function __construct(private readonly CriteriaOrderReadRepositoryInterface $orders) {}

    protected function repository(): CriteriaOrderReadRepositoryInterface
    {
        return $this->orders;
    }

    protected function delegatedContract(): string
    {
        return CriteriaOrderReadRepositoryInterface::class;
    }
}
