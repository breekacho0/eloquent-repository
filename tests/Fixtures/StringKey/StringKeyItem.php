<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\StringKey;

use Illuminate\Database\Eloquent\Model;

final class StringKeyItem extends Model
{
    protected $table = 'string_key_items';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['status'];
}
