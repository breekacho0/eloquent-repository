<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Projection;

use Breekacho0\EloquentRepository\Query\Projection;
use Breekacho0\RelationPaths\RelationLoad;
use Breekacho0\RelationPaths\RelationSegment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Type fixture only: a model that builds its projection with `static`.
 */
class ProjPost extends Model
{
    protected $table = 'proj_posts';

    /**
     * @return BelongsTo<ProjAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ProjAccount::class, 'account_id');
    }

    /**
     * @return HasMany<ProjAccount, $this>
     */
    public function watchers(): HasMany
    {
        return $this->hasMany(ProjAccount::class, 'post_id');
    }

    /**
     * @return list<RelationLoad<static>>
     */
    public static function snippetLoads(): array
    {
        return [
            RelationLoad::of(static::accountSegment())->columns('id'),
            RelationLoad::of(ProjPostRelations::account()->then(ProjAccountRelations::posts())),
        ];
    }

    /**
     * @return Projection<static>
     */
    public static function snippetProjection(): Projection
    {
        return Projection::columns('id', 'account_id')->with(static::accountSegment(), ...static::snippetLoads());
    }

    /**
     * @return RelationSegment<static, ProjAccount>
     */
    protected static function accountSegment(): RelationSegment
    {
        return ProjPostRelations::account();
    }
}
