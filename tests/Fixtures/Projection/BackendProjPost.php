<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Projection;

use Illuminate\Database\Eloquent\Relations\HasMany;

final class BackendProjPost extends ProjPost
{
    /**
     * @return HasMany<ProjAccount, $this>
     */
    public function auditors(): HasMany
    {
        return $this->hasMany(ProjAccount::class, 'post_id');
    }
}
