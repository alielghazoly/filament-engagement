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
 *
 * Optional methods a report may add:
 *  - `title(): string`          the name of its tab
 *  - `lowerIsBetter(): array`   figures where a fall is good news (cancelled, declined ...); they are coloured accordingly
 *  - `explanations(): array`    short texts shown on hover: "key" or "section.key" => text, for cards, chips, headings and table columns
 *  - `snapshots(): array`       sections or figures that describe "now" rather than the period; they are not compared
 */
class BusinessReports extends EngagementPage
{
    protected static ?string $slug = 'engagement/business';

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Business Reports';

    protected static ?string $title = 'Business Reports';

    protected static ?int $navigationSort = 20;

    protected static string $view = 'engagement::pages.business';

    private const PERIODS = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'custom' => 'Custom'];

    /** What the controls at the top of the page mean. */
    private const PAGE_HINTS = [
        'period.7d'      => 'Shows the last 7 days, today included.',
        'period.30d'     => 'Shows the last 30 days, today included.',
        'period.90d'     => 'Shows the last 90 days, today included.',
        'period.custom'  => 'Pick your own first and last day.',
        'interval.day'   => 'Each point on the charts is one day.',
        'interval.week'  => 'Each point on the charts is one week (weeks start on Monday).',
        'interval.month' => 'Each point on the charts is one month.',
        'community'      => 'Only records of the chosen community. A resident with units in two communities is counted in both.',
        'compare'        => 'Turns on or off the comparison of every number with the period of the same length just before.',
    ];

    #[Url]
    public string $report = '';

    #[Url]
    public string $period = '30d';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $interval = 'day';

    #[Url]
    public string $community = 'all';

    #[Url]
    public bool $compare = true;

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

        [$from, $to] = $this->range();
        $days = $from->diffInDays($to) + 1;
        $earlierTo = $from->subDay();
        $earlierFrom = $earlierTo->subDays($days - 1);

        $data = null;
        $previous = null;
        $error = null;

        if ($instance !== null) {
            try {
                $data = $this->build($instance, $parameters, $from, $to);

                if ($this->compare && ! isset($data['__errors'])) {
                    $earlier = $this->build($instance, $parameters, $earlierFrom, $earlierTo);
                    $previous = isset($earlier['__errors']) ? null : $earlier;
                }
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
            'tabs'         => $tabs,
            'current'      => $name,
            'description'  => $instance?->description(),
            'periods'      => self::PERIODS,
            'intervals'    => isset($parameters['interval']) ? ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'] : [],
            'communities'  => $communities,
            'data'         => $data,
            'previous'     => $previous,
            'lowerIsBetter' => $instance !== null && method_exists($instance, 'lowerIsBetter') ? (array) $instance->lowerIsBetter() : [],
            'hints'        => $instance !== null && method_exists($instance, 'explanations') ? (array) $instance->explanations() : [],
            'pageHints'    => self::PAGE_HINTS,
            'reportHints'  => $this->reportHints(),
            'snapshots'    => $instance !== null && method_exists($instance, 'snapshots') ? (array) $instance->snapshots() : [],
            'error'        => $error,
            'range'        => [$from->toDateString(), $to->toDateString()],
            'earlier'      => $previous === null ? null : [$earlierFrom->toDateString(), $earlierTo->toDateString()],
            'maxDays'      => (int) config('engagement.reports.max_days'),
        ];
    }

    /** @return array<string, string> report name => its one-line description */
    private function reportHints(): array
    {
        $hints = [];

        foreach (array_keys((array) config('engagement.business')) as $name) {
            $hints[$name] = (string) $this->instance((string) $name)?->description();
        }

        return $hints;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function range(): array
    {
        $today = CarbonImmutable::today();

        if ($this->period === 'custom') {
            try {
                $to = $this->to !== '' ? CarbonImmutable::parse($this->to)->startOfDay() : $today;
                $from = $this->from !== '' ? CarbonImmutable::parse($this->from)->startOfDay() : $to->subDays(29);
            } catch (Throwable) {
                return [$today->subDays(29), $today];
            }

            return $from->gt($to) ? [$to, $to] : [$from, $to];
        }

        $days = (int) rtrim(array_key_exists($this->period, self::PERIODS) ? $this->period : '30d', 'd');

        return [$today->subDays($days - 1), $today];
    }

    /** @return array<string, mixed> */
    private function build(BusinessReport $report, array $parameters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $input = ['from' => $from->toDateString(), 'to' => $to->toDateString()];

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
