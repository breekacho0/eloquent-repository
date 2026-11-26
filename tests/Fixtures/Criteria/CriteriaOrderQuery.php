<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Breekacho0\RelationPaths\Concerns\QueriesRelationPaths;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * @extends Builder<CriteriaOrder>
 */
final class CriteriaOrderQuery extends Builder
{
    /** @use QueriesRelationPaths<CriteriaOrder> */
    use QueriesRelationPaths;

    public function accountId(int $id): static
    {
        return $this->where($this->qualifyColumn('account_id'), $id);
    }

    public function hasPaymentAttemptWith(string $status, string $type): static
    {
        return $this->whereHas(CriteriaOrderRelations::paymentAttempts()->name(), static function (Builder $query) use ($status, $type): void {
            /** @var Builder<*> $query */
            if (! $query instanceof PaymentAttemptQuery) {
                throw new LogicException('PaymentAttempt must use PaymentAttemptQuery.');
            }

            $query->status($status)->type($type);
        });
    }

    public function status(string $status): static
    {
        return $this->where($this->qualifyColumn('status'), $status);
    }

    public function type(string $type): static
    {
        return $this->where($this->qualifyColumn('type'), $type);
    }
}
