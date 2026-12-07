# Contract

This page is the full contract of the package: signatures, defaults, guards and limits. The
[README](../README.md) has a shorter introduction. When this page and the code disagree, the code wins. If you find a mismatch,
open an issue.

## Parts

All classes live in the `Breekacho0\EloquentRepository` namespace.

| Class | Role |
|---|---|
| `Repository` | All reads. |
| `WritableRepository` | Reads plus writes. Extends `Repository`. |
| `Criteria` | Base class for filters. `WHERE` only. |
| `Sorting` | Base class for sort options. `ORDER BY` only. |
| `Query\Projection` | Root columns and relation loads. |
| `Query\Column`, `Query\ColumnProjection` | Typed column descriptors. See [Typed columns](#typed-columns). |
| `Query\Page`, `Query\PageResult` | Page request and page result. |
| `Query\Grouping`, `Query\Aggregate`, `Query\GroupRow` | Grouping input and row access. |
| `Query\Direction` | Enum `Asc` / `Desc`. |
| `Query\NoCriteria`, `Query\NoSorting` | Placeholder types for repositories without criteria or sorting. |
| `Concerns\DelegatesToContract` | Read delegation for services. |
| `Support\QueryStateGuard` | The runtime check behind criteria and sorting. |
| `Exceptions\*` | One class per refusal. |

Relation types (`RelationSegment`, `RelationPath`, `RelationLoad`, `RelationPaths` and so on) come from
[eloquent-relation-paths](https://github.com/breekacho0/eloquent-relation-paths).

## Templates

`Repository` and `WritableRepository` take the same four templates:

```php
/**
 * @template TModel of Model
 * @template TBuilder of Builder<TModel>
 * @template TCriteria of Criteria<TBuilder>
 * @template TSort of Sorting = NoSorting
 */
```

- You must pass `TBuilder` and `TCriteria`. PHPStan ignores a template default that mentions another template.
  A default of `Builder<TModel>` would become `Builder<Model>`, not `Builder<Order>`, so you write both types yourself.
- A repository without criteria names the placeholder: `@extends Repository<Order, Builder<Order>, NoCriteria<Builder<Order>>>`.
- `TSort` defaults to `NoSorting`, so a repository without sorting leaves it out.
- The bound `Criteria<TBuilder>` ties the criteria to the repository's builder. Criteria over another query class
  fail with `generics.notSubtype` in `@extends`.
- You state the types once, in `@extends`. A subclass of a concrete repository inherits them.

## Defaults

All public reads exist on every repository. An unsupported operation refuses through its default. There is no
capability registry.

| Method | Override when | Default |
|---|---|---|
| `newQuery(): Builder` | always (abstract) | none |
| `baseQuery(): Builder` | you need an access scope | `newQuery()` |
| `makeCriteria(Builder $builder): Criteria` | the repository accepts criteria | `LogicException` ("has no criteria") before SQL |
| `makeSorting(Builder $builder): Sorting` | the repository sorts | `LogicException` ("has no sorting") before SQL |
| `groupableColumns(): array` | you need `groupFor()` | `[]`, so `NonGroupableColumn` before SQL |
| `incrementableColumns(): array` (`WritableRepository`) | you need `incrementFor()` or `decrementFor()` | `[]`, so `NonIncrementableColumn` before SQL |

- `makeCriteria()` and `makeSorting()` return `new XCriteria($builder)` and `new XSorting($builder)`. The native
  return type can be the base class or the concrete class. The docblock `@return TCriteria` is inherited.
- For `chunkByCursor()` the "has no criteria" refusal comes at the call, not at the first iteration. For
  `listWithTotal()` the sorting refusal comes before the count.
- `modelClass()` comes from `newQuery()`, so you don't need to override it. `withRelations(TBuilder, RelationLoad ...$loads)`
  (it calls `RelationPaths::with()`) and `matching($criteria)` are protected helpers for your own read methods.
  `matchingFor()` has no lock parameter.
  For a read under a lock, write a named method over `matching()`, run it inside the caller's transaction, sort it
  deterministically and pass the result through a mapper.
- Writes exist only on `WritableRepository`. `Repository` has no `create`, `update`, `delete`, `forceDelete`,
  `updateFor`, `incrementFor`, `decrementFor` or `deleteFor`, and PHPStan reports `method.notFound`. Choose
  `WritableRepository` only when something needs to write.

## Criteria

The caller passes a `Closure(TCriteria): mixed`. For every call the repository creates a fresh criteria object and
runs your closure inside a nested `where(fn ...)` group on top of `baseQuery()`. That is why an `orWhere` can't
cancel the scope. The `Criteria` constructor is public and `final`. That is safe, because the caller has no builder
to pass in.

**Protected helpers** on `Criteria`:

| Helper | Behavior |
|---|---|
| `builder()` | The builder, for cases the helpers don't cover, such as `whereHas()`, `whereHasPath()` or `anyOf()`. |
| `column($name)` | `qualifyColumn()` on the builder. |
| `where($column, $value)` and `where($column, $operator, $value)` | A condition on the qualified column. Two arguments mean equality. `null` behaves as in Laravel (`IS NULL`). |
| `whereIn($column, $values)` | A qualified `whereIn`. Backed enums work as they do in Laravel. |
| `ifSet($value, Closure $apply)` | Runs `$apply` only when `$value !== null`. |

Use `ifSet()` for optional filters. Laravel's `when()` treats `0`, `''` and `false` as "not set" and skips
the filter silently.

The helpers are protected, and the public methods of a `Criteria` or `Sorting` subclass are the allow-list. A
public `where()` or `by()` would let callers filter and sort by any column.

**WHERE only.** A criteria method must not call `select`, `orderBy`, `join`, `with`, `limit`, `distinct` or
`groupBy`. It must not change global scopes (`withoutGlobalScope(s)`, `withGlobalScope`, `withTrashed`,
`onlyTrashed`) and must not register before or after query callbacks. For related records use `whereHas`,
`whereExists` or `whereHasPath()`.

A nested group doesn't enforce this by itself. Laravel keeps only the `WHERE` conditions and eager loads from the
group. It silently drops the rest, such as a `join` or a `select`. So `Repository::applyCriteria()` checks the whole
group at runtime. It takes a
snapshot before the callback and calls `QueryStateGuard::assertOnlyWhereChanged()` after it. Any other change,
including `with()`, a scope change or a `join`, throws `LogicException('Criteria changed non-WHERE query state "..."')`
in every environment.

**`anyOf(Closure ...$branches)`** builds an `OR` group. Each branch receives a new criteria object of the same
class over a fresh `newModelQuery()`. The model's query builder must be the same class as the criteria's
builder, or you get a `LogicException`. With no branches you get `EmptyCriteriaGroup`. A branch that adds no
condition gives `EmptyCriteriaBranch`. Otherwise Laravel would drop the empty group silently, and an `OR` with
an empty branch would narrow instead of widen. `QueryStateGuard` checks each branch like the whole group.

**Naming and semantics:**

- A repeated call adds another condition with `AND`. An empty ID list gives zero rows. A missing filter means no
  restriction.
- A condition on one related record with several parameters is one method, named `has...With(...)`.
  `hasPaymentAttemptWith($status, $type)` means "at least one attempt matches both". Clear domain names such as
  `hasPaidCardPayment()` work as well.
- Name methods after conditions, not operations: `$c->expiredCards()`.
- An optional filter takes `null`. "Is NULL" is a separate explicit method. A filter the scenario requires takes a
  non-nullable parameter, so a missing value is a type error and not a silently wider result.
- A `null` in an `anyOf()` branch that adds nothing still throws `EmptyCriteriaBranch`, and a mass write with
  entirely empty criteria still throws `EmptyCriteriaForWrite`.
- If your input is an array of filters, convert it at the HTTP boundary with an explicit map. Don't dispatch to
  methods by name.

**Query classes.** Add one when a condition is needed a second time (see the README). It is a custom Eloquent
builder, so it has its own `where()` and `qualifyColumn()`, and you don't go through `$this->builder()`. The
move is mechanical: `$this->where('status', $s)` in the criteria becomes
`$this->where($this->qualifyColumn('status'), $s)` in the query class, and the criteria keep `ifSet()` and the
delegation. In a `whereHas()` callback, PHPStan (Laravel 11 and Larastan 3) types the query as `Builder<TRelated>`,
so your own query class can only be confirmed at runtime. The usual pattern is an `instanceof` check that throws
`LogicException`.

Don't add own `where()` or `whereIn()` helpers with automatic qualification to a query class. Those names belong to
`Builder`, and overriding them would change Eloquent for everything that uses the class, relations included.

## Sorting

```php
$items = $orders->matchingFor(
    static fn (OrderCriteria $c) => $c->accountId($id),
    Projection::columns('id', 'status'),
    OrderRow::fromModel(...),
    static fn (OrderSorting $s) => $s->status(Direction::Asc)->id(Direction::Desc),
    Page::of(1, 20),
);
```

- A sorting class extends `Sorting<TBuilder>`. Like `Criteria` it has a `final` public constructor and a
  protected `builder()`. It has one method per allowed column, each with a `Direction` parameter
  (`Asc = 'asc'`, `Desc = 'desc'`). Several columns chain, and the caller sets the order.
- The protected `by($column, Direction)` qualifies the column and adds the `ORDER BY`. `column()` only
  qualifies a name. A public `by()` would let callers sort by anything.
- `matchingFor`, `findFirstFor`, `listWithTotal` and `all` take `?Closure $sort = null`. The repository calls
  `makeSorting()` on the same query and runs your closure under `QueryStateGuard::assertOnlyOrdersChanged()`.
  Only `orders` and `ORDER BY` bindings may change. `orderByRaw` with bindings is fine. Anything else (`where`,
  `join`, `select`, `limit`, eager loads, global scopes) throws `LogicException('Sorting changed non-ORDER query
  state "..."')` before SQL. The check runs in production.
- A sorting class must declare `@extends Sorting<YourQueryOrBuilder>`. PHPStan catches a `TSort` and `TBuilder`
  mismatch only in `makeSorting()` (`new XSorting($builder)` gives `argument.type`), not in
  `@extends Repository<...>`.
- A foreign sorting class, or a sort passed to a repository with `NoSorting`, fails PHPStan with `argument.type`.
  If the types are bypassed, you get `LogicException` ("has no sorting") before SQL.
- `countFor`, `existFor` and the total of `listWithTotal` count without sorting. `chunkByCursor` and `groupFor`
  take no sort and clear the sorting that `baseQuery()` may have.

## Operations

Notation: `$criteria` is `Closure(TCriteria): mixed`, `$projection` is `Projection<TModel>`, `$map` is
`Closure(TModel): TResult` and `$sort` is `(Closure(TSort): mixed)|null`.

```php
// Repository and WritableRepository: reads
countFor(Closure $criteria): int
existFor(Closure $criteria): bool
matchingFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null, ?Page $page = null): array // list<TResult>
findFirstFor(Closure $criteria, Projection $projection, Closure $map, ?Closure $sort = null): mixed // TResult|null
findFor(Closure $criteria, Projection $projection, Closure $map): mixed // TResult|null; more than one row throws MultipleRecordsFound
chunkByCursor(Closure $criteria, Projection $projection, Closure $map, int $size = 1000): Generator // Generator<int, list<TResult>>
listWithTotal(Closure $criteria, Projection $projection, Closure $map, Page $page, ?Closure $sort = null): PageResult
groupFor(Closure $criteria, Grouping $grouping, Closure $map): array // list<TResult>; $map is Closure(GroupRow): TResult
all(Projection $projection, Closure $map, ?Closure $sort = null): array // list<TResult>
find(int $id, Projection $projection): ?Model // TModel|null

// WritableRepository: mass writes; callback is Closure(int): (bool|void)
updateFor(Closure $criteria, array $values, ?Closure $callback = null): int|false
incrementFor(Closure $criteria, string $column, int $amount = 1, array $extra = [], ?Closure $callback = null): int|false
decrementFor(Closure $criteria, string $column, int $amount = 1, array $extra = [], ?Closure $callback = null): int|false
deleteFor(Closure $criteria, ?Closure $callback = null): int|false

// WritableRepository: single-record writes; callback is Closure(TModel): (bool|void)
create(array $attributes, ?Closure $callback = null): ?Model // TModel|null
update(int $id, array $attributes, ?Closure $callback = null): bool
delete(int $id, ?Closure $callback = null): bool
forceDelete(int $id, ?Closure $callback = null): bool
```

- **Argument order.** `Page` is required in `listWithTotal()` and stands before `$sort`. In `matchingFor()` the
  order is the reverse: `$sort`, then `$page`.
- **`chunkByCursor`** clears sorting and walks the qualified primary key in keysets. The key must be in the
  projection: `*`, `<own table>.*`, or a column whose result name is the key (`other.*` doesn't count). Otherwise
  you get `ProjectionMissingPrimaryKey`. The chunk size, the criteria and the key are checked at the call, before
  the first iteration. The size must be at least 1. It is correct only with one row per root key, so
  `baseQuery()` must have no `JOIN` or `groupBy`.
- **`listWithTotal`** calls the criteria closure once. The total ignores sorting and eager loads. The total and the
  page come from one configured query but two statements, without a shared database snapshot.
  Criteria must not add `groupBy` or `having`, which would make `count()` wrong. `WHERE`-only criteria guarantee that.
  `PageResult` has `items`, `total` and `page`. `Page::of(int $page, int $perPage)` needs both at least 1.
- **`groupFor`** supports the `Aggregate` functions `count`, `countOf`, `countDistinct`, `min`, `max`, `sum` and
  `avg`. The repository builds the SQL through the grammar, and every column must be in `groupableColumns()`
  (`NonGroupableColumn`). An alias must match `[a-z_][a-z0-9_]*`, be unique and differ from the grouping columns
  (`InvalidGrouping`, which also covers empty and duplicate grouping columns). `baseQuery()` sorting is cleared,
  because of `ONLY_FULL_GROUP_BY`. `GroupRow` has `int()`, `nullableInt()`, `float()`, `nullableFloat()`,
  `string()` and `nullableString()`. A missing key throws `GroupRowKeyMissing`. A wrong type, or an integer out of
  range, throws `GroupRowTypeMismatch`. `SUM`, `AVG`, `MIN` and `MAX` over a group of only `NULL` return `NULL`,
  so use the nullable getters. There is no `having` and no sorting of groups.
- **`all`** reads the whole `baseQuery()`. It suits small catalogs. The scope applies.
- **`find`** goes through `baseQuery()`. A restricted projection must contain the key, or you get
  `ProjectionMissingPrimaryKey`.

## Mass writes

`updateFor`, `incrementFor`, `decrementFor` and `deleteFor` work like this.

1. **Scope in SQL.** Every write starts from `baseQuery()`.
2. **Empty criteria are refused.** The criteria must raise the number of root `wheres` on that `baseQuery()`
   instance. The scope's own conditions don't count. Otherwise you get `EmptyCriteriaForWrite` before SQL. A
   tautology such as `1 = 1` passes, because a non-empty `WHERE` doesn't prove a business rule.
3. **Allow-lists.** The keys of `$values` and `$extra`, and the attributes of `create` and `update`, must be in
   `$fillable` (`NonFillableColumns`). `Model::unguarded()` doesn't lift this. The `incrementFor` and
   `decrementFor` column must be in `incrementableColumns()` (`NonIncrementableColumn`), and `$amount` must be at
   least 1. An empty `$values` throws `InvalidArgumentException`.
4. **Transaction.** The write runs through `ConnectionInterface::transaction()`. Mass writes, `update`, `delete`
   and `forceDelete` use the connection of `baseQuery()`. `create` uses the connection of the model. Nested
   calls become savepoints, and Laravel handles deadlocks. A write that spans several repositories is atomic only
   inside one transaction on one connection. Open it in the service. There is no guarantee across connections. An exception rolls back and is rethrown. A
   rollback error doesn't hide the original exception.
5. **Callback.** It runs after the operation, inside the transaction. For mass writes it receives the number of
   affected rows, including 0. If the callback returns exactly `false`, the transaction rolls back and the method
   returns `false`. `null` and
   `0` don't roll back. For single-record writes it receives the model. A rolled-back `create()` returns `null`.
6. **Locked keys.** Inside the transaction the repository first runs `SELECT <PK> ... FOR UPDATE` over
   `baseQuery()` plus the criteria. It reads through `toBase()`, so it hydrates no models and fires no
   `retrieved` event. The statement then runs over `baseQuery()` plus those keys, without applying the criteria
   again. That keeps a criteria subquery against the same table out of the `UPDATE` or `DELETE`, which MySQL
   rejects with error 1093. Integer keys go into one statement as literals (`whereIntegerInRaw`), so the
   placeholder limit isn't reached. Other keys go in batches of 1000 in the same transaction. With no keys, the
   statement doesn't run, the result is `0` and the callback receives `0`.
   The cost is an extra `SELECT ... FOR UPDATE` per write and all keys in PHP memory.
   The row set is fixed when the keys are read. Under `READ COMMITTED`, a row that starts to match afterwards
   isn't written. A locked row can't stop matching.
7. **Scope invariant.** When the repository has a scope, `updateFor`, `incrementFor` and `decrementFor` check
   after the statement that all locked rows are still visible through `baseQuery()`. `create` and `update` check
   `baseQuery()->whereKey($key)->exists()` after `save()`. A violation rolls back with `WriteEscapesScope`.
   `deleteFor` doesn't check, because the rows are gone or soft-deleted.
8. **Scope detection.** The repository has a scope when `baseQuery()->toBase()` differs from
   `newQuery()->withoutGlobalScopes(<scopes baseQuery() removed>)->toBase()`. More `WHERE`s means a scope. With an
   equal number, the SQL and the bindings are compared. So `withGlobalScope` and `withTrashed()` plus a `WHERE`
   count as a scope. A `JOIN`, `from`/`fromSub` or `having` in `baseQuery()` also counts as a scope, so the
   scope checks run. They are unreliable then: a `JOIN` counts joined rows, not root rows.
9. **Row lock on single writes.** `update`, `delete` and `forceDelete` read the target in the transaction with
   `lockForUpdate()` and `select(table.*)`. `forceDelete` also finds soft-deleted rows, but only inside the
   scope. A record outside the scope is "not found".

**What mass writes don't do.** They call `Eloquent\Builder::update`, `increment`, `decrement` and `delete`,
which run through `toBase()` without hydrating models. So they fire no model events, run no observers and apply no
casts or mutators to the values you pass. A test (`MassWriteSemanticsTest`) pins the missing events. If you need
events, write row by row with `create` and `update`, or add a service method. Two details:

- `updated_at`: Eloquent adds it on `update`, `increment` and `decrement` when the model has timestamps and you
  didn't pass a value. The package adds nothing itself. You can pass `updated_at` yourself only if it is in
  `$fillable`. When Eloquent adds `updated_at` itself, it runs the value through the model's cast. A value you pass
  goes to SQL unchanged.
- `deleteFor` on a `SoftDeletes` model soft-deletes. Rows stay, `updated_at` is updated, and already deleted rows
  aren't touched. Permanent deletion needs `forceDelete()` by ID. `withTrashed()` in `baseQuery()` makes
  `deleteFor` reach deleted rows, but it doesn't make the deletion permanent.

## Return policy for models

Lists always go through the mapper. We recommend that a single model leaves the repository only from `find` and `create`, and that any other
method returning models (a list or chunks) is explicitly named and documents why. DTOs are plain `readonly`
classes without models or hidden queries. The mapper normalizes
dates explicitly.

**Mapper convention.** Pass a first-class callable of a static factory called `fromModel(TModel $m)`, with a
concrete parameter type: `OrderRow::fromModel(...)`. Use `fromReadRow(...)` when the input is a result row.
Don't name it `from`. Spatie Laravel Data, for example, has a magic `Data::from(mixed ...$payloads)` that accepts
anything, so PHPStan sees a weak type instead of `Closure(TModel): TResult`.

Nothing enforces this. `TResult` may be a `Model`.

## Services

`DelegatesToContract` forwards the read calls of a service to its repository without wrapper methods.

- The service declares `delegatedContract()` (an interface name) and `@mixin` of **the same interface**.
  `repository()` returns an object that implements it.
- The interface declares named repository operations and the shared reads the service needs, with concrete model,
  criteria and sorting types. Copy the shared signatures from `Repository`, replacing `TModel`, `TCriteria` and
  `TSort`, and keep a method-level `@template TResult`. Native types stay as in `Repository`
  (`find(int $id, Projection $projection): ?Model` with `@return Order|null`). PHPStan then infers
  `PageResult<T>`, `list<T>` and `T|null` and the closure parameter types at the call site, with no casts. Put
  only methods with a consumer into the interface.
- `__call` forwards only methods the interface declares (found by reflection and cached per class). A public
  repository method outside the interface, such as `updateFor`, throws `BadMethodCallException`. A class instead
  of an interface, a repository that doesn't implement the interface, and an interface with a write method name
  (`updateFor`, `incrementFor`, `decrementFor`, `deleteFor`, `create`, `update`, `delete`, `forceDelete`) throw
  `LogicException` on the first call. There is no mode where an empty list allows everything. The write-name check ignores case.
- PHPStan takes signatures from `@mixin`. A method outside `@mixin` is `method.notFound`, even though `__call`
  exists. The runtime doesn't check that `@mixin` matches `delegatedContract()`. Code review does.
- The name check isn't a read-only guarantee. `updateStatus` and `save` pass it. A private or protected service
  method named like an interface method isn't hit by an outside call. PHP routes that call to `__call`, which
  forwards it to the repository.
- Writes go through explicit service methods only (business checks, transaction context, result). The service
  gets the repository for them as a separate dependency.
- Plain lists and counters without branching can be called straight from a controller through the delegated
  reads. Branching, composition and writes belong in service methods. Reusable projections are static helpers
  next to the DTO, not service methods.

## MySQL and SQLite

Database tests run on SQLite. A separate smoke test (`tests/MySql/MassWriteMySqlSmokeTest.php`, group `mysql`)
runs mass writes on MySQL 8.4. It uses a neutral table with a self-relation.

Verified on MySQL:

- `UPDATE` returns the number of **changed** rows, while SQLite returns the number of matched rows. Writing a
  value equal to the current one gives 0. The callback gets the same number, and `0` doesn't roll back.
- A criteria subquery against the same table works in `updateFor` with and without a scope, and in `deleteFor`
  with a scope. The statement runs over the locked keys. `incrementFor` and `decrementFor` take the same path
  but weren't run separately.
- Keys from `pluck()` arrive as PHP `int`. 1500 keys went into one `UPDATE` as literals.
- `WriteEscapesScope` rolls back an `UPDATE` that moves rows out of the scope. `deleteFor` with a scope deletes
  only rows in scope. A `false` callback rolls back `updateFor` and `deleteFor`.

Not verified on MySQL:

- Soft deletion. The smoke model has no `SoftDeletes`.
- That InnoDB `FOR UPDATE` also locks rows read by a `whereHas` or `EXISTS` subquery. That needs two connections.
- The 65,535 placeholder limit, and the batches of 1000 for non-integer keys. The smoke table has an integer key.
  The batches run on SQLite in `StringKeyMassWriteTest`.

A deadlock in a nested transaction isn't retried inside the savepoint. Laravel's `connection->transaction()`
rethrows the `DeadlockException`, with the original exception as `previous`, into the outer transaction.

## Typed columns

A `Column<TModel, TValue>` describes one column: the owner model, the name and the type of the value you read.
You group the descriptors of a model in a catalog class with one static method per column.

**`Column`**

- `TModel` is contravariant, so a column of a parent model applies to its subclasses. `TValue` is covariant.
- You create a column only through a factory, and the factory sets `TValue`. The constructor is private.
  Factories take `(class-string<Model> $model, string $name)`. `enum()` and `nullableEnum()` take a third
  argument, the enum class. It only infers the type and isn't used at runtime.
- `model()` returns the owner as `class-string<Model>`. `name()` returns the column name.
- `from(Model $row)` reads through `getAttribute()`, so the model cast applies. A selected `NULL` reads as `null`.
  If the column isn't among the model attributes, it throws `ColumnNotSelected`.

| Factory | `TValue` |
|---|---|
| `int`, `nullableInt` | `int`, `int\|null` |
| `string`, `nullableString` | `string`, `string\|null` |
| `bool`, `nullableBool` | `bool`, `bool\|null` |
| `float`, `nullableFloat` | `float`, `float\|null` |
| `floatOrString` | `float\|string` |
| `dateTime`, `nullableDateTime` | `CarbonInterface`, `CarbonInterface\|null` |
| `nullableArray` | `array<array-key, mixed>\|null` |
| `enum`, `nullableEnum` | `TEnum`, `TEnum\|null` (`TEnum of BackedEnum`) |

There is no `array()` factory. The `array` cast returns `null` for JSON it can't decode, so a JSON column takes
`nullableArray()` even when it is `NOT NULL`. Valid scalar JSON, such as `"x"` or `5`, reads as a scalar: the
declared type assumes the column stores arrays.

Use `floatOrString()` when a numeric column can read as either type, for example a `DECIMAL` column without a
cast, or a column whose type differs between drivers.

**Value type rule.** `TValue` is the type after the Eloquent cast. If the model has no cast for the column,
`TValue` is the type that the driver returns. With `pdo_mysql` on PHP 8.1 and later, integer columns read as
`int`, `DOUBLE` and `FLOAT` as `float`, and `DECIMAL`, text and date columns as `string`. A nullable column takes
the nullable factory. `dateTime()` declares `CarbonInterface`, which holds until `Date::useClass()` swaps the date
class for a non-Carbon one.

**`Projection::forModel(string $model)`** returns `ColumnProjection<TRoot>`. The `ColumnProjection` constructor is
public but `@internal`: call `forModel()`.

**`ColumnProjection::columns(Column ...$columns)`** returns `Projection<TRoot>` with the column names.

- The root is a class in the first call, and each column must fit `Column<TRoot, mixed>`.
- A column of a parent applies to a subclass root. A column of a foreign model is a PHPStan error. A column of a
  subclass of the root is an error from level 7. At runtime `columns()` throws `ForeignColumn` before any query.
- An empty list selects all columns, like `Projection::columns()`.

**Exceptions**

- `ColumnNotSelected` (`LogicException`) has the public properties `column` and `model`. The message is
  `Column "<column>" is not among the selected attributes of "<model>".`
- `ForeignColumn` (`InvalidArgumentException`). The message is
  `Column "<column>" of "<columnModel>" does not apply to "<root>".`

[Known limitations](#known-limitations) lists the limits of typed columns.

## Known limitations

**Types**

- PHPStan can't tell a base class from a subclass in some relation-path pairs and lets them through as "maybe".
  The runtime rejects them before SQL. See
  [eloquent-relation-paths](https://github.com/breekacho0/eloquent-relation-paths/blob/main/docs/relation-paths.md#static-analysis-limits).
- `Projection<TModel>` is contravariant. `with()` returns `Projection<TModel&TLoad>`, so a foreign root intersects
  to `never` and no repository accepts it. PHPStan before 2.4.0 has a false positive here: one `with()` call that
  mixes a segment or a path with a `RelationLoad` infers the segment's root and rejects a subclass-only load.
  PHPStan 2.4.0 accepts the call. On an older version, wrap every argument in `RelationLoad::of()`. Two separate
  `with()` calls also work, and they are safe for `Projection`, because `with()` only collects loads and runs no SQL.
- A hand-written docblock that narrows a path from a subclass root to a parent root isn't checked by PHPStan.
  The runtime check of the root still rejects it before SQL.
- A `class-string<Model>` root infers `Model`, and `new` on an abstract class fails with a PHP `Error` before
  SQL, not with `InvalidRelationPath`.
- A segment consistency test catches drift between a declared segment and the model's relation. It doesn't prove
  that foreign and local keys are right, that scopes or extra constraints inside the relation are right, or that
  the declarations are complete.
- The relation name inside a segment factory is a string. The resolver and your segment tests catch a typo, not
  PHPStan.
- A `whereHas()` and `whereHasPath()` callback is typed `Builder<TRelated>`. A query class there is confirmed
  only at runtime.
- You copy the shared-read signatures into service interfaces by hand. PHP catches a drift of native types.
  A drift of docblock generics shows up only in a type test through the service and in review.

**Typed columns**

- PHPStan can't prove that a column is in a given `SELECT`. `from()` checks it at runtime.
- A subclass column in a parent projection passes PHPStan up to level 6, because a parent "may be" a
  subclass. From level 7, PHPStan reports it (`argument.type`). Up to level 6, `ForeignColumn` rejects it at runtime.
- The descriptor knows the original column only. After an alias (`other.id AS id`) it doesn't apply.
- A read inside a model method (`$this->slug`) doesn't go through a descriptor.
- A `WHERE` condition takes only the column name from a descriptor. The type of the operand can differ from the
  type you read, so the criteria method sets it.
- Typed columns cover the root model only. Relation loads still take column names as strings.

**Criteria and the runtime check**

- Tautological criteria (`1 = 1`) pass the empty-criteria check.
- `QueryStateGuard` checks the whole criteria group, each `anyOf()` branch and each sort (`ORDER BY` only). Its
  snapshot covers `wheres`, `columns`, `orders`, `joins`, `limit` and `offset`, `groups`, `havings`, `distinct`,
  `unions` with their orders, limit and offset, `aggregate`, `lock`, `from`, `groupLimit`, `indexHint`, `WHERE`
  and `ORDER BY` bindings, before and after query callbacks, eager loads, and global `scopes` and
  `removedScopes`. The check runs after your callback. It isn't a sandbox and doesn't stop SQL your callback
  runs itself. Query callbacks are compared by identity, so a criteria method that registers one throws.

**Scope detection**

- A `JOIN`, `from`/`fromSub` or `having` in `baseQuery()` counts as a scope, so the `WriteEscapesScope` check
  runs. With a `JOIN` it counts joined rows, not root rows. Laravel may not compile a write over `fromSub()` or
  `having` at all. A false positive "scope" is stricter, so it is safe.
- `baseQuery()` must have no `JOIN` or `groupBy`. Writes and `chunkByCursor()` assume one row per primary key.

**Eloquent and tests**

- Laravel enables its lazy-loading guard only when a query hydrates more than one row. A test with
  `Model::preventLazyLoading()` doesn't catch lazy loading on a single-row read. Check loaded relations or the
  query count there.
- Polymorphic relations aren't supported (`MorphTo` throws `InvalidRelationPath`). Column restriction works only
  for `BelongsTo`, `HasOne`, `HasMany` and `BelongsToMany`.
- `ColumnList::resultName()` drops the table qualifier, so `other.id` counts as the key `id`. That is a false
  positive for "key present". An alias without `as` (`id key`) isn't recognized, and you get an error before
  SQL, which is a safe failure.
- The rollback error path (the original exception survives when `rollBack` fails) and a `DeadlockException` with
  the original as `previous` are in the code but untested.
- By-ID methods take `int $id`. Mass writes also work with string keys.
