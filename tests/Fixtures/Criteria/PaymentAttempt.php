<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Criteria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

final class PaymentAttempt extends Model
{
    protected $table = 'payment_attempts';

    public $timestamps = false;

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): PaymentAttemptQuery
    {
        return new PaymentAttemptQuery($query);
    }
}
