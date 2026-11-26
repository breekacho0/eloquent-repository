<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke;

use Breekacho0\EloquentRepository\Criteria;
use Illuminate\Database\Eloquent\Builder;

/**
 * Criteria of the MySQL smoke run for mass writes over the real smoke_tasks table.
 *
 * @extends Criteria<Builder<SmokeTask>>
 */
final class SmokeTaskCriteria extends Criteria
{
    public function provider(string $provider): static
    {
        return $this->where('provider', $provider);
    }

    public function status(string $status): static
    {
        return $this->where('status', $status);
    }

    /**
     * EXISTS subquery against the same table (self-relation generatedCopies).
     */
    public function hasActiveGeneratedCopy(): static
    {
        $this->builder()->whereHas('generatedCopies');

        return $this;
    }
}
