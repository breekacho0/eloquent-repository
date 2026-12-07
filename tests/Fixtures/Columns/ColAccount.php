<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Columns;

use Illuminate\Database\Eloquent\Model;

/**
 * Type fixture: a model unrelated to ColPost.
 */
final class ColAccount extends Model
{
    protected $table = 'col_accounts';
}
