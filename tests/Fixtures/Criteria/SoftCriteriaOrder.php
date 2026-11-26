<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;

final class SoftCriteriaOrder extends Model
{
    use SoftDeletes;

    protected $table = 'criteria_orders';

    public $timestamps = false;

    protected $fillable = ['account_id', 'status', 'type', 'attempts'];

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): CriteriaOrderQuery
    {
        return new CriteriaOrderQuery($query);
    }
}
