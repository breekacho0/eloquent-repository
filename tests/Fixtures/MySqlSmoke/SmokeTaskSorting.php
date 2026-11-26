<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Sorting;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Sorting<Builder<SmokeTask>>
 */
final class SmokeTaskSorting extends Sorting
{
    public function id(Direction $direction): static
    {
        return $this->by('id', $direction);
    }
}
