<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\MySql;

use Breekacho0\EloquentRepository\Exceptions\WriteEscapesScope;
use Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke\SmokeTask;
use Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke\SmokeTaskCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke\SmokeTaskRepository;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;

/**
 * Smoke run of mass writes on MySQL: a real smoke_tasks table, the self-relation generatedCopies
 * (parent_task_id) and an integer key. Needs DB_CONNECTION=mysql plus DB_HOST, DB_PORT, DB_DATABASE,
 * DB_USERNAME and DB_PASSWORD; otherwise the tests are skipped. The table is created and dropped
 * in the database named by DB_DATABASE, so point it at a disposable database.
 */
#[Group('mysql')]
final class MassWriteMySqlSmokeTest extends TestCase
{
    private const string PROVIDER = 'mysql-smoke';

    private const string COPY_PROVIDER = 'mysql-smoke-copy';

    private const string ACTIVE = SmokeTask::STATUS_ACTIVE;

    private const string MODERATION = SmokeTask::STATUS_MODERATION;

    private const string ARCHIVE = SmokeTask::STATUS_ARCHIVE;

    private const string DRAFT = SmokeTask::STATUS_DRAFT;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql') {
            self::markTestSkipped('MySQL smoke tests need DB_CONNECTION=mysql (and DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD).');
        }

        parent::setUp();

        Schema::dropIfExists('smoke_tasks');
        Schema::create('smoke_tasks', static function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('status');
            $table->string('provider');
            $table->unsignedBigInteger('parent_task_id')->nullable();
            $table->string('source');
        });
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app !== null) {
                Schema::dropIfExists('smoke_tasks');
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'mysql');
        $app['config']->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => getenv('DB_PORT') ?: '3306',
            'database' => getenv('DB_DATABASE') ?: 'testing',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ]);
    }

    public function test_update_returns_changed_rows_not_matched_rows(): void
    {
        $this->seedTasks([self::ACTIVE, self::ACTIVE, self::MODERATION]);
        $received = [];
        $callback = static function (int $affected) use (&$received): void {
            $received[] = $affected;
        };

        self::assertSame(1, (new SmokeTaskRepository)->updateFor(self::smoke(), ['status' => self::ACTIVE], $callback));
        self::assertSame(0, (new SmokeTaskRepository)->updateFor(self::smoke(), ['status' => self::ACTIVE], $callback));
        self::assertSame(0, (new SmokeTaskRepository(true))->updateFor(self::smoke(), ['status' => self::ACTIVE], $callback));
        self::assertSame([1, 0, 0], $received);
        self::assertSame(3, self::countWithStatus(self::ACTIVE));
    }

    public function test_scoped_update_and_delete_respect_scope_and_roll_back_escape(): void
    {
        [$first, $second, $archived] = $this->seedTasks([self::MODERATION, self::MODERATION, self::ARCHIVE]);
        $scoped = new SmokeTaskRepository(true);

        self::assertSame(2, $scoped->updateFor(self::smoke(), ['status' => self::ACTIVE]));
        self::assertSame([$first => self::ACTIVE, $second => self::ACTIVE, $archived => self::ARCHIVE], self::statuses());

        try {
            $scoped->updateFor(self::smoke(), ['status' => self::ARCHIVE]);
            self::fail('WriteEscapesScope expected.');
        } catch (WriteEscapesScope) {
        }

        self::assertSame([$first => self::ACTIVE, $second => self::ACTIVE, $archived => self::ARCHIVE], self::statuses());

        self::assertSame(2, $scoped->deleteFor(self::smoke()));
        self::assertSame([$archived => self::ARCHIVE], self::statuses());
    }

    public function test_same_table_subquery_passes_through_captured_keys_with_and_without_scope(): void
    {
        [$parent, $other] = $this->seedTasks([self::MODERATION, self::MODERATION]);
        [$copy] = $this->seedTasks([self::ACTIVE], $parent, SmokeTask::SOURCE_GENERATED, self::COPY_PROVIDER);
        $criteria = static fn (SmokeTaskCriteria $c): SmokeTaskCriteria => $c->provider(self::PROVIDER)->hasActiveGeneratedCopy();

        self::assertSame(1, (new SmokeTaskRepository)->updateFor($criteria, ['status' => self::DRAFT]));
        self::assertSame([$parent => self::DRAFT, $other => self::MODERATION], self::statuses());

        self::assertSame(0, (new SmokeTaskRepository(true))->updateFor($criteria, ['status' => self::DRAFT]));
        self::assertSame(1, (new SmokeTaskRepository(true))->updateFor($criteria, ['status' => self::MODERATION]));
        self::assertSame([$parent => self::MODERATION, $other => self::MODERATION], self::statuses());

        self::assertSame(1, (new SmokeTaskRepository(true))->deleteFor($criteria));
        self::assertSame([$other => self::MODERATION], self::statuses());
        self::assertTrue(DB::table('smoke_tasks')->where('id', $copy)->exists());
    }

    public function test_scoped_update_inlines_more_than_a_thousand_integer_keys(): void
    {
        $this->seedTasks(array_fill(0, 1500, self::MODERATION));
        DB::enableQueryLog();

        self::assertSame(1500, (new SmokeTaskRepository(true))->updateFor(self::smoke(), ['status' => self::ACTIVE]));

        $updates = array_values(array_filter(DB::getQueryLog(), static fn (array $q): bool => str_starts_with($q['query'], 'update')));
        DB::disableQueryLog();

        self::assertCount(1, $updates);
        self::assertSame([self::ACTIVE, self::ARCHIVE], $updates[0]['bindings']);
        self::assertSame(1500, self::countWithStatus(self::ACTIVE));
    }

    public function test_callback_false_rolls_back_on_mysql(): void
    {
        $this->seedTasks([self::MODERATION, self::MODERATION]);
        $reject = static fn (int $affected): bool => false;

        self::assertFalse((new SmokeTaskRepository)->updateFor(self::smoke(), ['status' => self::ACTIVE], $reject));
        self::assertFalse((new SmokeTaskRepository(true))->updateFor(self::smoke(), ['status' => self::ACTIVE], $reject));
        self::assertFalse((new SmokeTaskRepository(true))->deleteFor(self::smoke(), $reject));
        self::assertSame(2, self::countWithStatus(self::MODERATION));
    }

    /**
     * @return Closure(SmokeTaskCriteria): SmokeTaskCriteria
     */
    private static function smoke(): Closure
    {
        return static fn (SmokeTaskCriteria $c): SmokeTaskCriteria => $c->provider(self::PROVIDER);
    }

    /**
     * @param  list<string>  $statuses
     * @return list<int>
     */
    private function seedTasks(array $statuses, ?int $parentId = null, string $source = 'manual', string $provider = self::PROVIDER): array
    {
        $rows = array_map(static fn (string $status): array => [
            'status' => $status,
            'provider' => $provider,
            'parent_task_id' => $parentId,
            'source' => $source,
        ], $statuses);

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('smoke_tasks')->insert($chunk);
        }

        /** @var list<int> */
        return DB::table('smoke_tasks')
            ->where('provider', $provider)
            ->orderByDesc('id')
            ->limit(count($rows))
            ->pluck('id')
            ->reverse()
            ->values()
            ->all();
    }

    /**
     * @phpstan-impure
     *
     * @return array<int, string>
     */
    private static function statuses(): array
    {
        /** @var array<int, string> */
        return DB::table('smoke_tasks')
            ->where('provider', self::PROVIDER)
            ->orderBy('id')
            ->pluck('status', 'id')
            ->all();
    }

    private static function countWithStatus(string $status): int
    {
        return DB::table('smoke_tasks')->where('provider', self::PROVIDER)->where('status', $status)->count();
    }
}
