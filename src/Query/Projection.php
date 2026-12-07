<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationLoadable;
use Illuminate\Database\Eloquent\Model;

/**
 * The root columns and the relations to load. An empty column list means all columns.
 *
 * TModel is contravariant: Projection<Post> applies to Post and its subclasses. Projection<Model> has no loads and applies to every model.
 *
 * @template-contravariant TModel of Model
 */
final readonly class Projection
{
    /**
     * @param  list<string>  $columns
     * @param  list<RelationLoad<TModel>>  $loads
     */
    private function __construct(private array $columns, private array $loads) {}

    /**
     * @return Projection<Model>
     */
    public static function all(): self
    {
        /** @var Projection<Model> $projection */
        $projection = new self([], []);

        return $projection;
    }

    /**
     * @return Projection<Model>
     */
    public static function columns(string ...$columns): self
    {
        /** @var Projection<Model> $projection */
        $projection = new self(array_values($columns), []);

        return $projection;
    }

    /**
     * Starts a projection from column descriptors: Projection::forModel(Order::class)->columns(OrderColumns::id()).
     *
     * @template TRoot of Model
     *
     * @param  class-string<TRoot>  $model
     * @return ColumnProjection<TRoot>
     */
    public static function forModel(string $model): ColumnProjection
    {
        return new ColumnProjection($model);
    }

    /**
     * Takes a segment, a path or a load. The result applies only where every load applies:
     * TModel&TLoad. Unrelated roots intersect to never, and no repository accepts Projection<never>.
     *
     * @template TLoad of Model
     *
     * @param  RelationLoadable<TLoad>  ...$loads
     * @return Projection<TModel&TLoad>
     */
    public function with(RelationLoadable ...$loads): self
    {
        /** @var list<RelationLoad<TModel&TLoad>> $merged RelationLoad is contravariant: each load applies to TModel&TLoad */
        $merged = array_values([
            ...$this->loads,
            ...array_map(static fn (RelationLoadable $load): RelationLoad => $load->toLoad(), $loads),
        ]);

        return new self($this->columns, $merged);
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
