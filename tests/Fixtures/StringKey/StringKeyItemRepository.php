<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\StringKey;

use Breekacho0\EloquentRepository\WritableRepository;
use Illuminate\Database\Eloquent\Builder;

/**
 * Repository over a string-keyed model (the chunks-of-1000 path). With `$scoped` the access scope is
 * rows not marked `done`, or with a code below `k1000`.
 *
 * @extends WritableRepository<StringKeyItem, Builder<StringKeyItem>, StringKeyItemCriteria, StringKeyItemSorting>
 */
final class StringKeyItemRepository extends WritableRepository
{
    public function __construct(private readonly bool $scoped = false) {}

    protected function newQuery(): Builder
    {
        return StringKeyItem::query();
    }

    protected function baseQuery(): Builder
    {
        $query = $this->newQuery();

        return $this->scoped
            ? $query->where(static fn (Builder $q): Builder => $q
                ->where($q->qualifyColumn('status'), '!=', 'done')
                ->orWhere($q->qualifyColumn('code'), '<', 'k1000'))
            : $query;
    }

    protected function makeCriteria(Builder $builder): StringKeyItemCriteria
    {
        return new StringKeyItemCriteria($builder);
    }

    protected function makeSorting(Builder $builder): StringKeyItemSorting
    {
        return new StringKeyItemSorting($builder);
    }
}
