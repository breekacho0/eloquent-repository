<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Criteria;
use Closure;

/**
 * @extends Criteria<CriteriaOrderQuery>
 */
final class CriteriaOrderCriteria extends Criteria
{
    public function accountId(int $id): static
    {
        $this->builder()->accountId($id);

        return $this;
    }

    public function hasPaymentAttemptWith(string $status, string $type): static
    {
        $this->builder()->hasPaymentAttemptWith($status, $type);

        return $this;
    }

    public function status(string $status): static
    {
        $this->builder()->status($status);

        return $this;
    }

    public function type(string $type): static
    {
        $this->builder()->type($type);

        return $this;
    }

    /**
     * Test escape hatch: applies an arbitrary operation to the otherwise closed Builder.
     *
     * @param  Closure(CriteriaOrderQuery): mixed  $operation
     */
    public function mutate(Closure $operation): static
    {
        $operation($this->builder());

        return $this;
    }
}
