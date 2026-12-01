<?php

namespace Uniparticle\FilamentEngagement\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use stdClass;

/** Google Gemini, through the generateContent REST API. */
class GeminiAnalyst extends Analyst
{
    private const BLOCKED = ['SAFETY', 'RECITATION', 'LANGUAGE', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'];

    protected function converse(string $question): string
    {
        $contents = [['role' => 'user', 'parts' => [['text' => $question]]]];
        $instructions = $this->instructions();

        for ($step = 0; $step < $this->maxSteps(); $step++) {
            $response = $this->generate($contents, $instructions);
            $candidate = $response->candidates[0] ?? null;

            if ($candidate === null) {
                return isset($response->promptFeedback->blockReason) ? self::DECLINED : self::NO_ANSWER;
            }

            $finish = $candidate->finishReason ?? null;
            $parts = $candidate->content->parts ?? [];
            $calls = array_values(array_filter($parts, fn (stdClass $part) => isset($part->functionCall)));

            if ($calls !== []) {
                // sent back exactly as received: Gemini refuses the next request without its thought signatures
                $contents[] = $candidate->content;
                $contents[] = [
                    'role'  => 'user',
                    'parts' => array_map(fn (stdClass $part) => $this->answerCall($part->functionCall), $calls),
                ];

                continue;
            }

            // the model wrote a broken query call; asking again usually works
            if ($finish === 'MALFORMED_FUNCTION_CALL') {
                continue;
            }

            if (in_array($finish, self::BLOCKED, true)) {
                return self::DECLINED;
            }

            $text = '';
            foreach ($parts as $part) {
                if (isset($part->text) && empty($part->thought)) {
                    $text .= $part->text;
                }
            }

            if ($finish === 'MAX_TOKENS') {
                $text .= self::CUT_OFF;
            }

            return trim($text) ?: self::NO_ANSWER;
        }

        return self::OUT_OF_STEPS;
    }

    /** @return array{functionResponse: array<string, mixed>} */
    private function answerCall(stdClass $call): array
    {
        $name = (string) ($call->name ?? '');

        if ($name === self::TOOL) {
            $sql = $call->args->sql ?? '';
            [$content, $failed] = $this->runSql(is_string($sql) ? $sql : '');
        } else {
            [$content, $failed] = ['Unknown function. Only ' . self::TOOL . ' exists.', true];
        }

        // a result too large to keep whole is no longer valid JSON and goes as text
        $response = $failed ? ['error' => $content] : ['result' => json_decode($content) ?? $content];

        return [
            'functionResponse' => (isset($call->id) ? ['id' => $call->id] : [])
                + ['name' => $name, 'response' => $response],
        ];
    }

    /**
     * Decoded to objects, so that the model's turn can be sent back unchanged.
     *
     * @param array<int, mixed> $contents
     */
    private function generate(array $contents, string $instructions): stdClass
    {
        $model = Providers::model();
        $url = rtrim((string) config('engagement.ai.gemini.base_url'), '/')
            . '/models/' . rawurlencode($model) . ':generateContent';

        $body = [
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents'          => $contents,
            'tools'             => [['functionDeclarations' => [[
                'name'        => self::TOOL,
                'description' => $this->toolDescription(),
                'parameters'  => ['type' => 'object', 'properties' => $this->toolProperties(), 'required' => ['sql']],
            ]]]],
            'generationConfig'  => ['maxOutputTokens' => self::MAX_OUTPUT_TOKENS] + $this->thinking(),
        ];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => (string) config('engagement.ai.gemini.api_key')])
                ->timeout((int) config('engagement.ai.request_timeout'))
                // one more try when the service is briefly unavailable
                ->retry(2, 1000, fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && in_array($e->response->status(), [408, 500, 502, 503, 504], true)), throw: false)
                ->post($url, $body);
        } catch (ConnectionException $e) {
            throw new AiException('Could not reach the AI service.', $e->getMessage(), $e);
        }

        if (! $response->successful()) {
            throw $this->failure($response, $model);
        }

        $decoded = json_decode($response->body());

        if (! $decoded instanceof stdClass) {
            throw new AiException('The AI service returned an error. Details are in the application log.', 'Unreadable Gemini response.');
        }

        return $decoded;
    }

    /** @return array<string, array<string, string>> */
    private function thinking(): array
    {
        $effort = (string) config('engagement.ai.effort');

        if ($effort === '') {
            return [];
        }

        // Gemini has no level above "high"
        $level = in_array($effort, ['xhigh', 'max'], true) ? 'high' : $effort;

        return ['thinkingConfig' => ['thinkingLevel' => $level]];
    }

    private function failure(Response $response, string $model): AiException
    {
        $status = $response->status();
        $detail = mb_strcut('Gemini answered ' . $status . ': ' . $response->body(), 0, 2000);

        $badKey = in_array($status, [401, 403], true)
            || ($status === 400 && preg_match('/API_KEY_INVALID|API key (not valid|expired)/i', $response->body()));

        return new AiException(match (true) {
            (bool) $badKey   => 'The Gemini API key was rejected, or it may not use this model.',
            $status === 404  => "Gemini does not know the model \"{$model}\". Check ENGAGEMENT_AI_MODEL.",
            $status === 429  => 'The AI service is rate limited or out of quota. Wait a moment and try again.',
            default          => 'The AI service returned an error. Details are in the application log.',
        }, $detail);
    }
}
