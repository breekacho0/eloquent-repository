<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke;

use Breekacho0\EloquentRepository\WritableRepository;
use Illuminate\Database\Eloquent\Builder;

/**
 * Repository of the MySQL smoke run. With `$scoped` the access scope is the non-archived tasks.
 *
 * @extends WritableRepository<SmokeTask, Builder<SmokeTask>, SmokeTaskCriteria, SmokeTaskSorting>
 */
final class SmokeTaskRepository extends WritableRepository
{
    public function __construct(private readonly bool $scoped = false) {}

    protected function newQuery(): Builder
    {
        return SmokeTask::query();
    }

    protected function baseQuery(): Builder
    {
        $query = $this->newQuery();

        return $this->scoped
            ? $query->where($query->qualifyColumn('status'), '!=', SmokeTask::STATUS_ARCHIVE)
            : $query;
    }

    protected function makeCriteria(Builder $builder): SmokeTaskCriteria
    {
        return new SmokeTaskCriteria($builder);
    }

    protected function makeSorting(Builder $builder): SmokeTaskSorting
    {
        return new SmokeTaskSorting($builder);
    }
}
