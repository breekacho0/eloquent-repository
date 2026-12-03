<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Projection;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ProjAccount extends Model
{
    protected $table = 'proj_accounts';

    /**
     * @return HasMany<ProjPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(ProjPost::class, 'account_id');
    }
}
