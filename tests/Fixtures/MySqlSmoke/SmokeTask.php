<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\MySqlSmoke;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Neutral model for the MySQL smoke run: integer key and a self-relation through parent_task_id.
 */
final class SmokeTask extends Model
{
    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_MODERATION = 'moderation';

    public const string STATUS_ARCHIVE = 'archive';

    public const string STATUS_DRAFT = 'draft';

    public const string SOURCE_GENERATED = 'generated';

    public $timestamps = false;

    protected $table = 'smoke_tasks';

    protected $fillable = ['status', 'provider', 'parent_task_id', 'source'];

    /**
     * @return HasMany<SmokeTask, $this>
     */
    public function generatedCopies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_task_id')
            ->where('source', self::SOURCE_GENERATED)
            ->where('status', self::STATUS_ACTIVE);
    }
}
