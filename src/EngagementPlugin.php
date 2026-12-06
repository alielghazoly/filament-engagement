<?php

namespace Uniparticle\FilamentEngagement;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Support\Facades\Gate;
use Uniparticle\FilamentEngagement\Filament\Pages\ActivityLog;
use Uniparticle\FilamentEngagement\Filament\Pages\CallLog;
use Uniparticle\FilamentEngagement\Filament\Pages\CallsDashboard;
use Uniparticle\FilamentEngagement\Filament\Pages\AskAnalytics;
use Uniparticle\FilamentEngagement\Filament\Pages\Audiences;
use Uniparticle\FilamentEngagement\Filament\Pages\BusinessReports;
use Uniparticle\FilamentEngagement\Filament\Pages\Campaigns;
use Uniparticle\FilamentEngagement\Filament\Pages\Segments;
use Uniparticle\FilamentEngagement\Filament\Pages\UsageDashboard;

class EngagementPlugin implements Plugin
{
    protected ?Closure $authorizeUsing = null;

    protected string $navigationGroup = 'Engagement';

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament('engagement');

        return $plugin;
    }

    public function getId(): string
    {
        return 'engagement';
    }

    /** Who may see the pages. Without this, the "viewEngagement" gate decides (denied if undefined). */
    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function navigationGroup(string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string
    {
        return $this->navigationGroup;
    }

    public function isAuthorized(): bool
    {
        return $this->authorizeUsing !== null
            ? (bool) ($this->authorizeUsing)()
            : Gate::allows('viewEngagement');
    }

    public function register(Panel $panel): void
    {
        $panel->pages(array_filter([
            UsageDashboard::class,
            ActivityLog::class,
            config('engagement.audiences') ? Audiences::class : null,
            config('engagement.segments.rules') ? Segments::class : null,
            config('engagement.push.channel') ? Campaigns::class : null,
            config('engagement.ai.enabled') ? AskAnalytics::class : null,
            config('engagement.business') ? BusinessReports::class : null,
            // the log of every API call, when switched on
            config('engagement.usage.enabled') ? CallsDashboard::class : null,
            config('engagement.usage.enabled') ? CallLog::class : null,
        ]));
    }

    public function boot(Panel $panel): void {}
}
