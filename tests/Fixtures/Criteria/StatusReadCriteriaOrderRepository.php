<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Closure;

class StatusReadCriteriaOrderRepository extends PaginatedCriteriaOrderRepository implements CriteriaOrderStatusReadRepositoryInterface
{
    public function statusOf(int $id): ?string
    {
        $status = $this->baseQuery()->whereKey($id)->value('status');

        return $status === null ? null : (string) $status;
    }

    public function statusesFor(int $accountId, Closure $map): array
    {
        return array_values(array_map(
            static fn (mixed $status): mixed => $map((string) $status),
            $this->baseQuery()->accountId($accountId)->orderBy('id')->pluck('status')->all(),
        ));
    }
}
