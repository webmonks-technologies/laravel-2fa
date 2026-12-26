<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types\Scalars;

use GraphQL\Error\Error;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\Utils;
use Ramsey\Uuid\Uuid;

class UuidType extends ScalarType
{
    public $name = 'UUID';

    public $description = 'A universally unique identifier (UUID)';

    public function serialize($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && Uuid::isValid($value)) {
            return $value;
        }

        if ($value instanceof \Ramsey\Uuid\UuidInterface) {
            return $value->toString();
        }

        throw new Error('Cannot serialize value as UUID: ' . Utils::printSafe($value));
    }

    public function parseValue($value)
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new Error('Cannot parse value as UUID: ' . Utils::printSafe($value));
        }

        if (!Uuid::isValid($value)) {
            throw new Error('Cannot parse value as UUID: Invalid UUID format');
        }

        return $value;
    }

    public function parseLiteral($valueNode, ?array $variables = null)
    {
        if ($valueNode === null) {
            return null;
        }

        if (!$valueNode instanceof StringValueNode) {
            throw new Error('Cannot parse literal as UUID: ' . Utils::printSafe($valueNode), [$valueNode]);
        }

        if (!Uuid::isValid($valueNode->value)) {
            throw new Error('Cannot parse literal as UUID: Invalid UUID format', [$valueNode]);
        }

        return $valueNode->value;
    }
}