<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Closure;

interface CriteriaOrderStatusReadsInterface
{
    public function statusOf(int $id): ?string;

    /**
     * @template TResult
     *
     * @param  Closure(string): TResult  $map
     * @return list<TResult>
     */
    public function statusesFor(int $accountId, Closure $map): array;
}
