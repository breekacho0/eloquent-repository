<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;

/**
 * @property string $status
 */
final class CriteriaOrder extends Model
{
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

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'order_id');
    }
}
