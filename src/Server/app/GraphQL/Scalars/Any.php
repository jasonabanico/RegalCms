<?php

namespace App\GraphQL\Scalars;

use GraphQL\Language\AST\BooleanValueNode;
use GraphQL\Language\AST\FloatValueNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ListValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NullValueNode;
use GraphQL\Language\AST\ObjectValueNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Language\AST\VariableNode;
use GraphQL\Type\Definition\ScalarType;

/** Any JSON value, passed through as is. Empty objects stay objects. */
final class Any extends ScalarType
{
    public string $name = 'Any';

    public function serialize($value): mixed
    {
        if (is_array($value) && $value === []) {
            return new \stdClass;
        }

        return $value;
    }

    public function parseValue($value): mixed
    {
        return $value;
    }

    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        return match (true) {
            $valueNode instanceof StringValueNode => $valueNode->value,
            $valueNode instanceof BooleanValueNode => $valueNode->value,
            $valueNode instanceof IntValueNode => (int) $valueNode->value,
            $valueNode instanceof FloatValueNode => (float) $valueNode->value,
            $valueNode instanceof NullValueNode => null,
            $valueNode instanceof VariableNode => $variables[$valueNode->name->value] ?? null,
            $valueNode instanceof ListValueNode => array_map(fn ($n) => $this->parseLiteral($n, $variables), iterator_to_array($valueNode->values)),
            $valueNode instanceof ObjectValueNode => collect(iterator_to_array($valueNode->fields))
                ->mapWithKeys(fn ($f) => [$f->name->value => $this->parseLiteral($f->value, $variables)])->all(),
            default => null,
        };
    }
}
