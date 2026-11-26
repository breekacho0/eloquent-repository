<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\RelationPaths\RelationLoad;
use Illuminate\Database\Eloquent\Model;

/**
 * The root columns and the relations to load. An empty column list means all columns.
 *
 * @template-covariant TModel of Model
 */
final readonly class Projection
{
    /**
     * @param  list<string>  $columns
     * @param  list<RelationLoad<TModel>>  $loads
     */
    private function __construct(private array $columns, private array $loads) {}

    /**
     * @return Projection<never>
     */
    public static function all(): self
    {
        /** @var Projection<never> $projection */
        $projection = new self([], []);

        return $projection;
    }

    /**
     * @return Projection<never>
     */
    public static function columns(string ...$columns): self
    {
        /** @var Projection<never> $projection */
        $projection = new self(array_values($columns), []);

        return $projection;
    }

    /**
     * PHPStan rejects a load from a foreign root; mixed roots at level 5
     * pass as "maybe" and are rejected at runtime by the root check in RelationLoads before SQL.
     *
     * @template TLoad of Model
     *
     * @param  RelationLoad<TLoad>  ...$loads
     * @return Projection<TModel|TLoad>
     */
    public function with(RelationLoad ...$loads): self
    {
        return new self($this->columns, array_values([...$this->loads, ...$loads]));
    }

    /**
     * @return list<string>
     */
    public function selectedColumns(): array
    {
        return $this->columns;
    }

    public function isRestricted(): bool
    {
        return $this->columns !== [];
    }

    /**
     * @return list<RelationLoad<TModel>>
     */
    public function loads(): array
    {
        return $this->loads;
    }
}
