# Agent instructions

Guidance for coding agents and humans who work on or with `breekacho0/eloquent-repository`. The package builds
on [`breekacho0/eloquent-relation-paths`](https://github.com/breekacho0/eloquent-relation-paths). Relation
segments, paths, loads and the metadata cache belong there, not here.

## Using the package

- Give each repository one root model. Read other models only through relation paths, `whereHas()`, `EXISTS`
  subqueries or typed eager loads. Don't run independent queries against foreign models inside criteria, helpers or
  mappers. Let a service combine two independent reads.
- Pick the base class by need. Use `Repository` for reads and `WritableRepository` only when something writes.
- Declare the types once, in `@extends Repository<TModel, TBuilder, TCriteria, TSort>` (or `WritableRepository`).
  You must pass `TBuilder` and `TCriteria`. A repository without criteria passes `NoCriteria<Builder<YourModel>>`. A
  repository without sorting leaves `TSort` out.
- Put the SQL of a condition inside the criteria method, over a plain `Builder<TModel>`. Add a query class only
  when a second place needs the same condition. Then the criteria delegate to it.
- Criteria add `WHERE` only. Don't call `select`, `with`, `orderBy`, `limit`, `join` or `groupBy`, and don't
  change global scopes. Pass those as `Projection`, the sort closure and `Page`. The runtime check throws
  `LogicException` before SQL if you break this.
- Sorting adds `ORDER BY` only. Add one method per allowed column, each with a `Direction` parameter.
- Keep the helpers (`where()`, `whereIn()`, `ifSet()`, `column()`, `by()`) protected. A public method is part of
  the allow-list that callers can use.
- Use `ifSet()` for optional filters. Don't use `when()`, because it treats `0`, `''` and `false` as "not set".
- Name a condition on one related record `has...With(...)` and keep it one method.
- Map form input with an explicit map from field to criteria call. Don't call methods by a string from the
  request.
- Pass a first-class callable `Dto::fromModel(...)` as the mapper. Don't name it `from`.
- Return DTOs, scalars or `null`. We recommend that a model leaves the repository only from `find()` and
  `create()`, or from a method that is named and documented for it.
- Pass a segment to `Projection::with()` to load a relation with all columns. Use `RelationLoad::of(segment)` to pick
  columns, and `then()` to chain segments. Don't build paths with `RelationPath::from()`: it's deprecated.
- Name a column once in a catalog class per model, with `Column` factories. Build projections with
  `Projection::forModel(Order::class)->columns(...)` and read in the mapper with `OrderColumns::status()->from($order)`.
  A JSON column takes `Column::nullableArray()` even when it is `NOT NULL`.
- Put the keys needed to attach a relation into the projection columns. Otherwise you get `MissingRelationKey`.
- Keep `baseQuery()` free of `JOIN`, `groupBy`, `from()`, `fromSub()` and `having`. Writes and
  `chunkByCursor()` assume one row per primary key, and the scope check isn't reliable with `JOIN`, `from()`,
  `fromSub()` or `having`.
- Mass writes don't fire model events and don't apply casts. Use `create()` and `update()` or a service method if you
  need events.
- Give a service a narrow read interface and use `DelegatesToContract`, with `@mixin` of the same interface. Put no
  write method in that interface. Write through explicit service methods.
- Open the database transaction around several repositories in the service, not in a repository. A repository
  locks only its own root rows, and atomicity across repositories needs one connection.
- For a read under a lock, write a named method over the protected `matching()`. `matchingFor()` has no lock option.

## Working on the package

```bash
composer test      # PHPUnit; database tests use in-memory SQLite, the mysql group is excluded
composer analyse   # PHPStan level max
composer format    # Pint
vendor/bin/phpstan analyse -c phpstan-failures.neon.dist   # expected type failures
```

Run all four before you finish. The MySQL smoke test needs a database:
`DB_CONNECTION=mysql DB_HOST=... DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... vendor/bin/phpunit --group mysql`.
You don't need it for most changes. Run it after you touch mass writes.

CI runs the tests on PHP 8.3, 8.4 and 8.5 against Laravel 11, 12 and 13 (lowest and stable), the MySQL group on
Laravel 11 and 13, PHPStan, the expected-failure checks and Pint on PHP 8.3 with Laravel 11. With `--prefer-lowest` on
Laravel 11, CI
resolves 11.33.2, not the declared floor 11.27.1, because of the Testbench 9 constraint.

Layout:

- `src/Repository.php`, `src/WritableRepository.php`: reads, and the write guards and transactions.
- `src/Criteria.php`, `src/Sorting.php`: the base classes with their protected helpers.
- `src/Query/`: `Projection`, `Page`, `PageResult`, `Grouping`, `Aggregate`, `GroupRow`, `Direction`,
  `NoCriteria`, `NoSorting`.
- `src/Support/QueryStateGuard.php`: the snapshot and the WHERE-only and ORDER-only checks.
- `src/Concerns/DelegatesToContract.php`: service delegation.
- `src/Exceptions/`: one class per refusal.
- `tests/Type/` and `tests/TypeFailures/`: PHPStan type tests. Each line in `TypeFailures` carries a
  `@phpstan-ignore` that must match an error, so a clean run of `phpstan-failures.neon.dist` proves every expected
  failure still fails. Add a case there when you change the `Projection` types.
- `tests/Fixtures/`: `CriteriaOrder*` (criteria, query class, sorting, repositories, service interfaces),
  `PaymentAttempt`, `Services/`, `StringKey/` and `MySqlSmoke/`. Use them as reference usage.

Rules:

- PHPStan at level max is part of the contract. Don't loosen a generic or add an ignore to make a call site
  pass. The existing ignores carry a reason.
- The runtime refusals are part of the contract: empty criteria, non-fillable columns, non-incrementable columns,
  scope escape and non-WHERE or non-ORDER changes. Every new public method of a criteria or sorting fixture needs
  a case in the coverage tests (`CriteriaWhereOnlyCoverageTest`, `SortingOrderOnlyCoverageTest`).
- Keep `QueryStateGuard`'s snapshot complete. When you add a query state that a criteria method could change, add
  it to the snapshot.
- Mass writes must keep using locked keys (`SELECT <PK> ... FOR UPDATE`, then a write by those keys). Don't
  apply the criteria again in the statement.
- Tests with a database use in-memory SQLite and live in `tests/Database/`. MySQL-only behavior goes into the
  `mysql` group (`tests/MySql/`). Keep fixtures small.
- Update `CHANGELOG.md` and the docs in `docs/` when behavior changes. When code and `docs/contract.md`
  disagree, fix the doc.
- Commit messages follow Conventional Commits.
