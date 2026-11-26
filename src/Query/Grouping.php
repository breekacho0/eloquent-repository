<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Exceptions\InvalidGrouping;

final readonly class Grouping
{
    /**
     * @param  list<string>  $columns
     * @param  list<Aggregate>  $aggregates
     */
    private function __construct(public array $columns, public array $aggregates) {}

    public static function by(string ...$columns): self
    {
        if ($columns === []) {
            throw InvalidGrouping::emptyColumns();
        }

        $columns = array_values($columns);

        foreach ($columns as $index => $column) {
            if (in_array($column, array_slice($columns, 0, $index), true)) {
                throw InvalidGrouping::duplicateColumn($column);
            }
        }

        return new self($columns, []);
    }

    public function aggregate(Aggregate ...$aggregates): self
    {
        $merged = $this->aggregates;

        foreach ($aggregates as $aggregate) {
            if (in_array($aggregate->alias, $this->columns, true)) {
                throw InvalidGrouping::aliasEqualsColumn($aggregate->alias);
            }

            foreach ($merged as $existing) {
                if ($existing->alias === $aggregate->alias) {
                    throw InvalidGrouping::duplicateAlias($aggregate->alias);
                }
            }

            $merged[] = $aggregate;
        }

        return new self($this->columns, $merged);
    }
}
