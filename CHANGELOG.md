# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/).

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

[0.1.0]: https://github.com/breekacho0/eloquent-repository/releases/tag/v0.1.0
