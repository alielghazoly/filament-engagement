<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Livewire\Attributes\Url;
use Uniparticle\FilamentEngagement\Reports\UsageReport;

class CallsDashboard extends EngagementPage
{
    protected static ?string $slug = 'engagement/calls';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'API Calls';

    protected static ?string $title = 'API Calls';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'engagement::pages.calls';

    #[Url]
    public string $period = '7d';

    #[Url]
    public string $kind = 'all';

    #[Url]
    public string $audience = 'all';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = new UsageReport($this->period, $this->kind, $this->audience);

        return [
            'report'    => $report,
            'summary'   => $report->summary(),
            'active'    => $report->activeUsers(),
            'repeat'    => $report->repeatVisitors(),
            'timeline'  => $report->timeline(),
            'popular'   => $report->operations('popular'),
            'rare'      => $report->operations('rare', 8),
            'failing'   => $report->operations('failing', 6),
            'slow'      => $report->operations('slow', 6),
            'unused'    => $report->unusedOperations(),
            'platforms' => $report->platforms(),
            'heatmap'   => $report->heatmap(),
            'topUsers'  => $report->topUsers(),
        ];
    }
}
