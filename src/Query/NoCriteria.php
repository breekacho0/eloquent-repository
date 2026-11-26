<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Criteria;
use Illuminate\Database\Eloquent\Builder;

/**
 * Placeholder TCriteria for repositories without criteria; it is never instantiated
 * (makeCriteria() throws LogicException by default).
 *
 * @template TBuilder of Builder
 *
 * @extends Criteria<TBuilder>
 */
final class NoCriteria extends Criteria {}
