<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Reports\EventsOverview;

/** The events the apps sent, newest first. */
class ActivityLog extends EngagementPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'engagement/activity';

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Activity Log';

    protected static ?string $title = 'Activity Log';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'engagement::pages.activity';

    public function table(Table $table): Table
    {
        $nameAttribute = config('engagement.users.name_attribute');
        $catalog = collect((array) config('engagement.catalog'));

        return $table
            ->query(AppEvent::query()->with('user'))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')
                    ->label('Time')
                    ->dateTime('j M H:i:s')
                    ->sortable(),
                Tables\Columns\TextColumn::make('visitor')
                    ->label('Visitor')
                    ->state(fn (AppEvent $record): string => $record->is_guest
                        ? 'Anonymous · ' . substr($record->visitor_key, 6, 8)
                        : ($record->user?->getAttribute($nameAttribute) ?: "User #{$record->user_id}"))
                    ->description(fn (AppEvent $record): ?string => $record->is_guest ? null : "ID {$record->user_id}")
                    ->badge(fn (AppEvent $record): bool => $record->is_guest)
                    ->color(fn (AppEvent $record): ?string => $record->is_guest ? 'gray' : null),
                Tables\Columns\TextColumn::make('name')
                    ->label('Event')
                    ->searchable()
                    ->description(fn (AppEvent $record): ?string => $record->section),
                Tables\Columns\TextColumn::make('content')
                    ->label('Content')
                    ->state(fn (AppEvent $record): ?string => $record->content_id === null ? null : "{$record->content_type} #{$record->content_id}")
                    ->placeholder('—')
                    ->description(fn (AppEvent $record): ?string => $record->campaign_id === null ? null : "Campaign {$record->campaign_id}"),
                Tables\Columns\TextColumn::make('screen_name')
                    ->label('Screen')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('platform')
                    ->placeholder('—')
                    ->description(fn (AppEvent $record): ?string => $record->app_version)
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('name')
                    ->label('Event')
                    ->options($catalog->keys()->mapWithKeys(fn (string $name) => [$name => $name])->all())
                    ->searchable(),
                Tables\Filters\SelectFilter::make('section')
                    ->options($catalog->pluck('section')->filter()->unique()->sort()->mapWithKeys(fn (string $section) => [$section => $section])->all()),
                Tables\Filters\SelectFilter::make('platform')
                    ->options(array_diff_key(EventsOverview::platforms(), ['all' => true])),
                Tables\Filters\TernaryFilter::make('is_guest')
                    ->label('Visitor')
                    ->trueLabel('Anonymous')
                    ->falseLabel('Signed-in'),
                Tables\Filters\Filter::make('user')
                    ->form([TextInput::make('user_id')->label('User ID')->numeric()])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['user_id'] ?? null,
                        fn (Builder $q, $id) => $q->where('user_id', (int) $id),
                    )),
                Tables\Filters\Filter::make('content')
                    ->form([TextInput::make('content_type')->label('Content type'), TextInput::make('content_id')->label('Content ID')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['content_type'] ?? null, fn (Builder $q, $type) => $q->where('content_type', $type))
                        ->when($data['content_id'] ?? null, fn (Builder $q, $id) => $q->where('content_id', (string) $id))),
                Tables\Filters\Filter::make('occurred')
                    ->form([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('occurred_at', '>=', "{$date} 00:00:00"))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('occurred_at', '<=', "{$date} 23:59:59"))),
            ])
            ->paginated([25, 50, 100]);
    }
}
