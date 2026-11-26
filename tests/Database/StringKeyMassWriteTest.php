<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Exceptions\WriteEscapesScope;
use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\StringKey\StringKeyItemCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\StringKey\StringKeyItemRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Non-integer keys: mass writes run in chunks of 1000 inside one transaction.
 */
final class StringKeyMassWriteTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    private const int ROWS = 1200;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useInMemorySqlite('string_key_mass_write');
        $this->enableStrictLazyLoading();

        Schema::create('string_key_items', static function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('grp');
            $table->string('status');
        });

        $rows = array_map(
            static fn (int $i): array => ['code' => sprintf('k%04d', $i), 'grp' => 'g', 'status' => 'new'],
            range(0, self::ROWS - 1),
        );

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('string_key_items')->insert($chunk);
        }
    }

    protected function tearDown(): void
    {
        try {
            $this->restoreStrictLazyLoading();
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    public function test_unscoped_update_writes_all_chunks_and_sums_affected_rows(): void
    {
        DB::enableQueryLog();

        try {
            $affected = (new StringKeyItemRepository)->updateFor(self::group(), ['status' => 'done']);
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame(self::ROWS, $affected);
        self::assertCount(2, array_filter($log, static fn (array $q): bool => str_starts_with($q['query'], 'update')));
        self::assertSame(self::ROWS, DB::table('string_key_items')->where('status', 'done')->count());
    }

    public function test_scope_escape_in_second_chunk_rolls_back_every_chunk(): void
    {
        DB::enableQueryLog();

        try {
            (new StringKeyItemRepository(true))->updateFor(self::group(), ['status' => 'done']);
            self::fail('WriteEscapesScope expected.');
        } catch (WriteEscapesScope) {
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertCount(2, array_filter($log, static fn (array $q): bool => str_starts_with($q['query'], 'update')));
        self::assertSame(self::ROWS, DB::table('string_key_items')->where('status', 'new')->count());
        self::assertSame(0, DB::transactionLevel());
    }

    /**
     * @return Closure(StringKeyItemCriteria): StringKeyItemCriteria
     */
    private static function group(): Closure
    {
        return static fn (StringKeyItemCriteria $c): StringKeyItemCriteria => $c->group('g');
    }
}
