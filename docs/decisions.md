# Design decisions

Short records of why the package works the way it does, and what we rejected. Each section covers one
decision. Decisions about relation paths and the metadata cache live in
[eloquent-relation-paths](https://github.com/breekacho0/eloquent-relation-paths/blob/main/docs/decisions.md).

## Callers compose queries from criteria

Callers pass criteria closures to the repository. One set of conditions then serves `countFor`, the list,
`existFor` and cursor iteration. We rejected "one repository method per scenario". It turns every
combination of filters into a private method. Named repository methods still make sense for result shapes that
stay stable.

## Criteria add only WHERE

Projection, sorting, page and result type are separate arguments. Inside a nested `where(fn ...)` group,
Laravel moves `WHERE` conditions and eager loads to the outer query. It silently drops `select`, `orderBy`,
`join`, `distinct` and `limit`. Also, `count()` with `distinct` and `*` builds `count(*)` without `DISTINCT`, and
`chunkById` appends its own ordering after yours, which loses or duplicates rows.

We rejected one callback for conditions, `select`, `with` and sorting. It can't give those guarantees.

## Real methods, not `__call()`

Criteria are classes with real methods that apply immediately. This removes string dispatch and the gap between
docblocks and runtime. Each call adds its condition at once, so calling a method twice adds two `AND` conditions.

We rejected `@method` and `__call()` criteria, and a callback format that mixes two protocols.

## Reads in the base class, writes in a subclass

`Repository` has all reads. `WritableRepository` adds writes. An earlier design used one opt-in trait per
capability (filtering, pagination, grouping, by-ID access), a contract interface per trait and a service
trait per contract. Each capability needed about three artifacts for the same guarantees, and the types repeated
in `@extends`, every `@use`, `@implements` and the service.

Now the types appear once, in `@extends`. The cost is that every repository has every read, including reads it
doesn't need. An unsupported operation refuses at runtime through its default (`makeCriteria()` and
`makeSorting()` throw `LogicException`, `groupableColumns()` and `incrementableColumns()` return `[]`).
PHPStan also catches criteria and sorting without support through `NoCriteria` and `NoSorting`. Grouping without
an allow-list is caught only at runtime. Writes stay separate by type, because `Repository` doesn't have them.

We rejected keeping the traits (ceremony without a new guarantee) and a capability registry (a new mechanism in
place of the ones we removed).

## All four templates are explicit

The templates are `TModel`, `TBuilder of Builder<TModel>`, `TCriteria of Criteria<TBuilder>` and
`TSort of Sorting = NoSorting`. PHPStan ignored defaults that refer to other templates.
`TBuilder = Builder<TModel>` and `TCriteria = NoCriteria<TBuilder>` resolved from their bounds
(`Builder<Model>`), not from the `TModel` you pass. A repository over a concrete model then failed with
`generics.notSubtype`. With explicit parameters there are no errors. Only `TSort` keeps a default, because it
doesn't refer to another template.

The price is a long `@extends` for a repository without criteria. We rejected defaults for `TBuilder` and
`TCriteria`, because they silently give the wrong type.

## SQL lives in criteria by default

A criteria method writes its condition itself, over a plain `Builder<TModel>`. Add a query class (a custom builder
for the model, named `*Query`) when a second place needs the condition: a nested `whereHasPath()` of another
model, a second repository, or code outside repositories. Move the method into the query class, and the criteria
delegate to it.

Before this, every condition needed a delegate and a query class per model. For conditions that one repository
uses, that was ceremony. We also rejected a mandatory query class. We named query classes `*Query` and not
`*Builder`, because `Builder` already means "page builder" or "document builder" in many applications.

We rejected a direct callback over the custom builder. It opens `select()`, sorting and even `delete()` and
`update()` on the live connection while conditions are built. Larastan 3 can't infer the custom builder inside
a `whereHas` closure (Laravel 11 types it as `Builder<TRelated>`), so a query class there is checked by
`instanceof` at runtime.

## `Criteria` has a public final constructor

The builder never leaves the repository, so a caller has nothing to pass in. A private factory would add a
mechanism without a benefit.

## `anyOf()` refuses empty branches

`addNestedWhereQuery()` skips an empty group silently. `anyOf(A, empty)` would narrow to `A`, but an `OR` with an
empty branch means "no restriction". So no branches throws `EmptyCriteriaGroup`, and an empty branch throws
`EmptyCriteriaBranch`.

## The WHERE-only check runs in production

`QueryStateGuard` throws on a non-`WHERE` change in every environment. There is no log-only mode. It checks the
whole criteria group, because Laravel moves `with()` out of a nested group and drops `join` and scope changes
silently. A coverage test that calls each public method with one set of arguments can't see branches.
The snapshot includes global scopes, `groupLimit`, `indexHint`, union and aggregate state and query callbacks.

The guard isn't a sandbox and runs after the callback. The price is two snapshots per read with criteria. We
optimize the snapshot only after measuring. We rejected relying on the coverage test alone.

## Sorting is a class

`Sorting` follows `Criteria`: a `final` public constructor, a protected `builder()`, one method per allowed
column with a `Direction` parameter. Reads take `?Closure $sort`, and the repository applies it under
`assertOnlyOrdersChanged()`.

Tables sort by a chosen column and direction, and by several columns. An enum needed one case per pair and
couldn't take a `?sort=` value from a request. The price is one sorting class per repository.

We rejected the enum, keeping both mechanisms, and sorting inside `Criteria`. A nested group silently drops
`orderBy`, and `countFor`, `chunkByCursor` and the total of `listWithTotal` must count without sorting.

## Results: DTO by default

A mapper turns each model into a DTO, a scalar or `null`. We recommend that a single model leaves the repository only from `find()` and `create()`.
Other methods that return models must be named for it. Nothing enforces this.

We rejected array hydration (`toArray()` then `fromArray()`). It loses casts, such as UTC dates or an `array` cast.
We also rejected `Collection<int, TModel>` as the default result, a mandatory abstract DTO and a shared
`Reader<TResult>`. There is no common behavior, and the method defines the result type.

The mapper is a first-class callable of `fromModel(TModel $m)` with a concrete parameter type. We rejected `from`,
because Spatie Laravel Data has a magic `Data::from(mixed ...$payloads)` that gives PHPStan only a weak type.

## Optional filters are nullable methods

`null` means "filter not set", checked once inside the criteria method. Mapping a filter DTO to criteria is one
chain of calls with no `if`. "Is NULL" is a separate method.

We rejected automatic mapping of DTO fields to methods by attributes or strings. It brings back string dispatch
and loses static checks. For the same reason we rejected a shared "request key to criteria method" module and
calling methods by field name. A form request returns a criteria closure from an explicit map instead, over
`safe()->only(...)`, and converts each value in the map.

## Writes are guarded, not absent

Safety comes from the guards, not from missing generic methods: scope in SQL, the empty-criteria check, strict
allow-lists, a transaction and the scope invariant. Named business operations remain a fine pattern for a complex
scope or a concurrency policy.

- **Empty-criteria check.** Counting every `WHERE` would include the scope. A mistyped filter key plus a
  non-empty scope would then write to the unfiltered set. The package counts only the conditions that the
  criteria added.
- **Strict `$fillable`.** An extra key is an exception, not a silent drop as in Eloquent mass assignment.
- **`incrementableColumns()`** instead of `$fillable` for counters. It mirrors `groupableColumns()` and doesn't
  depend on mass assignment. Otherwise you would widen `$fillable` just for counters.
- **`groupFor()` takes a fixed set of `Aggregate` functions and a column allow-list.** The alternative was a
  heuristic over substrings that passes a caller's string to `DB::raw()`. `having` and sorting of groups wait
  for a consumer.
- **`listWithTotal()` calls the criteria closure once**, so the count and the list can't use different filters.
  We don't promise one database snapshot for the two statements.

## Mass writes go through locked keys

`updateFor`, `incrementFor`, `decrementFor` and `deleteFor` always lock the matching keys first
(`SELECT <PK> ... FOR UPDATE` over `baseQuery()` plus the criteria), then write over `baseQuery()` plus those
keys, without the criteria. Integer keys go into one statement, and other keys go in batches of 1000. With no keys,
the statement doesn't run and the result is `0`. The empty-criteria check, the allow-lists, the transaction, the
callback and the scope invariant stay as they were.

The reason is a MySQL 8.4 smoke run. `updateFor` without a scope and `deleteFor` with a scope failed with error
1093 when the criteria had a `whereHas` against the same table. One rule replaces two branches, and the behavior
is the same on MySQL and SQLite. The price is an extra `SELECT ... FOR UPDATE` and all keys in PHP memory.

We rejected locking keys only for `deleteFor` with a scope. `updateFor` without a scope would still fail, and
there would be two branches with different SQL. We also rejected documenting the limit only. That moves the
workaround to every consumer.

## Scope detection compares `toBase()` queries

The repository has a scope when `baseQuery()->toBase()` narrows `newQuery()->withoutGlobalScopes(<scopes that
baseQuery() removed>)->toBase()`. It compares the `WHERE` count first and the SQL and bindings when the counts are
equal. A simpler comparison missed the case where `baseQuery()` removed a global scope and added its own `WHERE`
(`withTrashed()` plus a condition). `JOIN`, `from` and `having` count as a scope, but the check isn't reliable with them. An explicit scope contract for
writes was considered and deferred.

## `modelClass()` comes from `newQuery()`

`modelClass()` is `$this->newQuery()->getModel()::class`. It isn't abstract or static. The model class used to be
written in two places, in `modelClass()` and in `newQuery()`. Now there is one source, and PHPStan keeps checking
`newQuery(): TBuilder`.

We rejected a default `newQuery()` built from `static::modelClass()::query()`. Its type is only `Builder<TModel>`,
so you need an unchecked cast to reach `TBuilder`.

## Services get a narrow interface

The repository interface that a service receives declares exactly what the service exposes: named operations and
the shared reads it needs, with concrete model, criteria and sorting types and a method-level `@template TResult`.
The repository implements the shared reads with inherited methods. The service declares `delegatedContract()` and
`@mixin` of the same interface, and `DelegatesToContract` forwards only those names.

Per-capability read proxies exposed a whole capability at once and needed a contract with the same generics. A
narrow interface exposes only what is used. The price is that shared signatures are copied by hand with concrete
types. A type test through the service and code review catch drift.

We rejected giving the service the whole repository (it opens writes) and a transparent `__call` proxy with an
empty allow-list (it forwards any public method, writes included, and keeps two diverging sources of truth).

## Composite conditions are named `has...With`

A condition on one related record with several parameters is named `hasPaymentAttemptWith($status, $type)`. The
name says that the parameters belong to one record, and the singular means "at least one matching attempt exists".
Clear domain names such as `hasPaidCardPayment()` also work. We rejected a threshold like "two or more
conditions means `has...With`". The number of `WHERE` conditions doesn't carry the meaning. No test checks names.

## Typed columns take two calls

You write `Projection::forModel(Order::class)->columns(OrderColumns::id())`. With one call that takes the class
and the columns, PHPStan infers the root as a union of the class model and the column models. A foreign column
then passes at level 5, because "maybe" is enough. We also tried a conditional type, which lets a foreign column
among own columns through, and an invariant `TModel`, which rejects a mix of parent and subclass columns.
In two calls the first call fixes the root, and the call checks each column against it.

## Value types come from factories

A column gets its value type from a factory such as `Column::int()` or `Column::nullableBool()`. We rejected one
`Column::of()` with a value template. PHPStan can't infer a type that no parameter carries.

## Typed columns cover the root only

Descriptors apply to the columns of the root model. Relation loads still take column names as strings in
`RelationLoad::columns()`. We rejected typed relation columns for now. They need the owner model of each
relation segment, and the root case already gives the main guarantee.

## JSON columns are nullable

There is no `Column::array()`. The `array` cast returns `null` for JSON it can't decode, so even a `NOT NULL`
column can read as `null`. A JSON column takes `nullableArray()`. We rejected a non-null factory that would
promise a type the cast doesn't keep.

## Not taken from Doctrine

- Doctrine Collections `Criteria`. This package has its own `Criteria` over the Eloquent builder.
- Unit of Work and identity map. Eloquent has none, so writes stay explicit.
- Magic `findBy*` methods. Methods here are typed and explicit.
- Hydration modes. The mapper defines the result.
- Entity inheritance. Models are Eloquent models, and subclasses go through relation segments.

## Deferred

- Generators for `*Relations` classes and criteria. The repetition doesn't yet justify a tool and its upkeep.
  Tests check correctness whichever way you write the code. Delegates for criteria need no generator, because
  the SQL sits in the criteria method.
- A custom PHPStan rule against string relation names in builders. We'll revisit it if string literals show up.
- `having` and sorting for `groupFor()`, until a consumer needs them.
- An explicit scope contract for writes, instead of detecting the scope from `WHERE`.
