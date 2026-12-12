<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when a requested entity is not found. */
class NotFoundException extends RuntimeException
{
    public function __construct(public readonly string $entityType, public readonly string $entityId)
    {
        parent::__construct("{$entityType} with ID '{$entityId}' was not found.");
    }
}
