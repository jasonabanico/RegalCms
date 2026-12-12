<?php

namespace App\GraphQL\Scalars;

use DateTimeInterface;
use GraphQL\Error\Error;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use Illuminate\Support\Carbon;
use Throwable;

/** ISO 8601 date and time, always written in UTC, for example 2026-12-12T20:52:05.123Z. */
final class DateTime extends ScalarType
{
    public string $name = 'DateTime';

    public function serialize($value): string
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc()->format('Y-m-d\TH:i:s.v\Z');
        }

        return Carbon::parse($value)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    public function parseValue($value): Carbon
    {
        if (! is_string($value)) {
            throw new Error('DateTime must be an ISO 8601 string.');
        }
        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            throw new Error("DateTime cannot represent '{$value}'.");
        }
    }

    public function parseLiteral(Node $valueNode, ?array $variables = null): Carbon
    {
        if (! $valueNode instanceof StringValueNode) {
            throw new Error('DateTime must be an ISO 8601 string.', $valueNode);
        }

        return $this->parseValue($valueNode->value);
    }
}
