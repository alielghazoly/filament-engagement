<?php

namespace Uniparticle\FilamentEngagement\GraphQL;

use GraphQL\Language\AST\Node;
use GraphQL\Type\Definition\ScalarType;
use GraphQL\Utils\AST;

/** Free-form event values. Accepted as sent; the event validator decides what is allowed. */
class AnalyticsProperties extends ScalarType
{
    public function serialize($value)
    {
        return $value;
    }

    public function parseValue($value)
    {
        return $value;
    }

    public function parseLiteral(Node $valueNode, ?array $variables = null)
    {
        return AST::valueFromASTUntyped($valueNode, $variables);
    }
}
