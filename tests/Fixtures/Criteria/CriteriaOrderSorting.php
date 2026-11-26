<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Sorting;
use Closure;

/**
 * @extends Sorting<CriteriaOrderQuery>
 */
final class CriteriaOrderSorting extends Sorting
{
    public function id(Direction $direction): static
    {
        return $this->by('id', $direction);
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
