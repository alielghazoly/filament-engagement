<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Uniparticle\FilamentEngagement\Models\Campaign;
use Uniparticle\FilamentEngagement\Push\PushReport;

class Campaigns extends EngagementPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'engagement/campaigns';

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Push Campaigns';

    protected static ?string $title = 'Push Campaigns';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'engagement::pages.table';

    /** @var array<string, array<string, mixed>> */
    private array $results = [];

    public function setupProblem(): ?string
    {
        return null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Campaign::query())
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->description(fn (Campaign $record): string => $record->code),
                Tables\Columns\TextColumn::make('segment_name')->label('Segment')->searchable(),
                Tables\Columns\TextColumn::make('eligible')->label('Users')->numeric(),
                Tables\Columns\TextColumn::make('accepted')
                    ->label('Reached')
                    ->state(fn (Campaign $record): string => number_format($this->results($record)['sent']['users_reached']))
                    ->tooltip('Users for whom Firebase accepted the push. Not proof of delivery.'),
                Tables\Columns\TextColumn::make('opened')
                    ->state(fn (Campaign $record): string => $this->withRate($record, 'opened', 'open_rate')),
                Tables\Columns\TextColumn::make('clicked')
                    ->state(fn (Campaign $record): string => $this->withRate($record, 'clicked', 'click_rate')),
                Tables\Columns\TextColumn::make('created_at')->label('Created')->dateTime('j M Y H:i'),
            ])
            ->actions([
                Tables\Actions\Action::make('results')
                    ->icon('heroicon-o-chart-bar')
                    ->modalHeading(fn (Campaign $record): string => $record->name)
                    ->modalContent(function (Campaign $record) {
                        $report = app(PushReport::class);

                        return view('engagement::partials.campaign-results', [
                            'campaign'  => $record,
                            'results'   => $this->results($record),
                            'platforms' => $report->byPlatform([$record->notification_id]),
                            'failures'  => $report->failures([$record->notification_id]),
                        ]);
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->emptyStateHeading('No campaigns yet')
            ->emptyStateDescription('Send a push from the Segments page.');
    }

    /** @return array<string, mixed> */
    private function results(Campaign $campaign): array
    {
        return $this->results[$campaign->notification_id] ??= app(PushReport::class)->each([$campaign->notification_id])[0];
    }

    private function withRate(Campaign $campaign, string $field, string $rate): string
    {
        $results = $this->results($campaign);

        return number_format($results[$field]['users'])
            . ($results[$rate] === null ? '' : " ({$results[$rate]}%)");
    }
}
