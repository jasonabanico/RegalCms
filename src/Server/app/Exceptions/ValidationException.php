<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when input validation fails. Errors are keyed by property name. */
class ValidationException extends RuntimeException
{
    /** @param array<string, string[]> $errors */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /** @param array<string, string[]> $errors */
    public static function withErrors(array $errors): self
    {
        return new self('One or more validation errors occurred.', $errors);
    }

    public static function forProperty(string $property, string $message): self
    {
        return new self($message, [$property => [$message]]);
    }
}
