<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types\Scalars;

use GraphQL\Error\Error;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\Utils;

class JsonType extends ScalarType
{
    public $name = 'JSON';

    public $description = 'Arbitrary JSON value';

    public function serialize($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Error('Cannot serialize invalid JSON: ' . json_last_error_msg());
            }
            return $decoded;
        }

        if (is_array($value) || is_object($value)) {
            return $value;
        }

        return $value;
    }

    public function parseValue($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Error('Cannot parse invalid JSON: ' . json_last_error_msg());
            }
            return $decoded;
        }

        return $value;
    }

    public function parseLiteral($valueNode, ?array $variables = null)
    {
        if ($valueNode === null) {
            return null;
        }

        if ($valueNode instanceof StringValueNode) {
            $decoded = json_decode($valueNode->value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Error('Cannot parse literal as JSON: ' . json_last_error_msg(), [$valueNode]);
            }
            return $decoded;
        }

        throw new Error('Cannot parse literal as JSON: ' . Utils::printSafe($valueNode), [$valueNode]);
    }
}