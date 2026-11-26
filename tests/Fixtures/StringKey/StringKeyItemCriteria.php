<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\StringKey;

use Breekacho0\EloquentRepository\Criteria;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Criteria<Builder<StringKeyItem>>
 */
final class StringKeyItemCriteria extends Criteria
{
    public function group(string $group): static
    {
        return $this->where('grp', $group);
    }
}
