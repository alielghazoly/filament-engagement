<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;

/** Finds the root fields (the real "endpoints") that a GraphQL document calls. */
class OperationInspector
{
    /**
     * @return array{type: string, operationName: string|null, fields: array<int, array{name: string, key: string, node: FieldNode}>}|null
     */
    public function inspect(DocumentNode $document, ?string $operationName = null): ?array
    {
        $operations = [];
        $fragments = [];

        foreach ($document->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                $operations[] = $definition;
            } elseif ($definition instanceof FragmentDefinitionNode) {
                $fragments[$definition->name->value] = $definition;
            }
        }

        $operation = null;
        foreach ($operations as $candidate) {
            if ($operationName === null || $operationName === '' || $candidate->name?->value === $operationName) {
                $operation = $candidate;
                break;
            }
        }

        if ($operation === null) {
            return null;
        }

        $fields = [];
        $this->collect($operation->selectionSet, $fragments, [], $fields);

        return [
            'type'          => $operation->operation,
            'operationName' => $operation->name?->value,
            'fields'        => array_values($fields),
        ];
    }

    /**
     * @param array<string, FragmentDefinitionNode> $fragments
     * @param array<string, true> $visited
     * @param array<string, array{name: string, key: string, node: FieldNode}> $fields  keyed by response key
     */
    private function collect(SelectionSetNode $set, array $fragments, array $visited, array &$fields): void
    {
        foreach ($set->selections as $selection) {
            if ($selection instanceof FieldNode) {
                $name = $selection->name->value;

                if (str_starts_with($name, '__')) {
                    continue; // introspection
                }

                $key = $selection->alias?->value ?? $name;
                $fields[$key] = ['name' => $name, 'key' => $key, 'node' => $selection];
            } elseif ($selection instanceof InlineFragmentNode) {
                $this->collect($selection->selectionSet, $fragments, $visited, $fields);
            } elseif ($selection instanceof FragmentSpreadNode) {
                $fragment = $selection->name->value;

                if (isset($fragments[$fragment]) && ! isset($visited[$fragment])) {
                    $this->collect($fragments[$fragment]->selectionSet, $fragments, $visited + [$fragment => true], $fields);
                }
            }
        }
    }
}
