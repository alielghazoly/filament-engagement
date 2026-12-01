<?php

namespace Uniparticle\FilamentEngagement\Ai;

/** The AI services the assistant can use, chosen in `engagement.ai`. */
final class Providers
{
    public const ANTHROPIC = 'anthropic';

    public const GEMINI = 'gemini';

    private const ALL = [
        self::ANTHROPIC => [
            'company' => 'Anthropic', 'key' => 'engagement.ai.api_key', 'env' => 'ANTHROPIC_API_KEY',
            'model'   => 'claude-opus-5-5', 'prefix' => 'claude',
        ],
        self::GEMINI    => [
            'company' => 'Google', 'key' => 'engagement.ai.gemini.api_key', 'env' => 'GEMINI_API_KEY',
            'model'   => 'gemini-3.1-flash-lite', 'prefix' => 'gemini',
        ],
    ];

    /** The configured provider; without one, a Gemini model name selects Gemini and anything else Claude. */
    public static function name(): string
    {
        $provider = strtolower(trim((string) config('engagement.ai.provider')));

        if ($provider !== '') {
            return $provider;
        }

        return str_starts_with((string) config('engagement.ai.model'), self::ALL[self::GEMINI]['prefix'])
            ? self::GEMINI
            : self::ANTHROPIC;
    }

    public static function model(): string
    {
        return (string) (config('engagement.ai.model') ?: (self::ALL[self::name()]['model'] ?? ''));
    }

    /** Who receives the questions and query results. */
    public static function company(): string
    {
        return self::ALL[self::name()]['company'] ?? 'the AI provider';
    }

    /** What stops the assistant from working with these settings, if anything. */
    public static function problem(): ?string
    {
        $name = self::name();
        $provider = self::ALL[$name] ?? null;

        if ($provider === null) {
            return 'Set ENGAGEMENT_AI_PROVIDER to ' . implode(' or ', array_keys(self::ALL)) . '.';
        }

        if (blank(config($provider['key']))) {
            return "Set {$provider['env']} in your environment to enable the assistant.";
        }

        if ($name === self::ANTHROPIC && ! class_exists(\Anthropic\Client::class)) {
            return 'Install the Anthropic SDK to use Claude: composer require anthropic-ai/sdk';
        }

        foreach (self::ALL as $other => $details) {
            if ($other !== $name && str_starts_with(self::model(), $details['prefix'])) {
                return 'ENGAGEMENT_AI_MODEL is "' . self::model() . "\" but the provider is {$name}. Change one of them.";
            }
        }

        return null;
    }
}
