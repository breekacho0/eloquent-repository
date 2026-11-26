<?php

declare(strict_types=1);

namespace Breekacho0\EloquentRepository\Exceptions;

use RuntimeException;

final class WriteEscapesScope extends RuntimeException
{
    public static function for(string $operation, string $model): self
    {
        return new self(sprintf('Write "%s" on "%s" would leave the repository scope; the transaction was rolled back.', $operation, $model));
    }
}
