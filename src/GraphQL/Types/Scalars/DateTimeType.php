<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\GraphQL\Types\Scalars;

use Carbon\Carbon;
use GraphQL\Error\Error;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\Utils;

class DateTimeType extends ScalarType
{
    public $name = 'DateTime';

    public $description = 'A datetime string with format `Y-m-d H:i:s`, e.g. `2023-05-23 13:43:32`.';

    public function serialize($value)
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \DateTime) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_string($value)) {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        }

        throw new Error('Cannot serialize value as DateTime: ' . Utils::printSafe($value));
    }

    public function parseValue($value)
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new Error('Cannot parse value as DateTime: ' . Utils::printSafe($value));
        }

        try {
            return Carbon::parse($value);
        } catch (\Exception $e) {
            throw new Error('Cannot parse value as DateTime: ' . $e->getMessage(), 0, null, null, null, $e);
        }
    }

    public function parseLiteral($valueNode, ?array $variables = null)
    {
        if ($valueNode === null) {
            return null;
        }

        if (!$valueNode instanceof StringValueNode) {
            throw new Error('Cannot parse literal as DateTime: ' . Utils::printSafe($valueNode), [$valueNode]);
        }

        try {
            return Carbon::parse($valueNode->value);
        } catch (\Exception $e) {
            throw new Error('Cannot parse literal as DateTime: ' . $e->getMessage(), [$valueNode], null, null, null, $e);
        }
    }
}