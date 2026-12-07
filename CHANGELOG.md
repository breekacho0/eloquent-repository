# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [0.2.0] - 2026-12-07

`Projection` takes relation segments, and its model type is contravariant.

### Added

- `Projection::with()` accepts a segment, a path or a load (`RelationLoadable`). You can pass a segment directly,
  without `RelationPath::from()`.
- Typed column descriptors: `Column` factories (`int`, `string`, `bool`, `float`, `floatOrString`, `dateTime`,
  `nullableArray`, `enum` and nullable variants), `Projection::forModel(Order::class)->columns(...)` and
  `Column::from($model)`.
  PHPStan rejects a column of a foreign model, and `ForeignColumn` and `ColumnNotSelected` fail at runtime.
- Type tests for `Projection` and a type-failure suite, `phpstan-failures.neon.dist`, which proves that a foreign
  root or a subclass-only load on a parent repository still fails PHPStan.
- PHP 8.5 in the CI matrix.

### Changed

- `Projection<TModel>` is contravariant. A `Projection<Order>` fits an `Order` repository and its subclasses.
  `Projection::all()` and `Projection::columns()` return `Projection<Model>`, which fits every repository.
- `Projection::with()` returns `Projection<TModel&TLoad>`. Loads from unrelated roots intersect to `never`, and
  PHPStan rejects them at the call site.
- `Repository::withRelations()` loads through `RelationPaths::with()`.
- Requires `breekacho0/eloquent-relation-paths` ^0.2.

## [0.1.0] - 2026-11-26

First release, extracted from a production Laravel application.

### Added

- `Repository` with all reads: `countFor`, `existFor`, `matchingFor`, `findFirstFor`, `findFor`, `chunkByCursor`,
  `listWithTotal`, `groupFor`, `all` and `find`.
- `WritableRepository` with mass writes (`updateFor`, `incrementFor`, `decrementFor`, `deleteFor`) and writes by
  primary key (`create`, `update`, `delete`, `forceDelete`).
- `Criteria` and `Sorting` base classes. A runtime check (`QueryStateGuard`) allows only `WHERE` changes in
  criteria and only `ORDER BY` changes in sorting.
- `Projection`, `Page`, `PageResult`, `Grouping`, `Aggregate`, `GroupRow`, `Direction`, `NoCriteria` and `NoSorting`.
- Write guards: empty-criteria refusal, `$fillable` and `incrementableColumns()` allow-lists, one transaction
  per write, locked primary keys for mass writes and a scope invariant (`WriteEscapesScope`).
- `DelegatesToContract` trait for services, with a narrow interface as the only allow-list.
- Exceptions for each refusal, in the `Exceptions` namespace.
- Requires PHP ^8.3, Laravel 11.27.1+, 12 or 13, and `breekacho0/eloquent-relation-paths` ^0.1. Tested on PHP 8.3 and
  8.4, on SQLite, and on MySQL 8.4 for mass writes. PHPStan analysis at level max.

### Compatibility

- No changes are needed for Laravel 12 or 13.

[0.2.0]: https://github.com/breekacho0/eloquent-repository/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/breekacho0/eloquent-repository/releases/tag/v0.1.0
