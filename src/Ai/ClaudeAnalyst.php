<?php

namespace Uniparticle\FilamentEngagement\Ai;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;

/** Claude, through the Anthropic SDK. */
class ClaudeAnalyst extends Analyst
{
    public function __construct(private Client $client, ReadOnlyRunner $runner)
    {
        parent::__construct($runner);
    }

    protected function converse(string $question): string
    {
        $messages = [['role' => 'user', 'content' => $question]];
        $instructions = $this->instructions();

        for ($step = 0; $step < $this->maxSteps(); $step++) {
            $response = $this->create($messages, $instructions);

            if ($response->stopReason === 'refusal') {
                return self::DECLINED;
            }

            if ($response->stopReason !== 'tool_use') {
                $text = '';
                foreach ($response->content as $block) {
                    if ($block instanceof BetaTextBlock) {
                        $text .= $block->text;
                    }
                }

                if ($response->stopReason === 'max_tokens') {
                    $text .= self::CUT_OFF;
                }

                return trim($text) ?: self::NO_ANSWER;
            }

            $toolResults = [];
            foreach ($response->content as $block) {
                if (! $block instanceof BetaToolUseBlock) {
                    continue;
                }

                [$content, $failed] = $this->runSql((string) ($block->input['sql'] ?? ''));

                $toolResults[] = [
                    'type'      => 'tool_result',
                    'toolUseID' => $block->id,
                    'content'   => $content,
                ] + ($failed ? ['isError' => true] : []);
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->content];
            $messages[] = ['role' => 'user', 'content' => $toolResults];
        }

        return self::OUT_OF_STEPS;
    }

    private function create(array $messages, string $instructions): mixed
    {
        $effort = config('engagement.ai.effort');

        try {
            return $this->client->beta->messages->create(
                maxTokens: self::MAX_OUTPUT_TOKENS,
                messages: $messages,
                model: Providers::model(),
                system: $instructions,
                tools: [$this->queryTool()],
                outputConfig: $effort ? ['effort' => $effort] : null,
                // retry on another model if a safety classifier declines the request
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIException $e) {
            throw new AiException(match (true) {
                $e instanceof AuthenticationException => 'The Anthropic API key was rejected.',
                $e instanceof RateLimitException      => 'The AI service is rate limited. Wait a moment and try again.',
                $e instanceof APIConnectionException  => 'Could not reach the AI service.',
                default                               => 'The AI service returned an error. Details are in the application log.',
            }, $e->getMessage(), $e);
        }
    }

    /** @return array<string, mixed> */
    private function queryTool(): array
    {
        return [
            'name'        => self::TOOL,
            'description' => $this->toolDescription(),
            'strict'      => true,
            'inputSchema' => [
                'type'                 => 'object',
                'properties'           => $this->toolProperties(),
                'required'             => ['sql'],
                'additionalProperties' => false,
            ],
        ];
    }
}
