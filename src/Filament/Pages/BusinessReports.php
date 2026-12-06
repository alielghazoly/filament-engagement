<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;
use Throwable;
use Uniparticle\FilamentEngagement\Contracts\BusinessReport;
use Uniparticle\FilamentEngagement\Reports\BusinessQuery;
use Uniparticle\FilamentEngagement\Reports\ReportQuery;

/**
 * Every report registered under "business" in the config, shown in the admin panel.
 * A report may add `public function title(): string` to name its tab.
 */
class BusinessReports extends EngagementPage
{
    protected static ?string $slug = 'engagement/business';

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Business Reports';

    protected static ?string $title = 'Business Reports';

    protected static ?int $navigationSort = 20;

    protected static string $view = 'engagement::pages.business';

    private const PERIODS = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days'];

    #[Url]
    public string $report = '';

    #[Url]
    public string $period = '30d';

    #[Url]
    public string $interval = 'day';

    #[Url]
    public string $community = 'all';

    /** @return array<string, string> report name => title */
    public function tabs(): array
    {
        $tabs = [];

        foreach (array_keys((array) config('engagement.business')) as $name) {
            $instance = $this->instance((string) $name);
            $tabs[$name] = $instance !== null && method_exists($instance, 'title')
                ? (string) $instance->title()
                : ucfirst(str_replace(['_', '-'], ' ', (string) $name));
        }

        return $tabs;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tabs = $this->tabs();
        $name = isset($tabs[$this->report]) ? $this->report : (string) array_key_first($tabs);
        $instance = $this->instance($name);
        $parameters = $instance?->parameters() ?? [];

        $problem = ReportQuery::directoryProblem();
        $communities = $problem === null ? ReportQuery::directory()->communities() : [];

        $data = null;
        $error = null;

        if ($instance !== null) {
            try {
                $data = $this->build($instance, $parameters);
            } catch (Throwable $e) {
                report($e);
                $error = 'This report could not be built: ' . $e->getMessage();
            }

            if (is_array($data) && isset($data['__errors'])) {
                $error = collect($data['__errors'])->flatten()->implode(' ');
                $data = null;
            }
        }

        return [
            'tabs'        => $tabs,
            'current'     => $name,
            'description' => $instance?->description(),
            'periods'     => self::PERIODS,
            'intervals'   => isset($parameters['interval']) ? ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'] : [],
            'communities' => $communities,
            'data'        => $data,
            'error'       => $error,
        ];
    }

    /** @return array<string, mixed> */
    private function build(BusinessReport $report, array $parameters): array
    {
        $days = (int) rtrim(array_key_exists($this->period, self::PERIODS) ? $this->period : '30d', 'd');
        $to = CarbonImmutable::today();

        $input = ['from' => $to->subDays($days - 1)->toDateString(), 'to' => $to->toDateString()];

        if ($this->community !== 'all' && ctype_digit($this->community) && ReportQuery::directoryProblem() === null) {
            $input['community'] = $this->community;
        }

        if (isset($parameters['interval']) && in_array($this->interval, ['day', 'week', 'month'], true)) {
            $input['interval'] = $this->interval;
        }

        $query = BusinessQuery::parse($input, $parameters);

        return is_array($query) ? ['__errors' => $query] : $report->build($query);
    }

    private function instance(string $name): ?BusinessReport
    {
        $class = ((array) config('engagement.business'))[$name] ?? null;

        return $class === null ? null : app($class);
    }
}
