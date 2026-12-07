<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Columns;

use Breekacho0\EloquentRepository\Query\Column;
use Carbon\CarbonInterface;

/**
 * The column catalog of ColPost: each factory declares the type of the value.
 */
final class ColPostColumns
{
    /**
     * @return Column<ColPost, int>
     */
    public static function id(): Column
    {
        return Column::int(ColPost::class, 'id');
    }

    /**
     * @return Column<ColPost, bool>
     */
    public static function isPinned(): Column
    {
        return Column::bool(ColPost::class, 'is_pinned');
    }

    /**
     * @return Column<ColPost, float>
     */
    public static function rating(): Column
    {
        return Column::float(ColPost::class, 'rating');
    }

    /**
     * @return Column<ColPost, array<array-key, mixed>|null>
     */
    public static function meta(): Column
    {
        return Column::nullableArray(ColPost::class, 'meta');
    }

    /**
     * @return Column<ColPost, CarbonInterface|null>
     */
    public static function publishedAt(): Column
    {
        return Column::nullableDateTime(ColPost::class, 'published_at');
    }

    /**
     * @return Column<ColPost, ColStatus>
     */
    public static function status(): Column
    {
        return Column::enum(ColPost::class, 'status', ColStatus::class);
    }
}
