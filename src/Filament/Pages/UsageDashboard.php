<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Livewire\Attributes\Url;
use Uniparticle\FilamentEngagement\Reports\EventsOverview;

/** What users do in the apps, from the events the apps send. */
class UsageDashboard extends EngagementPage
{
    protected static ?string $slug = 'engagement';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Usage Analytics';

    protected static ?string $title = 'Usage Analytics';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'engagement::pages.dashboard';

    #[Url]
    public string $period = '7d';

    #[Url]
    public string $platform = 'all';

    #[Url]
    public string $audience = 'all';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = new EventsOverview($this->period, $this->platform, $this->audience);
        $summary = $report->summary();

        return [
            'summary'   => $summary,
            'active'    => $report->activeUsers(),
            'repeat'    => $report->repeatVisitors(),
            'timeline'  => $report->timeline(),
            'popular'   => $report->names('popular'),
            'rare'      => $report->names('rare', 8),
            'silent'    => $report->silentEvents(),
            'content'   => $report->content(),
            'sections'  => $report->sections(),
            'versions'  => $report->versions(),
            'heatmap'   => $report->heatmap(),
            'topUsers'  => $report->topUsers(),
            'hasEvents' => $summary['events']['value'] > 0 || $summary['events']['previous'] > 0,
        ];
    }
}
