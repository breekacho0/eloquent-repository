<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Unit;

use BadMethodCallException;
use Breekacho0\EloquentRepository\Concerns\DelegatesToContract;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderCriteria;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderStatusReadRepositoryInterface;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\CriteriaOrderStatusReadsInterface;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\StatusReadCriteriaOrderRepository;
use Breekacho0\EloquentRepository\Tests\Fixtures\Criteria\WriteCapableContractInterface;
use Breekacho0\EloquentRepository\Tests\Fixtures\Services\CriteriaOrderStatusReadService;
use Breekacho0\EloquentRepository\Tests\Fixtures\Services\CriteriaOrderStatusService;
use Closure;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DelegatesToContractTest extends TestCase
{
    public function test_forwards_methods_declared_on_contract(): void
    {
        $repository = new class implements CriteriaOrderStatusReadsInterface
        {
            // @phpstan-ignore return.unusedType (must mirror the nullable contract signature)
            public function statusOf(int $id): ?string
            {
                return "status-{$id}";
            }

            public function statusesFor(int $accountId, Closure $map): array
            {
                return [$map("a{$accountId}"), $map("b{$accountId}")];
            }
        };

        $service = new CriteriaOrderStatusService($repository);

        self::assertSame('status-5', $service->statusOf(5));
        self::assertSame(['A7', 'B7'], $service->statusesFor(7, strtoupper(...)));
    }

    public function test_forwards_method_inherited_by_contract(): void
    {
        $repository = $this->createMock(CriteriaOrderStatusReadRepositoryInterface::class);
        $repository->method('statusOf')->with(4)->willReturn('new');

        // @phpstan-ignore method.notFound (the service delegates through __call)
        self::assertSame('new', self::serviceOver($repository, CriteriaOrderStatusReadRepositoryInterface::class)->statusOf(4));
    }

    public function test_combines_service_reads_and_delegation_over_one_repository(): void
    {
        $repository = $this->createMock(CriteriaOrderStatusReadRepositoryInterface::class);
        $repository->method('statusOf')->with(2)->willReturn('paid');
        $repository->expects(self::once())->method('countFor')->willReturn(5);

        $service = new CriteriaOrderStatusReadService($repository);

        self::assertSame('paid', $service->statusOf(2));
        self::assertSame(5, $service->countFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c));

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('updateFor');

        // @phpstan-ignore method.notFound (updateFor() is deliberately not declared on the service)
        $service->updateFor(static fn (CriteriaOrderCriteria $c): CriteriaOrderCriteria => $c, ['status' => 'paid']);
    }

    public function test_rejects_public_repository_method_not_on_contract(): void
    {
        $repository = new StatusReadCriteriaOrderRepository;
        // @phpstan-ignore function.alreadyNarrowedType (asserts the repository exposes a method that the contract does not)
        self::assertTrue(method_exists($repository, 'updateFor'));

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('updateFor');

        // @phpstan-ignore method.notFound (updateFor() is deliberately not declared on the service)
        (new CriteriaOrderStatusService($repository))->updateFor(static fn (): null => null, ['status' => 'paid']);
    }

    public function test_rejects_repository_not_implementing_contract(): void
    {
        $service = self::serviceOver(new stdClass, CriteriaOrderStatusReadsInterface::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not implement');

        // @phpstan-ignore method.notFound (the service delegates through __call)
        $service->statusOf(1);
    }

    public function test_rejects_non_interface_contract(): void
    {
        $service = self::serviceOver(new StatusReadCriteriaOrderRepository, StatusReadCriteriaOrderRepository::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must be an interface');

        // @phpstan-ignore method.notFound (the service delegates through __call)
        $service->statusOf(1);
    }

    public function test_rejects_contract_with_write_methods(): void
    {
        $service = self::serviceOver(new stdClass, WriteCapableContractInterface::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('updatefor');

        // @phpstan-ignore method.notFound (the service delegates through __call)
        $service->countFor(1);
    }

    /**
     * @param  class-string  $contract
     */
    private static function serviceOver(object $repository, string $contract): object
    {
        return new class($repository, $contract)
        {
            use DelegatesToContract;

            /**
             * @param  class-string  $contract
             */
            public function __construct(private readonly object $orders, private readonly string $contract) {}

            protected function repository(): object
            {
                return $this->orders;
            }

            protected function delegatedContract(): string
            {
                return $this->contract;
            }
        };
    }
}
