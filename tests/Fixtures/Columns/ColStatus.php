<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Tests\Fixtures\Columns;

enum ColStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
