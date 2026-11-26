<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Query;

enum Direction: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}
