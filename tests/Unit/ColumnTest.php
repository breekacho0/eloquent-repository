<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Exceptions\ColumnNotSelected;
use Breekacho0\EloquentRepository\Exceptions\ForeignColumn;
use Breekacho0\EloquentRepository\Query\Column;
use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColAccount;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColBackendPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPost;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColPostColumns;
use Breekacho0\EloquentRepository\Tests\Fixtures\Columns\ColStatus;
use Carbon\CarbonInterface;
use PHPUnit\Framework\TestCase;

final class ColumnTest extends TestCase
{
    public function test_selected_null_reads_as_null(): void
    {
        $post = (new ColPost)->setRawAttributes(['meta' => null], true);

        self::assertNull(ColPostColumns::meta()->from($post));
    }

    public function test_missing_column_throws_with_column_and_model(): void
    {
        $post = (new ColPost)->setRawAttributes(['id' => 5], true);

        try {
            ColPostColumns::isPinned()->from($post);
            self::fail('ColumnNotSelected expected');
        } catch (ColumnNotSelected $e) {
            self::assertSame('is_pinned', $e->column);
            self::assertSame(ColPost::class, $e->model);
            self::assertSame('Column "is_pinned" is not among the selected attributes of "'.ColPost::class.'".', $e->getMessage());
        }
    }

    public function test_casts_are_kept(): void
    {
        $post = (new ColPost)->setRawAttributes(['id' => '5', 'is_pinned' => 0, 'rating' => '4.5'], true);

        self::assertSame(5, ColPostColumns::id()->from($post));
        self::assertFalse(ColPostColumns::isPinned()->from($post));
        self::assertSame(4.5, ColPostColumns::rating()->from($post));
    }

    public function test_enum_array_and_datetime_read_through_model_cast(): void
    {
        // The datetime cast takes its format from the connection unless the model sets one.
        $post = (new ColPost)->setDateFormat('Y-m-d H:i:s')->setRawAttributes([
            'status' => 'published',
            'meta' => '{"tags":["news"]}',
            'published_at' => '2026-12-04 10:00:00',
        ], true);

        self::assertSame(ColStatus::Published, ColPostColumns::status()->from($post));
        self::assertSame(['tags' => ['news']], ColPostColumns::meta()->from($post));

        $publishedAt = ColPostColumns::publishedAt()->from($post);

        self::assertInstanceOf(CarbonInterface::class, $publishedAt);
        self::assertSame('2026-12-04 10:00:00', $publishedAt->format('Y-m-d H:i:s'));
    }

    public function test_array_cast_reads_undecodable_json_as_null(): void
    {
        $post = (new ColPost)->setRawAttributes(['meta' => '{broken'], true);

        self::assertNull(ColPostColumns::meta()->from($post));
    }

    public function test_projection_selects_column_names(): void
    {
        $projection = Projection::forModel(ColPost::class)->columns(ColPostColumns::id(), ColPostColumns::status());

        self::assertSame(['id', 'status'], $projection->selectedColumns());
    }

    public function test_empty_column_list_selects_all_columns(): void
    {
        $projection = Projection::forModel(ColPost::class)->columns();

        self::assertSame([], $projection->selectedColumns());
        self::assertFalse($projection->isRestricted());
    }

    public function test_projection_accepts_parent_column_for_subclass(): void
    {
        $projection = Projection::forModel(ColBackendPost::class)->columns(ColPostColumns::id());

        self::assertSame(['id'], $projection->selectedColumns());
    }

    public function test_projection_rejects_foreign_column(): void
    {
        $this->expectException(ForeignColumn::class);
        $this->expectExceptionMessage('Column "id" of "'.ColAccount::class.'" does not apply to "'.ColPost::class.'".');

        // @phpstan-ignore argument.type
        Projection::forModel(ColPost::class)->columns(ColPostColumns::id(), Column::int(ColAccount::class, 'id'));
    }

    public function test_projection_rejects_subclass_column_for_parent(): void
    {
        $this->expectException(ForeignColumn::class);

        // @phpstan-ignore argument.type
        Projection::forModel(ColPost::class)->columns(Column::int(ColBackendPost::class, 'id'));
    }
}
