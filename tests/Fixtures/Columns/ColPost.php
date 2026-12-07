<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Columns;

use Illuminate\Database\Eloquent\Model;

/**
 * Type fixture: a model with casts for the id, bool, float, array, datetime and enum columns.
 */
class ColPost extends Model
{
    protected $table = 'col_posts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'int',
            'is_pinned' => 'bool',
            'rating' => 'float',
            'meta' => 'array',
            'published_at' => 'datetime',
            'status' => ColStatus::class,
        ];
    }
}
