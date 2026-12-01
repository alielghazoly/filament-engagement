<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use RuntimeException;
use Throwable;
use Uniparticle\FilamentEngagement\Ai\AiException;
use Uniparticle\FilamentEngagement\Ai\Analyst;
use Uniparticle\FilamentEngagement\Ai\Providers;
use Uniparticle\FilamentEngagement\Ai\ReadOnlyRunner;
use Uniparticle\FilamentEngagement\Reports\UsageReport;

class AskAnalytics extends EngagementPage
{
    private const KEEP = 5;

    protected static ?string $slug = 'engagement/ask';

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'Ask AI';

    protected static ?string $title = 'Ask your data';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'engagement::pages.ask';

    public string $question = '';

    /** @var array<int, array<string, mixed>> newest first */
    #[Locked]
    public array $history = [];

    /** @return array<int, string> */
    public function suggestions(): array
    {
        return [
            'What are the most visited pages in the last 7 days?',
            'Which features are rarely used this month?',
            'How many signed-in users were active each day this week?',
            'Which operations fail the most, and how often?',
            'Which users used the app on more than 5 different days this month?',
            'ما هي أكثر الصفحات زيارة هذا الأسبوع؟',
        ];
    }

    public function useSuggestion(int $index): void
    {
        $this->question = $this->suggestions()[$index] ?? '';
        $this->ask();
    }

    public function ask(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->validate(['question' => ['required', 'string', 'max:500']]);

        if ($this->setupProblem() !== null) {
            return;
        }

        $key = 'engagement-ask:' . auth()->id();

        if (RateLimiter::tooManyAttempts($key, (int) config('engagement.ai.questions_per_minute'))) {
            $this->addError('question', 'Too many questions. Try again in ' . RateLimiter::availableIn($key) . ' seconds.');

            return;
        }

        RateLimiter::hit($key);
        set_time_limit(180);

        $question = trim($this->question);
        $entry = ['question' => $question, 'answer' => null, 'queries' => [], 'result' => null, 'error' => null];

        try {
            $entry = array_merge($entry, app(Analyst::class)->ask($question));

            Log::info('engagement assistant question', [
                'admin_id' => auth()->id(),
                'question' => $question,
                'queries'  => $entry['queries'],
            ]);

            $this->question = '';
        } catch (Throwable $e) {
            report($e);
            $entry['error'] = $this->explain($e);
        }

        $this->history = array_slice([$entry, ...$this->history], 0, self::KEEP);
    }

    public function setupProblem(): ?string
    {
        if (($problem = Providers::problem()) !== null) {
            return $problem;
        }

        if (! ReadOnlyRunner::isConfigured()) {
            return 'Set ENGAGEMENT_READER_USERNAME and ENGAGEMENT_READER_PASSWORD, then run: php artisan engagement:setup-reader';
        }

        return null;
    }

    public function aiCompany(): string
    {
        return Providers::company();
    }

    /** Markdown from the model, without links, images or raw HTML. */
    public function renderAnswer(string $markdown): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return strip_tags($html, '<p><strong><em><ul><ol><li><code><pre><br><h1><h2><h3><h4><table><thead><tbody><tr><th><td><blockquote>');
    }

    /**
     * Adds user names next to user_id columns. Done here so names never reach the model.
     *
     * @param array{columns: array<int, string>, rows: array<int, array<string, mixed>>, truncated: bool} $result
     * @return array{columns: array<int, string>, rows: array<int, array<string, mixed>>, truncated: bool}
     */
    public function withNames(array $result): array
    {
        if (! in_array('user_id', $result['columns'], true)) {
            return $result;
        }

        $names = UsageReport::userNames(array_filter(array_column($result['rows'], 'user_id'), 'is_numeric'));

        $position = array_search('user_id', $result['columns'], true) + 1;
        array_splice($result['columns'], $position, 0, ['user']);

        foreach ($result['rows'] as &$row) {
            $row['user'] = $names[$row['user_id'] ?? ''] ?? null;
        }

        return $result;
    }

    private function explain(Throwable $e): string
    {
        return match (true) {
            $e instanceof AiException => $e->userMessage,
            // setup messages from the reader connection
            $e instanceof RuntimeException && str_starts_with($e->getMessage(), 'The analytics reader') => $e->getMessage(),
            default => 'Something went wrong. Details are in the application log.',
        };
    }
}
