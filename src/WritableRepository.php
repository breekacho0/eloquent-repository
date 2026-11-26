<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository;

use Breekacho0\EloquentRepository\Exceptions\EmptyCriteriaForWrite;
use Breekacho0\EloquentRepository\Exceptions\NonFillableColumns;
use Breekacho0\EloquentRepository\Exceptions\NonIncrementableColumn;
use Breekacho0\EloquentRepository\Exceptions\WriteEscapesScope;
use Breekacho0\EloquentRepository\Query\NoSorting;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * A repository with writes: the reads from Repository, mass writes by criteria and operations on a single record
 * by primary key. The lookup goes through baseQuery(), so the repository's access scope applies: a record
 * outside the scope counts as not found. The transaction of a mass write and of update/delete/forceDelete is opened
 * on the baseQuery() connection, and that of create on the connection of the model being saved. The callback is called after
 * the operation has run; `false` rolls the change back; an exception rolls it back and is rethrown.
 *
 * @template TModel of Model
 * @template TBuilder of Builder<TModel>
 * @template TCriteria of Criteria<TBuilder>
 * @template TSort of Sorting = NoSorting
 *
 * @extends Repository<TModel, TBuilder, TCriteria, TSort>
 */
abstract class WritableRepository extends Repository
{
    /**
     * Counter columns allowed for incrementFor/decrementFor. They are not tied to `$fillable`.
     *
     * @return list<string>
     */
    protected function incrementableColumns(): array
    {
        return [];
    }

    /**
     * Mass update. The keys of `$values` and `$extra` must be in `$fillable` (extra keys
     * are not dropped silently as Eloquent's mass assignment would do; they raise NonFillableColumns before SQL).
     * The callback is called after the query with the number of affected rows (including 0); `false` rolls the transaction back.
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  array<string, mixed>  $values
     * @param  Closure(int): (bool|void)|null  $callback
     *
     * @throws EmptyCriteriaForWrite
     * @throws NonFillableColumns
     * @throws WriteEscapesScope
     */
    public function updateFor(Closure $criteria, array $values, ?Closure $callback = null): int|false
    {
        $query = $this->writeQuery($criteria, 'update');

        if ($values === []) {
            throw new InvalidArgumentException('Values for update must not be empty.');
        }

        $this->assertFillable(array_keys($values));

        return $this->writeByKeys($query, 'update', static fn (Builder $q): int => $q->update($values), $callback);
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  array<string, mixed>  $extra
     * @param  Closure(int): (bool|void)|null  $callback
     *
     * @throws EmptyCriteriaForWrite
     * @throws NonFillableColumns
     * @throws NonIncrementableColumn
     */
    public function incrementFor(Closure $criteria, string $column, int $amount = 1, array $extra = [], ?Closure $callback = null): int|false
    {
        $query = $this->writeQuery($criteria, 'increment');
        $this->assertStep($amount);
        $this->assertIncrementable($column);
        $this->assertFillable(array_keys($extra));

        return $this->writeByKeys($query, 'increment', static fn (Builder $q): int => $q->increment($column, $amount, $extra), $callback);
    }

    /**
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  array<string, mixed>  $extra
     * @param  Closure(int): (bool|void)|null  $callback
     *
     * @throws EmptyCriteriaForWrite
     * @throws NonFillableColumns
     * @throws NonIncrementableColumn
     */
    public function decrementFor(Closure $criteria, string $column, int $amount = 1, array $extra = [], ?Closure $callback = null): int|false
    {
        $query = $this->writeQuery($criteria, 'decrement');
        $this->assertStep($amount);
        $this->assertIncrementable($column);
        $this->assertFillable(array_keys($extra));

        return $this->writeByKeys($query, 'decrement', static fn (Builder $q): int => $q->decrement($column, $amount, $extra), $callback);
    }

    /**
     * Models with SoftDeletes are soft-deleted, as in Eloquent Builder::delete().
     * The callback is called after the query with the number of affected rows (including 0); `false` rolls the transaction back.
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @param  Closure(int): (bool|void)|null  $callback
     *
     * @throws EmptyCriteriaForWrite
     */
    public function deleteFor(Closure $criteria, ?Closure $callback = null): int|false
    {
        $query = $this->writeQuery($criteria, 'delete');

        // Eloquent Builder::delete() is forwarded to the query builder and returns the affected row count.
        return $this->writeByKeys($query, 'delete', static fn (Builder $q): int => (int) $q->delete(), $callback); // @phpstan-ignore cast.int
    }

    /**
     * The criteria live in a nested group on top of baseQuery(); Laravel does not add an empty group,
     * so a growth in the number of root conditions means the criteria added at least one condition.
     *
     * @param  Closure(TCriteria): mixed  $criteria
     * @return TBuilder
     *
     * @throws EmptyCriteriaForWrite
     */
    private function writeQuery(Closure $criteria, string $operation): Builder
    {
        $query = $this->baseQuery();
        $scopeConditions = count($query->getQuery()->wheres);

        $this->applyCriteria($query, $criteria);

        if (count($query->getQuery()->wheres) <= $scopeConditions) {
            throw EmptyCriteriaForWrite::for($operation, $this->modelClass());
        }

        return $query;
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function allIntegers(array $values): bool
    {
        foreach ($values as $value) {
            if (! is_int($value)) {
                return false;
            }
        }

        return true;
    }

    private function assertStep(int $amount): void
    {
        if ($amount < 1) {
            throw new InvalidArgumentException(sprintf('Step must be >= 1, %d given.', $amount));
        }
    }

    /**
     * Any mass write (scoped or not) first locks and pins the keys of the matching rows inside the transaction:
     * `SELECT <PK> ... FOR UPDATE` over baseQuery() + the criteria. Then the statement runs over baseQuery() + the list
     * of keys without applying the criteria again, so a criteria subquery against the same table does not end up
     * in the UPDATE/DELETE (MySQL error 1093). An empty key set: the statement is not executed, the result is 0, and the callback
     * is called with 0. For update/increment/decrement with a scope (see isScoped()) it is then checked that the rows
     * are still in the scope; otherwise the transaction is rolled back and WriteEscapesScope is thrown.
     * Integer keys are inlined as literals (whereIntegerInRaw) in a single statement, so the MySQL
     * placeholder limit is never reached; other keys are processed in batches of 1000 in the same transaction.
     * baseQuery() must not contain a JOIN: the keys are read from the qualified primary key.
     * The keys are read through toBase(): models are not hydrated and the `retrieved` event is not fired.
     * The transaction is opened on the connection of the query itself.
     *
     * @param  TBuilder  $query
     * @param  Closure(TBuilder): int  $statement
     * @param  Closure(int): (bool|void)|null  $callback
     *
     * @throws WriteEscapesScope
     */
    private function writeByKeys(Builder $query, string $operation, Closure $statement, ?Closure $callback): int|false
    {
        $verifyScope = $operation !== 'delete' && $this->isScoped();

        return $this->runInTransaction($query->getQuery()->getConnection(), function () use ($query, $operation, $statement, $verifyScope): int {
            $key = $query->getModel()->getQualifiedKeyName();
            /** @var list<mixed> $ids */
            $ids = $query->clone()->lockForUpdate()->toBase()->pluck($key)->all();

            if ($ids === []) {
                return 0;
            }

            $integers = $this->allIntegers($ids);
            $affected = 0;

            foreach ($integers ? [$ids] : array_chunk($ids, 1000) as $chunk) {
                $affected += $statement($this->baseQueryForKeys($key, $chunk, $integers));

                if ($verifyScope && $this->baseQueryForKeys($key, $chunk, $integers)->count() !== count($chunk)) {
                    throw WriteEscapesScope::for($operation, $this->modelClass());
                }
            }

            return $affected;
        }, $callback);
    }

    /**
     * @param  list<mixed>  $keys
     * @return TBuilder
     */
    private function baseQueryForKeys(string $key, array $keys, bool $integers): Builder
    {
        $query = $this->baseQuery();

        return $integers ? $query->whereIntegerInRaw($key, $keys) : $query->whereIn($key, $keys);
    }

    private function assertIncrementable(string $column): void
    {
        if (! in_array($column, $this->incrementableColumns(), true)) {
            throw new NonIncrementableColumn($this->modelClass(), $column);
        }
    }

    /**
     * The keys of `$attributes` must be in `$fillable`; a violation raises NonFillableColumns before SQL.
     * If the repository has an access scope, it is checked inside the transaction after the insert that the record
     * falls into it; otherwise the transaction is rolled back and WriteEscapesScope is thrown. The callback receives the saved model;
     * `false` (like cancelling the saving event) rolls the insert back, and the method returns null.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Closure(TModel): (bool|void)|null  $callback
     * @return TModel|null
     *
     * @throws NonFillableColumns
     * @throws WriteEscapesScope
     */
    public function create(array $attributes, ?Closure $callback = null): ?Model
    {
        $this->assertFillable(array_keys($attributes));

        $model = $this->newQuery()->getModel()->newInstance();
        $model->fill($attributes);

        $created = $this->runInTransaction(
            $model->getConnection(),
            fn (): Model|false => $model->save() ? $this->assertInScope($model, 'create') : false,
            $callback,
        );

        return $created === false ? null : $created;
    }

    /**
     * The record is looked up through baseQuery() with a lock inside the transaction; a missing record yields false.
     * The keys of `$attributes` are checked against `$fillable` before SQL. After saving it is checked
     * that the record is still in the scope (otherwise rollback and WriteEscapesScope). The callback receives the updated
     * model; `false` (like cancelling the saving event) rolls the change back.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Closure(TModel): (bool|void)|null  $callback
     *
     * @throws NonFillableColumns
     * @throws WriteEscapesScope
     */
    public function update(int $id, array $attributes, ?Closure $callback = null): bool
    {
        $this->assertFillable(array_keys($attributes));

        return $this->runInTransaction(
            $this->baseQuery()->getQuery()->getConnection(),
            function () use ($id, $attributes): Model|false {
                $model = $this->lockedTarget($id);

                if ($model === null) {
                    return false;
                }

                $model->fill($attributes);

                return $model->save() ? $this->assertInScope($model, 'update') : false;
            },
            $callback,
        ) !== false;
    }

    /**
     * Models with SoftDeletes are soft-deleted; an already deleted record counts as not found.
     * The record is read inside the transaction with a lock. The callback is called after the deletion and receives
     * the deleted model; `false` (like cancelling the deleting event) rolls the deletion back.
     *
     * @param  Closure(TModel): (bool|void)|null  $callback
     */
    public function delete(int $id, ?Closure $callback = null): bool
    {
        return $this->runInTransaction(
            $this->baseQuery()->getQuery()->getConnection(),
            function () use ($id): Model|false {
                $model = $this->lockedTarget($id);

                return $model !== null && $model->delete() === true ? $model : false;
            },
            $callback,
        ) !== false;
    }

    /**
     * Permanent deletion; the record is looked up inside the repository scope, including soft-deleted ones.
     * The callback and locking semantics are the same as in delete().
     *
     * @param  Closure(TModel): (bool|void)|null  $callback
     */
    public function forceDelete(int $id, ?Closure $callback = null): bool
    {
        return $this->runInTransaction(
            $this->baseQuery()->getQuery()->getConnection(),
            function () use ($id): Model|false {
                $model = $this->lockedTarget($id, true);

                return $model !== null && $model->forceDelete() === true ? $model : false;
            },
            $callback,
        ) !== false;
    }

    /**
     * The write target: root columns only (a JOIN in baseQuery() cannot overwrite the key), with a row lock.
     * A scoped baseQuery() used for writes must not contain a JOIN.
     *
     * @return TModel|null
     */
    private function lockedTarget(int $id, bool $withTrashed = false): ?Model
    {
        $query = $this->baseQuery();

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->select($query->getModel()->qualifyColumn('*'))->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * Scope invariant: the saved record must be visible through baseQuery().
     *
     * @param  TModel  $model
     * @return TModel
     *
     * @throws WriteEscapesScope
     */
    private function assertInScope(Model $model, string $operation): Model
    {
        if ($this->isScoped() && ! $this->baseQuery()->whereKey($model->getKey())->exists()) {
            throw WriteEscapesScope::for($operation, $this->modelClass());
        }

        return $model;
    }

    /**
     * There is an access scope if baseQuery() narrows newQuery(). The reference is built from newQuery() without the global scopes
     * that baseQuery() removed (`withTrashed()`, `withoutGlobalScope()`), so a removed and an added WHERE do not
     * cancel each other out. The queries are compared after toBase(): first the number of WHEREs (withGlobalScope from baseQuery() gives
     * more), then, if equal, the SQL and the bindings (a model scope replaced by another with the same number of WHEREs).
     * A JOIN, from()/fromSub() or having also changes the SQL, so it counts as a scope and the checks run. Their
     * result is unreliable then: a JOIN counts joined rows, not root rows. Keep baseQuery() WHERE-only.
     */
    private function isScoped(): bool
    {
        $base = $this->baseQuery();
        $baseQuery = $base->toBase();
        $reference = $this->newQuery()->withoutGlobalScopes($base->removedScopes())->toBase();

        if (count($baseQuery->wheres) !== count($reference->wheres)) {
            return count($baseQuery->wheres) > count($reference->wheres);
        }

        return $baseQuery->toSql() !== $reference->toSql() || $baseQuery->getBindings() !== $reference->getBindings();
    }

    /**
     * The transaction is opened through ConnectionInterface::transaction() on the given connection, so
     * nested transactions (savepoints) and deadlocks are handled by Laravel. The operation returns a result or
     * `false` (rejected); the callback is called after it with the result, and `false` rolls the transaction back.
     * Exceptions roll the transaction back and are rethrown; the original exception takes precedence over a rollback error.
     *
     * @template TResult
     *
     * @param  Closure(): (TResult|false)  $operation
     * @param  Closure(TResult): (bool|void)|null  $callback
     * @return TResult|false
     */
    private function runInTransaction(ConnectionInterface $connection, Closure $operation, ?Closure $callback): mixed
    {
        $rejected = new class extends LogicException
        {
            public ?Throwable $original = null;
        };

        try {
            return $connection->transaction(static function () use ($operation, $callback, $rejected): mixed {
                try {
                    $result = $operation();
                    $accepted = $result !== false && ($callback === null || $callback($result) !== false);
                } catch (Throwable $e) {
                    $rejected->original = $e;

                    throw $e;
                }

                if (! $accepted) {
                    throw $rejected;
                }

                return $result;
            });
        } catch (Throwable $e) {
            if ($e === $rejected) {
                return false;
            }

            // A rollback error does not hide the original exception; Laravel's DeadlockException keeps it as previous.
            $original = $rejected->original;

            if ($original !== null && $e !== $original && $e->getPrevious() !== $original) {
                throw $original;
            }

            throw $e;
        }
    }

    /**
     * The `Model::unguarded()` mode does not make columns acceptable.
     *
     * @param  list<string>  $columns
     *
     * @throws NonFillableColumns
     */
    private function assertFillable(array $columns): void
    {
        $model = new ($this->modelClass());
        $rejected = array_values(array_filter($columns, static fn (string $column): bool => ! in_array($column, $model->getFillable(), true)));

        if ($rejected !== []) {
            throw new NonFillableColumns($this->modelClass(), $rejected);
        }
    }
}
