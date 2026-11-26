<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<PaymentAttempt>
 */
final class PaymentAttemptQuery extends Builder
{
    public function status(string $status): static
    {
        return $this->where($this->qualifyColumn('status'), $status);
    }

    public function type(string $type): static
    {
        return $this->where($this->qualifyColumn('type'), $type);
    }
}
