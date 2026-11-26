<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Database;

use Breekacho0\EloquentRepository\Tests\Concerns\InMemorySqlite;
use Breekacho0\EloquentRepository\Tests\Concerns\StrictLazyLoading;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\AuditedSoftCriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\AuditedSoftCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\TestCase;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Mass operations go through Eloquent Builder::update/increment/decrement/delete on top of toBase():
 * model events (and observers) do not fire.
 */
final class MassWriteSemanticsTest extends TestCase
{
    use InMemorySqlite;
    use StrictLazyLoading;

    /** @var list<string> */
    private array $fired = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->useInMemorySqlite('mass_write_semantics');
        $this->enableStrictLazyLoading();

        self::createCriteriaOrdersTable(null, static function (Blueprint $table): void {
            $table->integer('attempts')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        DB::table('criteria_orders')->insert([
            ['id' => 1, 'account_id' => 1, 'status' => 'new', 'type' => 'a'],
            ['id' => 2, 'account_id' => 2, 'status' => 'new', 'type' => 'a'],
        ]);

        $this->fired = [];
        foreach (['saving', 'saved', 'updating', 'updated', 'deleting', 'deleted', 'trashed', 'retrieved'] as $event) {
            AuditedSoftCriteriaOrder::registerModelEvent($event, function () use ($event): void {
                $this->fired[] = $event;
            });
        }
    }

    protected function tearDown(): void
    {
        try {
            AuditedSoftCriteriaOrder::flushEventListeners();
            $this->restoreStrictLazyLoading();
            $this->restoreInMemorySqlite();
        } finally {
            parent::tearDown();
        }
    }

    public function test_mass_writes_fire_no_model_events(): void
    {
        $repository = new AuditedSoftCriteriaOrderRepository;

        $repository->updateFor(self::account(1), ['status' => 'paid']);
        $repository->incrementFor(self::account(1), 'attempts');
        $repository->decrementFor(self::account(1), 'attempts');
        $repository->deleteFor(self::account(1));

        self::assertSame([], $this->fired);
    }

    public function test_listener_is_alive_for_row_by_row_saves(): void
    {
        $model = AuditedSoftCriteriaOrder::query()->findOrFail(1);
        $model->forceFill(['type' => 'b'])->save();

        self::assertContains('updating', $this->fired);
        self::assertContains('updated', $this->fired);
    }

    private static function account(int $id): Closure
    {
        return static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c->accountId($id);
    }
}
