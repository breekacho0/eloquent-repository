<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

/**
 * @template TResult
 */
final readonly class PageResult
{
    /**
     * @param  list<TResult>  $items
     */
    public function __construct(public array $items, public int $total, public Page $page) {}
}
