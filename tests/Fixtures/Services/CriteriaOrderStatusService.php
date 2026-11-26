<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Services;

use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderStatusReadsInterface;

/**
 * @mixin CriteriaOrderStatusReadsInterface
 */
final class CriteriaOrderStatusService
{
    use DelegatesToContract;

    public function __construct(private readonly CriteriaOrderStatusReadsInterface $orders) {}

    protected function repository(): CriteriaOrderStatusReadsInterface
    {
        return $this->orders;
    }

    protected function delegatedContract(): string
    {
        return CriteriaOrderStatusReadsInterface::class;
    }
}
