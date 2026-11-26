<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Sorting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Placeholder TSort for repositories without sorting; it is never instantiated
 * (makeSorting() throws LogicException by default).
 *
 * @extends Sorting<Builder<Model>>
 */
final class NoSorting extends Sorting {}
