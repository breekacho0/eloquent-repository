<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Exceptions\GroupRowKeyMissing;
use Breekacho0\EloquentRepository\Exceptions\GroupRowTypeMismatch;

final readonly class GroupRow
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(private array $values) {}

    public function int(string $key): int
    {
        $value = $this->value($key);

        return $this->asInt($key, $value) ?? throw new GroupRowTypeMismatch($key, 'int', $value);
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->value($key);

        if ($value === null) {
            return null;
        }

        return $this->asInt($key, $value) ?? throw new GroupRowTypeMismatch($key, 'int|null', $value);
    }

    public function float(string $key): float
    {
        $value = $this->value($key);

        return $this->asFloat($value) ?? throw new GroupRowTypeMismatch($key, 'float', $value);
    }

    /**
     * SUM/AVG/MIN/MAX over a group whose values are all NULL return NULL.
     */
    public function nullableFloat(string $key): ?float
    {
        $value = $this->value($key);

        if ($value === null) {
            return null;
        }

        return $this->asFloat($value) ?? throw new GroupRowTypeMismatch($key, 'float|null', $value);
    }

    public function string(string $key): string
    {
        $value = $this->value($key);

        return is_string($value) ? $value : throw new GroupRowTypeMismatch($key, 'string', $value);
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->value($key);

        if ($value === null || is_string($value)) {
            return $value;
        }

        throw new GroupRowTypeMismatch($key, 'string|null', $value);
    }

    private function value(string $key): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            throw new GroupRowKeyMissing($key);
        }

        return $this->values[$key];
    }

    private function asInt(string $key, mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value) && preg_match('/\A-?\d+\z/', $value) === 1) {
            // A numeric string outside the int range turns into a float: such a value is rejected.
            $number = $value + 0;

            return is_int($number) ? $number : null;
        }

        return null;
    }

    private function asFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return (float) $value;
        }

        return null;
    }
}
