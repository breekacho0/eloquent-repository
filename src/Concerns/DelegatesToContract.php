<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Concerns;

use BadMethodCallException;
use LogicException;
use ReflectionClass;
use ReflectionMethod;

/**
 * Delegates the named read methods of a repository without wrapper methods. The only whitelist is
 * the interface from delegatedContract(): only the methods declared in it are forwarded. The service
 * declares `@mixin` of the same interface, from which PHPStan takes signatures and return types.
 * The write methods of WritableRepository (`updateFor`, `incrementFor`, `decrementFor`, `deleteFor`, `create`,
 * `update`, `delete`, `forceDelete`; see DELEGATION_WRITE_METHODS) are rejected in the contract on the first
 * call; the read-only nature of the remaining methods (`updateStatus`, `save`) is the responsibility of the contract
 * author and of code review.
 *
 * The trait delegates the named operations and the shared Repository reads declared in a narrow
 * interface, with a concrete model, criteria and sorting; the repository implements them with inherited methods.
 * A private/protected service method named like a contract method is not hit by an outside call:
 * PHP routes such a call to __call, and it is forwarded to the repository.
 */
trait DelegatesToContract
{
    private const DELEGATION_WRITE_METHODS = [
        'updatefor', 'incrementfor', 'decrementfor', 'deletefor',
        'create', 'update', 'delete', 'forcedelete',
    ];

    /** @var array<class-string, array<string, true>> */
    private static array $delegatedMethods = [];

    /**
     * The read-only repository interface; it matches the service's `@mixin`.
     *
     * @return class-string
     */
    abstract protected function delegatedContract(): string;

    abstract protected function repository(): object;

    /**
     * @param  array<int, mixed>  $arguments
     *
     * @throws BadMethodCallException
     * @throws LogicException
     */
    public function __call(string $method, array $arguments): mixed
    {
        $contract = $this->delegatedContract();
        $allowed = self::delegatedMethods($contract);

        $repository = $this->repository();

        if (! $repository instanceof $contract) {
            throw new LogicException(sprintf(
                'Repository %s in %s does not implement %s',
                get_debug_type($repository),
                static::class,
                $contract,
            ));
        }

        if (! isset($allowed[strtolower($method)])) {
            throw new BadMethodCallException(sprintf(
                'Method %s::%s() is not declared in contract %s',
                static::class,
                $method,
                $contract,
            ));
        }

        return $repository->{$method}(...$arguments);
    }

    /**
     * @return array<string, true>
     */
    private static function delegatedMethods(string $contract): array
    {
        if (isset(self::$delegatedMethods[$contract])) {
            return self::$delegatedMethods[$contract];
        }

        if (! interface_exists($contract)) {
            throw new LogicException(sprintf('Delegation contract %s in %s must be an interface', $contract, static::class));
        }

        $methods = [];
        foreach ((new ReflectionClass($contract))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflection) {
            $methods[strtolower($reflection->getName())] = true;
        }

        $writes = array_values(array_intersect(self::DELEGATION_WRITE_METHODS, array_keys($methods)));
        if ($writes !== []) {
            throw new LogicException(sprintf(
                'Delegation contract %s in %s declares write methods: %s',
                $contract,
                static::class,
                implode(', ', $writes),
            ));
        }

        return self::$delegatedMethods[$contract] = $methods;
    }
}
