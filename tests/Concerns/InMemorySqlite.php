<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Concerns;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Named in-memory SQLite connections for repository tests.
 * Call useInMemorySqlite() after parent::setUp() and restoreInMemorySqlite()
 * from tearDown() (restore is idempotent). Tests keep their own data and
 * scenario-specific tables.
 */
trait InMemorySqlite
{
    private bool $sqliteSnapshotCaptured = false;

    private string $sqliteDefaultBefore = '';

    /** @var array<string, mixed> */
    private array $sqliteConfigBefore = [];

    protected function useInMemorySqlite(string $name, bool $makeDefault = true): void
    {
        if (! $this->sqliteSnapshotCaptured) {
            $this->sqliteSnapshotCaptured = true;
            $this->sqliteDefaultBefore = config()->string('database.default');
        }

        $key = 'database.connections.'.$name;
        $this->sqliteConfigBefore[$name] ??= config($key);

        config([$key => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge($name);

        if ($makeDefault) {
            config(['database.default' => $name]);
            DB::setDefaultConnection($name);
        }
    }

    /**
     * Base `criteria_orders` table (id, account_id, status, type) plus scenario columns.
     *
     * @param  Closure(Blueprint): void|null  $extraColumns
     */
    protected static function createCriteriaOrdersTable(?string $connection = null, ?Closure $extraColumns = null): void
    {
        Schema::connection($connection)->create('criteria_orders', function (Blueprint $table) use ($extraColumns): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('status');
            $table->string('type');

            if ($extraColumns !== null) {
                $extraColumns($table);
            }
        });
    }

    protected function restoreInMemorySqlite(): void
    {
        if (! $this->sqliteSnapshotCaptured) {
            return;
        }

        $this->sqliteSnapshotCaptured = false;
        $before = $this->sqliteConfigBefore;
        $this->sqliteConfigBefore = [];

        DB::setDefaultConnection($this->sqliteDefaultBefore);
        config(['database.default' => $this->sqliteDefaultBefore]);

        foreach ($before as $name => $previous) {
            DB::purge($name);
            config(['database.connections.'.$name => $previous]);
        }
    }
}
