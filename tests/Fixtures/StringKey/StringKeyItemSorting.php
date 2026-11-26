<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\StringKey;

use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Sorting;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Sorting<Builder<StringKeyItem>>
 */
final class StringKeyItemSorting extends Sorting
{
    public function code(Direction $direction): static
    {
        return $this->by('code', $direction);
    }
}
