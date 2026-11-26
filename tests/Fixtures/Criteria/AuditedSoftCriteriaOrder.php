<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;

/**
 * A model with timestamps and SoftDeletes: proves that mass operations do not fire model events.
 */
final class AuditedSoftCriteriaOrder extends Model
{
    use SoftDeletes;

    protected $table = 'criteria_orders';

    protected $fillable = ['account_id', 'status', 'type', 'attempts'];

    public static function listen(string $event, \Closure $callback): void
    {
        self::registerModelEvent($event, $callback);
    }

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): CriteriaOrderQuery
    {
        return new CriteriaOrderQuery($query);
    }
}
