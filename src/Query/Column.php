<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

use Breekacho0\EloquentRepository\Exceptions\ColumnNotSelected;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A column descriptor: the owner model, the column name and the type of the value you read.
 *
 * TModel is contravariant: a column of a parent model applies to its subclasses. TValue is the type after the
 * Eloquent cast, and the column catalog of the model declares it through a factory.
 *
 * @template-contravariant TModel of Model
 *
 * @template-covariant TValue
 */
final readonly class Column
{
    /**
     * @param  class-string<TModel>  $model
     */
    private function __construct(private string $model, private string $name) {}

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, int>
     */
    public static function int(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, int|null>
     */
    public static function nullableInt(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, string>
     */
    public static function string(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, string|null>
     */
    public static function nullableString(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, bool>
     */
    public static function bool(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, bool|null>
     */
    public static function nullableBool(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, float>
     */
    public static function float(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, float|null>
     */
    public static function nullableFloat(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, float|string>
     */
    public static function floatOrString(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, CarbonInterface>
     */
    public static function dateTime(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, CarbonInterface|null>
     */
    public static function nullableDateTime(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * The `array` cast returns null for JSON it can't decode. A JSON column therefore takes this factory
     * even when it is NOT NULL.
     *
     * @template TOwner of Model
     *
     * @param  class-string<TOwner>  $model
     * @return Column<TOwner, array<array-key, mixed>|null>
     */
    public static function nullableArray(string $model, string $name): self
    {
        return new self($model, $name);
    }

    /**
     * The enum class only infers the type. It isn't used at runtime.
     *
     * @template TOwner of Model
     * @template TEnum of \BackedEnum
     *
     * @param  class-string<TOwner>  $model
     * @param  class-string<TEnum>  $enum
     * @return Column<TOwner, TEnum>
     */
    public static function enum(string $model, string $name, string $enum): self
    {
        return new self($model, $name);
    }

    /**
     * @template TOwner of Model
     * @template TEnum of \BackedEnum
     *
     * @param  class-string<TOwner>  $model
     * @param  class-string<TEnum>  $enum
     * @return Column<TOwner, TEnum|null>
     */
    public static function nullableEnum(string $model, string $name, string $enum): self
    {
        return new self($model, $name);
    }

    /**
     * The owner class. It returns class-string<Model>, because a contravariant TModel can't appear in a return type.
     *
     * @return class-string<Model>
     */
    public function model(): string
    {
        return $this->model;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * Reads through getAttribute(), so the model cast applies. A selected NULL reads as null.
     *
     * @param  TModel  $row
     * @return TValue
     *
     * @throws ColumnNotSelected the column is not among the model attributes
     */
    public function from(Model $row): mixed
    {
        if (! array_key_exists($this->name, $row->getAttributes())) {
            throw new ColumnNotSelected($this->name, $row::class);
        }

        return $row->getAttribute($this->name);
    }
}
