<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use Breekacho0\EloquentRepository\Criteria;
use Breekacho0\EloquentRepository\Support\QueryStateGuard;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrder;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\NoSqlModelConnection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every public method of every v2 criteria class (and its delegate in the custom Builder)
 * must change only WHERE. A new public method without an entry in the argument map
 * fails the test.
 */
final class CriteriaWhereOnlyCoverageTest extends TestCase
{
    /** Methods that are not criteria: the fixture's test escape hatch. */
    private const array EXCLUDED = ['mutate'];

    private Closure $restoreResolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->restoreResolver = NoSqlModelConnection::install();
    }

    protected function tearDown(): void
    {
        ($this->restoreResolver)();

        parent::tearDown();
    }

    /**
     * To cover a new criteria class, add it here: the class, a
     * Builder factory and typed arguments for each public method.
     *
     * @return array<string, array{class-string<Criteria<*>>, Closure(): Builder<*>, array<string, list<mixed>>}>
     */
    public static function criteriaClasses(): array
    {
        return [
            'CriteriaOrderCriteria' => [
                CriteriaOrderCriteria::class,
                static fn (): Builder => (new CriteriaOrder)->newModelQuery(),
                [
                    'accountId' => [7],
                    'hasPaymentAttemptWith' => ['paid', 'card'],
                    'status' => ['new'],
                    'type' => ['retail'],
                ],
            ],
        ];
    }

    /**
     * @param  class-string<Criteria<*>>  $class
     * @param  Closure(): Builder<*>  $makeBuilder
     * @param  array<string, list<mixed>>  $arguments
     */
    #[DataProvider('criteriaClasses')]
    public function test_every_public_method_changes_only_where(string $class, Closure $makeBuilder, array $arguments): void
    {
        self::assertSame([], self::uncoveredMethods($class, $arguments), "Uncovered public methods of {$class}.");
        self::assertSame([], array_values(array_diff(array_keys($arguments), self::publicMethods($class))), "Stale argument map keys for {$class}.");

        foreach (self::publicMethods($class) as $method) {
            $builder = $makeBuilder();
            $before = QueryStateGuard::snapshot($builder);

            (new $class($builder))->{$method}(...$arguments[$method]);

            QueryStateGuard::assertOnlyWhereChanged($before, $builder);
            self::assertTrue(QueryStateGuard::hasWhereChanges($before, $builder), "{$class}::{$method}() added no WHERE.");
        }
    }

    /**
     * @param  class-string  $class
     * @param  array<string, list<mixed>>  $arguments
     * @return list<string>
     */
    private static function uncoveredMethods(string $class, array $arguments): array
    {
        return array_values(array_diff(self::publicMethods($class), array_keys($arguments)));
    }

    /**
     * @param  class-string  $class
     * @return list<string>
     */
    private static function publicMethods(string $class): array
    {
        $names = [];

        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isConstructor()
                || $method->isStatic()
                || $method->getDeclaringClass()->getName() === Criteria::class
                || in_array($method->getName(), self::EXCLUDED, true)) {
                continue;
            }

            $names[] = $method->getName();
        }

        return $names;
    }
}
