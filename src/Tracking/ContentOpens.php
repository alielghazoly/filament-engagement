<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use GraphQL\Language\AST\FieldNode;
use GraphQL\Utils\AST;
use Illuminate\Support\Str;

/** Records "content_opened" when a backend call that loads one item succeeds. */
class ContentOpens
{
    public const NAME = 'content_opened';

    private const MAX_IDS = 50;

    public function __construct(private Recorder $recorder) {}

    /**
     * @param array<string, mixed> $variables
     * @param array<string, mixed> $visit  from Visit::attributes()
     */
    public function fromOperation(string $field, FieldNode $node, array $variables, array $visit): void
    {
        $rule = config("engagement.track.{$field}");

        if ($rule === null) {
            return;
        }

        [$argument, $path] = array_pad(explode('.', $rule['argument'] ?? 'id', 2), 2, null);
        $platform = strtolower((string) $visit['platform']);

        foreach ($node->arguments as $candidate) {
            if ($candidate->name->value !== $argument) {
                continue;
            }

            $value = AST::valueFromASTUntyped($candidate->value, $variables);
            $value = $path === null ? $value : data_get($value, $path);

            foreach (array_slice(is_array($value) ? $value : [$value], 0, self::MAX_IDS) as $id) {
                if (! is_scalar($id) || (string) $id === '' || strlen((string) $id) > 64) {
                    continue;
                }

                $this->recorder->pushAppEvent(array_merge($visit, [
                    'event_id'     => (string) Str::uuid(),
                    'name'         => self::NAME,
                    'action'       => 'open',
                    'section'      => $rule['section'] ?? null,
                    'content_type' => $rule['content_type'],
                    'content_id'   => (string) $id,
                    'platform'     => in_array($platform, config('engagement.app_events.platforms'), true) ? $platform : null,
                    'source'       => Str::limit($field, 191, ''),
                    'received_at'  => $visit['occurred_at'],
                ]));
            }
        }
    }
}
