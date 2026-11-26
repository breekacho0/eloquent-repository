<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository;

use Breekacho0\EloquentRepository\Exceptions\MultipleRecordsFound;
use Breekacho0\EloquentRepository\Exceptions\NonGroupableColumn;
use Breekacho0\EloquentRepository\Exceptions\ProjectionMissingPrimaryKey;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;
use Breekacho0\EloquentRepository\Query\NoSorting;
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\PageResult;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Support\QueryStateGuard;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoads;
use Breekacho0\RelationPaths\Support\ColumnList;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Base repository: all reads, without public write operations (writes live in WritableRepository).
 * An unsupported operation is refused through the default behaviour: a repository without makeCriteria()
 * does not accept criteria, without makeSorting() it does not accept sorting, without groupableColumns() it does not accept grouping.
 *
 * @template TModel of Model
 * @template TBuilder of Builder<TModel>
 * @template TCriteria of Criteria<TBuilder>
 * @template TSort of Sorting = NoSorting
 */
abstract class Repository
{
    /**
     * A new model query without an access scope, for example `return Post::query();`.
     *
     * @return TBuilder
     */
    abstract protected function newQuery(): Builder;

    /**
     * A query with a mandatory access scope; a subclass overrides it when needed.
     *
     * @return TBuilder
     */
    protected function baseQuery(): Builder
    {
        return $this->newQuery();
    }

    /**
     * The model class derived from newQuery(): the single source of truth.
     *
     * @return class-string<TModel>
     */
    protected function modelClass(): string
    {
        return $this->newQuery()->getModel()::class;
    }

    /**
     * The repository's criteria; a repository without criteria does not override this method and sets TCriteria = NoCriteria:
     * any method that takes criteria throws LogicException before SQL.
     *
     * @param  TBuilder  $builder
     * @return TCriteria
     *
     * @throws LogicException
     */
    protected function makeCriteria(Builder $builder): Criteria
    {
        throw new LogicException(sprintf('%s has no criteria', static::class));
    }

    /**
     * The repository's sorting for reads with `$sort`; a repository without sorting does not override this method and does not set
     * TSort (NoSorting by default): sorting passed around the types throws LogicException before SQL.
     *
     * @param  TBuilder  $builder
     * @return TSort
     *
     * @throws LogicException
     */
    protected function makeSorting(Builder $builder): Sorting
    {
        throw new LogicException(sprintf('%s has no sorting', static::class));
    }

    /**
     * Whitelist of grouping and aggregate columns; empty by default.
     *
     * @return list<string>
     */
    protected function groupableColumns(): array
    {
        return [];
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     */
    public function countFor(Closure $criteria): int
    {
        return $this->matching($criteria)->reorder()->count();
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     */
    public function existFor(Closure $criteria): bool
    {
        return $this->matching($criteria)->reorder()->exists();
    }

    /**
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @param  (Closure(TSort): mixed)|null  $sort
     * @return list<TResult>
     */
    public function matchingFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null, ?Page $page = null): array
    {
        $query = $this->projected($criteria, $projection);

        $this->applySorting($query, $sort);

        if ($page !== null) {
            $query->limit($page->limit())->offset($page->offset());
        }

        return $this->mapAll($query->get()->all(), $map);
    }

    /**
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @param  (Closure(TSort): mixed)|null  $sort
     * @return TResult|null
     */
    public function findFirstFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null): mixed
    {
        $query = $this->projected($criteria, $projection);

        $this->applySorting($query, $sort);

        $model = $query->first();

        return $model === null ? null : $map($model);
    }

    /**
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @return TResult|null
     *
     * @throws MultipleRecordsFound
     */
    public function findFor(Closure $criteria, Projection $projection, Closure $map): mixed
    {
        $models = $this->projected($criteria, $projection)->limit(2)->get();

        if ($models->count() > 1) {
            throw new MultipleRecordsFound($this->modelClass());
        }

        $model = $models->first();

        return $model === null ? null : $map($model);
    }

    /**
     * Keyset iteration over the qualified primary key; any custom sorting is reset.
     * Correct when there is one row per root key (no JOIN in baseQuery()). The chunk size, the criteria and the presence of the key
     * in the projection are validated at call time, before the first iteration.
     *
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @return Generator<int, list<TResult>>
     *
     * @throws ProjectionMissingPrimaryKey
     */
    public function chunkByCursor(Closure $criteria, Projection $projection, Closure $map, int $size = 1000): Generator
    {
        if ($size < 1) {
            throw new InvalidArgumentException(sprintf('Chunk size must be >= 1, %d given.', $size));
        }

        $template = $this->projected($criteria, $projection);
        $model = $template->getModel();

        if ($projection->isRestricted() && ! $this->projectionHasKey($projection->selectedColumns(), $model)) {
            throw new ProjectionMissingPrimaryKey($this->modelClass(), $model->getKeyName());
        }

        $template->reorder()->orderBy($model->getQualifiedKeyName())->limit($size);

        return $this->cursorChunks($template, $map, $size);
    }

    /**
     * A list with a total; the criteria callback is called once. The total and the page are read with two queries
     * without a shared snapshot. Criteria must not add groupBy/having: count() would be wrong (only
     * WHERE criteria guarantee this).
     *
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @param  (Closure(TSort): mixed)|null  $sort
     * @return PageResult<TResult>
     */
    public function listWithTotal(Closure $criteria, Projection $projection, Closure $map, Page $page, ?Closure $sort = null): PageResult
    {
        $configured = $this->applyCriteria($this->baseQuery(), $criteria);

        $this->applySorting($configured, $sort);

        $total = (clone $configured)->setEagerLoads([])->reorder()->count();

        $items = $this->applyProjection(clone $configured, $projection);

        $items->limit($page->limit())->offset($page->offset());

        return new PageResult($this->mapAll($items->get()->all(), $map), $total, $page);
    }

    /**
     * Grouping with aggregates; the SQL is built from the groupableColumns() whitelist.
     *
     * @template TResult
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Closure(GroupRow): TResult  $map
     * @return list<TResult>
     *
     * @throws NonGroupableColumn
     */
    public function groupFor(Closure $criteria, Grouping $grouping, Closure $map): array
    {
        $this->assertGroupable($grouping);

        $configured = $this->applyCriteria($this->baseQuery(), $criteria);
        $table = $configured->getModel()->getTable();
        $query = $configured->toBase()->reorder();
        $grammar = $query->getGrammar();
        $qualify = static fn (string $column): string => $table.'.'.$column;

        $query->select(array_map($qualify, $grouping->columns));

        foreach ($grouping->aggregates as $aggregate) {
            $argument = $aggregate->column === null ? '*' : $grammar->wrap($qualify($aggregate->column));
            // Only wrapped identifiers and a whitelisted function name are interpolated.
            /** @var literal-string $expression */
            $expression = sprintf(
                '%s(%s%s) as %s',
                strtoupper($aggregate->function),
                $aggregate->distinct ? 'DISTINCT ' : '',
                $argument,
                $grammar->wrap($aggregate->alias),
            );
            $query->selectRaw($expression);
        }

        $query->groupBy(array_map($qualify, $grouping->columns));

        $result = [];

        foreach ($query->get() as $row) {
            /** @var array<string, mixed> $values */
            $values = get_object_vars($row);
            $result[] = $map(new GroupRow($values));
        }

        return $result;
    }

    /**
     * All records of the catalogue through baseQuery(); the access scope applies.
     *
     * @template TResult
     *
     * @param  Projection<TModel>  $projection
     * @param  Closure(TModel): TResult  $map
     * @param  (Closure(TSort): mixed)|null  $sort
     * @return list<TResult>
     */
    public function all(Projection $projection, Closure $map, ?Closure $sort = null): array
    {
        $query = $this->applyProjection($this->baseQuery(), $projection);

        $this->applySorting($query, $sort);

        return $this->mapAll($query->get()->all(), $map);
    }

    /**
     * A single record by primary key. The lookup goes through baseQuery(): a record outside the access scope counts as not found.
     *
     * @param  Projection<TModel>  $projection
     * @return TModel|null
     *
     * @throws ProjectionMissingPrimaryKey
     */
    public function find(int $id, Projection $projection): ?Model
    {
        $query = $this->baseQuery();

        if ($projection->isRestricted() && ! $this->projectionHasKey($projection->selectedColumns(), $query->getModel())) {
            throw new ProjectionMissingPrimaryKey($this->modelClass(), $query->getModel()->getKeyName());
        }

        return $this->applyProjection($query, $projection)->whereKey($id)->first();
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     * @return TBuilder
     */
    protected function matching(Closure $criteria): Builder
    {
        return $this->applyCriteria($this->baseQuery(), $criteria);
    }

    /**
     * The criteria live in a nested group on top of the given query.
     *
     * @param  TBuilder  $query
     * @param  Closure(TCriteria): mixed  $criteria
     * @return TBuilder
     */
    protected function applyCriteria(Builder $query, Closure $criteria): Builder
    {
        return $query->where(
            /** @param  TBuilder  $group */
            function (Builder $group) use ($criteria): void {
                $before = QueryStateGuard::snapshot($group);
                $criteria($this->makeCriteria($group));
                QueryStateGuard::assertOnlyWhereChanged($before, $group);
            },
        );
    }

    /**
     * @param  TBuilder  $query
     * @param  RelationLoad<TModel>  ...$loads
     * @return TBuilder
     */
    protected function withRelations(Builder $query, RelationLoad ...$loads): Builder
    {
        return $query->with(RelationLoads::forModel($this->modelClass())->compile($query, ...$loads));
    }

    /**
     * The sorting is applied to the query itself under QueryStateGuard: only ORDER BY is allowed.
     *
     * @param  TBuilder  $query
     * @param  (Closure(TSort): mixed)|null  $sort
     *
     * @throws LogicException
     */
    private function applySorting(Builder $query, ?Closure $sort): void
    {
        if ($sort === null) {
            return;
        }

        $sorting = $this->makeSorting($query);
        $before = QueryStateGuard::snapshot($query);

        $sort($sorting);

        QueryStateGuard::assertOnlyOrdersChanged($before, $query);
    }

    /**
     * @template TResult
     *
     * @param  TBuilder  $template
     * @param  Closure(TModel): TResult  $map
     * @return Generator<int, list<TResult>>
     *
     * @throws ProjectionMissingPrimaryKey
     */
    private function cursorChunks(Builder $template, Closure $map, int $size): Generator
    {
        $qualifiedKey = $template->getModel()->getQualifiedKeyName();
        $last = null;
        $index = 0;

        do {
            $query = clone $template;

            if ($last !== null) {
                $query->where($qualifiedKey, '>', $last);
            }

            $models = $query->get()->all();

            if ($models === []) {
                return;
            }

            $last = $models[array_key_last($models)]->getKey();

            if ($last === null) {
                throw new ProjectionMissingPrimaryKey($this->modelClass(), $template->getModel()->getKeyName());
            }

            yield $index++ => $this->mapAll($models, $map);
        } while (count($models) === $size);
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Projection<TModel>  $projection
     * @return TBuilder
     */
    private function projected(Closure $criteria, Projection $projection): Builder
    {
        return $this->applyProjection($this->matching($criteria), $projection);
    }

    /**
     * @param  TBuilder  $query
     * @param  Projection<TModel>  $projection
     * @return TBuilder
     */
    private function applyProjection(Builder $query, Projection $projection): Builder
    {
        if ($projection->isRestricted()) {
            $query->select($projection->selectedColumns());
        }

        return $this->withRelations($query, ...$projection->loads());
    }

    /**
     * The key is covered by `*` and `<own table>.*` (`other_table.*` does not count); `table.id as id` is recognised by its name in the result.
     *
     * @param  list<string>  $columns
     * @param  TModel  $model
     */
    private function projectionHasKey(array $columns, Model $model): bool
    {
        foreach ($columns as $column) {
            if (ColumnList::isWildcard($column, $model->getTable()) || ColumnList::resultName($column) === $model->getKeyName()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template TResult
     *
     * @param  array<array-key, TModel>  $models
     * @param  Closure(TModel): TResult  $map
     * @return list<TResult>
     */
    private function mapAll(array $models, Closure $map): array
    {
        $result = [];

        foreach ($models as $model) {
            $result[] = $map($model);
        }

        return $result;
    }

    private function assertGroupable(Grouping $grouping): void
    {
        $allowed = $this->groupableColumns();
        $columns = $grouping->columns;

        foreach ($grouping->aggregates as $aggregate) {
            if ($aggregate->column !== null) {
                $columns[] = $aggregate->column;
            }
        }

        foreach ($columns as $column) {
            if (! in_array($column, $allowed, true)) {
                throw new NonGroupableColumn($this->modelClass(), $column);
            }
        }
    }
}
