# Eloquent Repository

Typed Eloquent repositories with criteria, sorting, projections and guarded mass writes.

[![tests](https://github.com/breekacho0/eloquent-repository/actions/workflows/tests.yml/badge.svg)](https://github.com/breekacho0/eloquent-repository/actions/workflows/tests.yml)
[![static](https://github.com/breekacho0/eloquent-repository/actions/workflows/static.yml/badge.svg)](https://github.com/breekacho0/eloquent-repository/actions/workflows/static.yml)
[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

## The problem

Repositories often take filters as an array of string keys and relations as strings. This shape is common, but
it isn't this package's API:

```php
$orders->matchingFor(['status' => 'paid', 'acount_id' => 7], with: ['paymentAttempts']);
```

Nobody catches the typo in `acount_id`. The result comes back as plain arrays without casts. A bulk `update()`
with an empty filter changes every row. A write can land outside the repository's scope. If callers get the
Eloquent builder instead, they can also call `delete()`, `join()` or `orderBy()` on it, and the repository
can't guarantee anything.

## The solution

You describe what callers may do with ordinary PHP classes. PHPStan checks the calls, and the repository
checks the rest at runtime, most of it before any SQL.

- **Criteria** are classes with one method per allowed filter. They add `WHERE` conditions and nothing else.
- **Sorting** is a class with one method per allowed column. It adds `ORDER BY` and nothing else.
- **Projection** picks the columns and the relations to load. A **mapper** turns each model into the value you
  want to return, usually a DTO.
- **Relations** are typed paths from [`breekacho0/eloquent-relation-paths`](https://github.com/breekacho0/eloquent-relation-paths),
  not strings.
- **Mass writes** (`updateFor()`, `deleteFor()` and so on) refuse an empty filter, accept only `$fillable`
  columns, run in a transaction and stay inside the repository's scope.
- The Eloquent builder never leaves the repository.

The package was extracted from a production Laravel application.

## Requirements

- PHP ^8.3
- Laravel 11.27.1 or later, 12 or 13 (`illuminate/database` and `illuminate/support`)
- `breekacho0/eloquent-relation-paths` ^0.2, installed automatically

The package has no service provider and no config file.

## Installation

The packages aren't on Packagist yet. Composer ignores the `repositories` of a dependency, so your
`composer.json` needs a `vcs` entry for both packages. The `no-api` option makes Composer clone with git, because
the GitHub API rate-limits anonymous requests.

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/breekacho0/eloquent-relation-paths", "no-api": true},
        {"type": "vcs", "url": "https://github.com/breekacho0/eloquent-repository", "no-api": true}
    ]
}
```

```bash
composer require breekacho0/eloquent-repository:^0.2
```

Remove both `vcs` entries once the packages are on Packagist.

## Quick start

Take an `Order` that has many `PaymentAttempt`s. The tables are `orders` (`id`, `account_id`, `status`,
`attempts`) and `payment_attempts` (`id`, `order_id`, `status`, `type`).

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $status
 */
final class Order extends Model
{
    public $timestamps = false;

    protected $fillable = ['account_id', 'status', 'attempts'];

    /** @return HasMany<PaymentAttempt, $this> */
    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'order_id');
    }
}

final class PaymentAttempt extends Model
{
    public $timestamps = false;
}
```

### 1. Write criteria

Criteria list the filters callers may use. Each public method adds one condition and returns `$this`:

```php
use Breekacho0\EloquentRepository\Criteria;
use Illuminate\Database\Eloquent\Builder;

/** @extends Criteria<Builder<Order>> */
final class OrderCriteria extends Criteria
{
    public function accountId(int $id): static
    {
        return $this->where('account_id', $id);
    }

    public function status(?string $status): static
    {
        return $this->ifSet($status, fn (string $s) => $this->where('status', $s));
    }
}
```

`where()` and `whereIn()` are protected helpers that qualify the column with the table name.
`ifSet()` runs the condition only when the value isn't `null`. Use it for optional filters.

### 2. Write sorting

A sorting class lists the columns callers may order by. The caller picks the direction:

```php
use Breekacho0\EloquentRepository\Query\Direction;
use Breekacho0\EloquentRepository\Sorting;

/** @extends Sorting<Builder<Order>> */
final class OrderSorting extends Sorting
{
    public function id(Direction $direction): static
    {
        return $this->by('id', $direction);
    }
}
```

You can skip this step. A repository without sorting doesn't accept a sort argument.

### 3. Write the repository

You declare the types once, in `@extends`. The repository inherits all reads and writes:

```php
use Breekacho0\EloquentRepository\WritableRepository;

/** @extends WritableRepository<Order, Builder<Order>, OrderCriteria, OrderSorting> */
final class OrderRepository extends WritableRepository
{
    protected function newQuery(): Builder
    {
        return Order::query();
    }

    protected function makeCriteria(Builder $builder): OrderCriteria
    {
        return new OrderCriteria($builder);
    }

    protected function makeSorting(Builder $builder): OrderSorting
    {
        return new OrderSorting($builder);
    }
}
```

`newQuery()` is the only required method. Use `Repository` instead of `WritableRepository` when the class
only reads.

### 4. Read

A read takes criteria, a projection and a mapper. Here the mapper is a static factory on a DTO:

```php
use Breekacho0\EloquentRepository\Query\Page;
use Breekacho0\EloquentRepository\Query\Projection;

final readonly class OrderRow
{
    public function __construct(public int $id, public string $status) {}

    public static function fromModel(Order $order): self
    {
        return new self($order->id, $order->status);
    }
}

$orders = new OrderRepository;

$result = $orders->listWithTotal(
    static fn (OrderCriteria $c) => $c->accountId(7)->status('paid'),
    Projection::columns('id', 'status'),
    OrderRow::fromModel(...),
    Page::of(1, 20),
    static fn (OrderSorting $s) => $s->id(Direction::Desc),
);
// PageResult<OrderRow>: $result->items (list<OrderRow>), $result->total, $result->page
```

PHPStan infers `PageResult<OrderRow>` and checks that the closure takes an `OrderCriteria`.

### 5. Write

Mass writes take criteria too. The repository refuses a criteria closure that adds no condition:

```php
$changed = $orders->updateFor(
    static fn (OrderCriteria $c) => $c->accountId(7)->status('new'),
    ['status' => 'paid'],
);
// int: affected rows (changed rows on MySQL, matched rows on SQLite)

$orders->updateFor(static fn (OrderCriteria $c) => $c->status(null), ['status' => 'paid']);
// throws EmptyCriteriaForWrite before any SQL

$orders->updateFor(static fn (OrderCriteria $c) => $c->accountId(7), ['total' => 10]);
// throws NonFillableColumns: `total` isn't in $fillable
```

Single-record writes are `create()`, which takes attributes, and `update()`, `delete()` and `forceDelete()`, which take a primary key.

## Concepts

### Reads

Every repository has these read methods. `$criteria` is `Closure(TCriteria): mixed` and `$map` is
`Closure(TModel): TResult`. [docs/contract.md](docs/contract.md) has the details and edge cases.

| Method | Returns |
|---|---|
| `countFor($criteria)` | `int` |
| `existFor($criteria)` | `bool` |
| `matchingFor($criteria, $projection, $map, $sort = null, $page = null)` | `list<TResult>` |
| `findFirstFor($criteria, $projection, $map, $sort = null)` | `TResult` or `null` |
| `findFor($criteria, $projection, $map)` | `TResult` or `null`. Throws `MultipleRecordsFound` for more than one row. |
| `chunkByCursor($criteria, $projection, $map, $size = 1000)` | `Generator<int, list<TResult>>`, keyset by primary key |
| `listWithTotal($criteria, $projection, $map, $page, $sort = null)` | `PageResult<TResult>` |
| `groupFor($criteria, $grouping, $map)` | `list<TResult>` |
| `all($projection, $map, $sort = null)` | `list<TResult>` |
| `find($id, $projection)` | `TModel` or `null` |

### Relations

A relation is a typed value, not a string. A **segment** describes one relation. A **path** chains segments from
a root model. [eloquent-relation-paths](https://github.com/breekacho0/eloquent-relation-paths) explains both
in full. This package needs only the basics:

```php
use Breekacho0\RelationPaths\RelationSegment;

final class OrderRelations
{
    /** @return RelationSegment<Order, PaymentAttempt> */
    public static function paymentAttempts(): RelationSegment
    {
        return new RelationSegment(Order::class, 'paymentAttempts', PaymentAttempt::class);
    }
}
```

### Projection and mapper

`Projection::columns('id', 'status')` selects columns, and `Projection::all()` selects everything.
`->with(...)` adds relation loads. Pass a segment to load a relation with all its columns, or wrap a segment
or a chained path in `RelationLoad::of()` to pick the columns. This example loads one relation in full and
another with chosen columns:

```php
use Breekacho0\RelationPaths\RelationLoad;

$projection = Projection::columns('id', 'status')
    ->with(OrderRelations::customer())
    ->with(RelationLoad::of(OrderRelations::paymentAttempts())->columns('id', 'order_id', 'status'));
```

To load a nested relation, chain segments with `then()`, for example
`OrderRelations::paymentAttempts()->then(PaymentAttemptRelations::refunds())`. The `customer()` and `refunds()`
segments here are illustrative: define them like `paymentAttempts()` above.

`Projection` is contravariant in its model. A `Projection<Order>` is accepted by an `Order` repository and by a
repository of an `Order` subclass. `Projection::all()` and `Projection::columns()` have no loads, so they fit every
repository. Each `with()` narrows the type to the models where all loads apply. PHPStan rejects a load from a
foreign root, and a subclass-only load on a parent repository.

You list the keys that Eloquent needs to attach each relation, here `id` and `order_id`. If one is missing, you
get `MissingRelationKey` before SQL instead of a silently empty relation.

The mapper turns a model into your result. We recommend a static `fromModel(Order $order)` on the DTO, passed
as a first-class callable (`OrderRow::fromModel(...)`). Don't name it `from`. Spatie Laravel Data, for example,
has a magic `from()` that accepts anything, so PHPStan loses the type.

We recommend that lists always go through the mapper, and that a single model leaves the repository only from
`find()` and `create()`. A method that returns models otherwise must say so in its name and docblock.
The package doesn't enforce this.

#### Typed columns

A column descriptor names a column once, with its owner model and the type of its value. Write one catalog
class per model. Each factory declares the value type that you get after the Eloquent cast:

```php
use Breekacho0\EloquentRepository\Query\Column;

final class OrderColumns
{
    /** @return Column<Order, int> */
    public static function id(): Column
    {
        return Column::int(Order::class, 'id');
    }

    /** @return Column<Order, OrderStatus> */
    public static function status(): Column
    {
        return Column::enum(Order::class, 'status', OrderStatus::class);
    }
}
```

Select the columns with `Projection::forModel(Order::class)->columns(...)`. Read them in the mapper with
`from()`:

```php
$projection = Projection::forModel(Order::class)->columns(OrderColumns::id(), OrderColumns::status());

final class OrderRow
{
    public function __construct(public int $id, public OrderStatus $status) {}

    public static function fromModel(Order $order): self
    {
        return new self(OrderColumns::id()->from($order), OrderColumns::status()->from($order));
    }
}
```

`Column::from()` reads one column of a model. It isn't the `from()` that the mapper rule above warns about.

Mistakes fail in three places:

- PHPStan rejects a column of another model. From level 7 it also rejects a column of a subclass in a parent projection.
- `columns()` throws `ForeignColumn` at runtime when it gets such a column.
- `from()` throws `ColumnNotSelected` when you read a column that the query didn't select.

A JSON column takes `Column::nullableArray()` even when it is `NOT NULL`, because the `array` cast returns `null`
for JSON it can't decode. The [contract](docs/contract.md#typed-columns) has the full list of factories and limits.

### Criteria and query classes

Write the SQL of a condition inside the criteria method. That is enough for most filters. For a condition on a
related record, call `whereHas()` through `$this->builder()`:

```php
public function hasPaymentAttemptWith(string $status, string $type): static
{
    $this->builder()->whereHas(
        OrderRelations::paymentAttempts()->name(),
        static function (Builder $attempts) use ($status, $type): void {
            $attempts->where('status', $status)->where('type', $type);
        },
    );

    return $this;
}
```

This is one method on purpose. Two separate `whereHas()` calls could match different attempts. The name
`hasPaymentAttemptWith()` tells the caller that both values belong to one record.

Add a **query class** when you need the same condition a second time: inside another model's `whereHas()`,
in a second repository, or in code outside repositories. A query class is a custom Eloquent builder for the
model. The criteria method then calls it:

```php
use Breekacho0\RelationPaths\Concerns\QueriesRelationPaths;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** @extends Builder<Order> */
final class OrderQuery extends Builder
{
    /** @use QueriesRelationPaths<Order> */
    use QueriesRelationPaths;

    public function status(string $status): static
    {
        return $this->where($this->qualifyColumn('status'), $status);
    }

    public function hasPaymentAttemptWith(string $status, string $type): static
    {
        return $this->whereHasPath(OrderRelations::paymentAttempts(), static function (Builder $attempts) use ($status, $type): void {
            $attempts->where('status', $status)->where('type', $type);
        });
    }
}

// in Order:
/**
 * @param  QueryBuilder  $query
 */
public function newEloquentBuilder($query): OrderQuery
{
    return new OrderQuery($query);
}

/** @extends Criteria<OrderQuery> */
final class OrderCriteria extends Criteria
{
    public function status(?string $status): static
    {
        return $this->ifSet($status, fn (string $s) => $this->builder()->status($s));
    }
}
```

The repository then names `OrderQuery` where it named `Builder<Order>`: in `@extends` and as the return type of
`newQuery()`. The criteria's public methods stay the same, so callers don't change.

Query methods take strict parameters without `null`, because a query method always adds its condition.
`whereHasPath()` takes a segment or a path, and checks it against the real relations before SQL.

More conventions:

- A filter the scenario requires takes a non-nullable parameter, so a missing value is a type error and not a
  silently wider result.
- An optional filter takes `null` and adds nothing. A filter that means "is NULL" gets its own method, for example
  `withoutPayer()`.
- Call `where()` with `null` and you get Laravel's behavior (`IS NULL`). That is why "is NULL" deserves an
  explicit name.
- For "or", use `anyOf(Closure ...$branches)`. Each branch receives its own criteria object and must add at
  least one condition. An empty branch throws `EmptyCriteriaBranch`, and `anyOf()` with no branches throws
  `EmptyCriteriaGroup`.
- Repeated calls combine with AND. An empty list passed to `whereIn()` matches zero rows. A missing filter
  adds no restriction.
- Criteria never call `select`, `with`, `orderBy`, `limit` or `join`, and never change global scopes. The
  repository takes those as separate arguments: `Projection`, the sort closure and `Page`.

### The runtime check

PHPStan can't see what a criteria method does inside. So the repository snapshots the query state before it
runs your criteria closure and compares afterwards. If a method changed anything except `WHERE`, you get a
`LogicException` before SQL. Sorting gets the same check for `ORDER BY`. The check runs in production too.
It isn't a sandbox. It can't stop SQL that your own method executes.

We recommend a test that calls every public method of your criteria and sorting classes once. A violation then
fails in CI and not in production. The package's own fixtures have such tests.

### Pagination and grouping

`Page::of($page, $perPage)` needs both numbers to be at least 1. `listWithTotal()` calls the criteria closure
once and counts the total without sorting. It reads the total and the page with two queries and no shared
snapshot, so a concurrent write can make them disagree.

`groupFor()` builds a `GROUP BY` from an allow-list. Override `groupableColumns()` to name the columns. The
default is an empty list, so grouping stays off until you opt in.

```php
use Breekacho0\EloquentRepository\Query\Aggregate;
use Breekacho0\EloquentRepository\Query\Grouping;
use Breekacho0\EloquentRepository\Query\GroupRow;

// in OrderRepository
protected function groupableColumns(): array
{
    return ['account_id', 'status'];
}

// anywhere
$rows = $orders->groupFor(
    static fn (OrderCriteria $c) => $c->accountId(7),
    Grouping::by('status')->aggregate(Aggregate::count('total')),
    static fn (GroupRow $row) => [$row->string('status'), $row->int('total')],
);
```

The aggregates are `count`, `countOf`, `countDistinct`, `min`, `max`, `sum` and `avg`. `GroupRow` has typed
getters: `int()`, `nullableInt()`, `float()`, `nullableFloat()`, `string()` and `nullableString()`.

### Scope

A **scope** is a condition the repository always adds, such as "only open orders". Override `baseQuery()`:

```php
protected function baseQuery(): Builder
{
    return $this->newQuery()->where('orders.status', '!=', 'cancelled');
}
```

Reads, `find()` and writes look records up through `baseQuery()`, so a record outside the scope counts as not
found. A scoped write also checks afterwards that the changed rows are still visible through the scope.
Otherwise it rolls back and throws `WriteEscapesScope`. `create()` runs the same check on the new record.
`baseQuery()` must not contain a `JOIN` or a `groupBy`.

### Writes

`WritableRepository` adds mass writes and single-record writes. Mass writes take criteria:

| Method | Notes |
|---|---|
| `updateFor($criteria, array $values, ?Closure $callback = null)` | Keys of `$values` must be in `$fillable`. |
| `incrementFor($criteria, $column, $amount = 1, $extra = [], $callback = null)` | `$column` must be in `incrementableColumns()`. |
| `decrementFor(...)` | Same as `incrementFor()`. |
| `deleteFor($criteria, ?Closure $callback = null)` | Soft-deletes when the model uses `SoftDeletes`. |

Single-record writes are `create(array $attributes, $callback)`, `update(int $id, array $attributes, $callback)`,
`delete(int $id, $callback)` and `forceDelete(int $id, $callback)`.

The guards:

- A criteria closure that adds no condition throws `EmptyCriteriaForWrite` before SQL.
- Columns outside `$fillable` throw `NonFillableColumns`. Extra keys aren't dropped silently, and
  `Model::unguarded()` doesn't change this.
- `incrementFor()` and `decrementFor()` accept only columns from `incrementableColumns()`. The default is none.
  Anything else throws `NonIncrementableColumn`.
- Every write runs in a transaction. An exception rolls it back and is rethrown.
- The `$callback` runs inside the transaction after the write. It receives the affected row count, or the model
  for single-record writes. Return `false` to roll back. A rolled-back `create()` returns `null`, and the other writes
  return `false`.
- Mass writes first lock the matching primary keys (`SELECT id ... FOR UPDATE`), then write by those keys.
  [docs/contract.md](docs/contract.md#mass-writes) explains why.

Mass writes use Eloquent's builder methods, so they fire no model events, run no observers and apply no casts or
mutators. If you need events, write row by row with `create()` and `update()`, or add a service method.

### Services

A **service** holds business logic and calls the repository. `DelegatesToContract` forwards read calls to the
repository, so you don't write a wrapper method for each one. You give it a narrow interface that lists
exactly the reads the service exposes:

```php
use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Closure;
use Breekacho0\EloquentRepository\Query\PageResult;

interface OrderReadsInterface
{
    /**
     * @template TResult
     *
     * @param  Closure(OrderCriteria): mixed  $criteria
     * @param  Projection<Order>  $projection
     * @param  Closure(Order): TResult  $map
     * @param  (Closure(OrderSorting): mixed)|null  $sort
     * @return PageResult<TResult>
     */
    public function listWithTotal(Closure $criteria, Projection $projection, Closure $map, Page $page, ?Closure $sort = null): PageResult;
}

/** @extends WritableRepository<Order, Builder<Order>, OrderCriteria, OrderSorting> */
final class OrderRepository extends WritableRepository implements OrderReadsInterface
{
    // ...
}

/** @mixin OrderReadsInterface */
final class OrderService
{
    use DelegatesToContract;

    public function __construct(private readonly OrderReadsInterface $orders) {}

    protected function repository(): OrderReadsInterface
    {
        return $this->orders;
    }

    protected function delegatedContract(): string
    {
        return OrderReadsInterface::class;
    }
}

$result = $service->listWithTotal(/* criteria, projection, mapper, page */);
// PHPStan reads the signature from @mixin and infers PageResult<TResult>
```

The interface is the only allow-list. A method that isn't in it throws `BadMethodCallException`. An interface that
declares a write method (`updateFor`, `incrementFor`, `decrementFor`, `deleteFor`, `create`, `update`, `delete`,
`forceDelete`) throws `LogicException` on the first call. Writes go through explicit service methods, and the
service gets the repository for them as a separate dependency.

The name check doesn't prove that an interface is read-only. A method called `save()` passes it. Keeping the
interface read-only is up to you and your code review.

### Filters from a form

Your form fields can keep the same names as the filters. A form request holds an explicit map from field name to
a criteria call, and the same for sort values. This is plain Laravel and not part of the package:

```php
use Breekacho0\EloquentRepository\Query\Direction;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OrdersTableRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'max:32'],
            'account_ids' => ['sometimes', 'array'],
            'account_ids.*' => ['integer'],
            'sort' => ['sometimes', Rule::in(array_keys(self::sorts()))],
            'direction' => ['sometimes', Rule::enum(Direction::class)],
        ];
    }

    /** @return Closure(OrderCriteria): mixed */
    public function criteria(): Closure
    {
        $map = [
            'status' => static fn (OrderCriteria $c, mixed $v) => $c->status(is_string($v) ? $v : null),
            'account_ids' => static fn (OrderCriteria $c, mixed $v) => $c->accountIds(
                is_array($v) ? array_values(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $v)) : [],
            ),
        ];
        $input = $this->safe()->only(array_keys($map)); // validated and known fields only

        return static function (OrderCriteria $c) use ($map, $input): void {
            foreach ($input as $field => $value) {
                $map[$field]($c, $value);
            }
        };
    }

    /** @return Closure(OrderSorting): mixed */
    public function sorting(): Closure
    {
        $sorts = self::sorts();
        $apply = $sorts[$this->string('sort', 'id')->value()] ?? $sorts['id'];
        $direction = $this->enum('direction', Direction::class) ?? Direction::Desc;

        // id last: a stable page order when the sorted values repeat
        return static fn (OrderSorting $s) => $apply($s, $direction)->id(Direction::Desc);
    }

    /** @return array<string, Closure(OrderSorting, Direction): OrderSorting> */
    private static function sorts(): array
    {
        return [
            'id' => static fn (OrderSorting $s, Direction $d) => $s->id($d),
        ];
    }
}
```

The example needs `accountIds()` on `OrderCriteria`. It takes `@param list<int> $ids` and calls
`$this->whereIn('account_id', $ids)`.

A new filter takes one rule and one map line. Each line calls a real method, so PHPStan checks the call. Narrow
and convert the value in the map (to a string, an enum, a date or a list of integers), so criteria never see raw
request values. If a command or an export needs the same filters outside HTTP, move the map to a service and let
the request pass it a validated array.

Don't call a criteria method by the field name, like `$c->{$field}($value)`. PHPStan can't see it, the values stay
strings, and anyone can call any public criteria method from the browser, `anyOf()` included.

Decide what an empty selection means. A missing field means "no filter", but an empty list passed to
`accountIds()` returns zero rows. If your form can send an empty list, handle that case in the request.

## Limitations

[docs/contract.md](docs/contract.md#known-limitations) has the full list with reasons. These are the ones you
are most likely to meet:

- **`baseQuery()` must have no `JOIN` or `groupBy`.** Writes and `chunkByCursor()` assume at most one row per
  primary key. A `JOIN`, `from()`, `fromSub()` or `having` counts as a scope, so the scope check runs. With a
  `JOIN` it counts joined rows, and Laravel may not compile a write over `fromSub()` or `having` at all.
- **Mass writes lock rows and load keys into memory.** Each one costs an extra `SELECT ... FOR UPDATE`, and all
  matching keys sit in PHP memory.
- **Mass writes skip events and casts.** See [Writes](#writes).
- **Criteria are checked after they run.** The runtime check doesn't sandbox SQL that your own method executes.
- **By-ID methods take `int $id`.** Mass writes also work with string keys.
- **Polymorphic relations** (`MorphTo`) aren't supported, and column restriction works only for `BelongsTo`,
  `HasOne`, `HasMany` and `BelongsToMany`. These limits come from
  [eloquent-relation-paths](https://github.com/breekacho0/eloquent-relation-paths).
- **Tested on SQLite, plus MySQL 8.4 for mass writes.** Other database engines are untested.

## Documentation

- [Contract](docs/contract.md): signatures, defaults, write guards, MySQL and SQLite differences, limitations
- [Design decisions](docs/decisions.md)
- [Notes for coding agents](AGENTS.md)
- [Relation paths](https://github.com/breekacho0/eloquent-relation-paths)

## Development

```bash
composer install
composer test      # PHPUnit; database tests use in-memory SQLite, the mysql group is excluded
composer analyse   # PHPStan, level max
composer format    # Pint
vendor/bin/phpstan analyse -c phpstan-failures.neon.dist   # wrong projections must still fail
```

The MySQL smoke test covers mass writes. It skips itself unless you point it at a database:

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=testing \
DB_USERNAME=root DB_PASSWORD=secret vendor/bin/phpunit --group mysql
```

CI runs the tests on PHP 8.3, 8.4 and 8.5 against Laravel 11, 12 and 13, with both `--prefer-lowest` and stable
dependencies. It runs the MySQL group on MySQL 8.4 with PHP 8.3 against Laravel 11 and 13. A static job runs
PHPStan, the expected-failure type checks (`phpstan-failures.neon.dist`) and Pint on PHP 8.3 with Laravel 11.

With `--prefer-lowest` on Laravel 11, CI resolves Laravel 11.33.2, not 11.27.1, because of the Testbench 9
constraint. The declared floor stays 11.27.1, because `eloquent-relation-paths` needs
`ServiceProvider::optimizes()`.

## License

MIT, see [LICENSE](LICENSE).
