<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

/**
 * A delegation contract that wrongly declares a write method next to a read one;
 * DelegatesToContract must reject it.
 */
interface WriteCapableContractInterface
{
    public function countFor(int $accountId): int;

    public function updateFor(int $accountId, string $status): int;
}
