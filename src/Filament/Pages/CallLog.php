<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Forms\Components\DatePicker;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Uniparticle\FilamentEngagement\Models\EngagementEvent;

class CallLog extends EngagementPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'engagement/call-log';

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Call Log';

    protected static ?string $title = 'Call Log';

    protected static ?int $navigationSort = 8;

    protected static string $view = 'engagement::pages.activity';

    public function table(Table $table): Table
    {
        $nameAttribute = config('engagement.users.name_attribute');

        return $table
            ->query(EngagementEvent::query()->with('user'))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('occurred_at')
                    ->label('Time')
                    ->dateTime('j M H:i:s')
                    ->sortable(),
                Tables\Columns\TextColumn::make('visitor')
                    ->label('Visitor')
                    ->state(fn (EngagementEvent $record): string => $record->is_guest
                        ? 'Anonymous · ' . substr($record->visitor_key, 6, 8)
                        : ($record->user?->getAttribute($nameAttribute) ?: "User #{$record->user_id}"))
                    ->description(fn (EngagementEvent $record): ?string => $record->is_guest ? null : "ID {$record->user_id}")
                    ->badge(fn (EngagementEvent $record): bool => $record->is_guest)
                    ->color(fn (EngagementEvent $record): ?string => $record->is_guest ? 'gray' : null),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'query'    => 'info',
                        'mutation' => 'warning',
                        default    => 'gray',
                    }),
                Tables\Columns\TextColumn::make('name')
                    ->label('Operation')
                    ->searchable()
                    ->description(fn (EngagementEvent $record): ?string => $record->operation_name),
                Tables\Columns\IconColumn::make('success')
                    ->label('OK')
                    ->boolean()
                    ->tooltip(fn (EngagementEvent $record): ?string => $record->error_category),
                Tables\Columns\TextColumn::make('duration_ms')
                    ->label('Duration')
                    ->suffix(' ms')
                    ->sortable(),
                Tables\Columns\TextColumn::make('platform')
                    ->placeholder('—')
                    ->description(fn (EngagementEvent $record): ?string => $record->app_version)
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'query'    => 'Query',
                        'mutation' => 'Mutation',
                        'GET'      => 'GET',
                        'POST'     => 'POST',
                        'PUT'      => 'PUT',
                        'DELETE'   => 'DELETE',
                    ]),
                Tables\Filters\TernaryFilter::make('is_guest')
                    ->label('Visitor')
                    ->trueLabel('Anonymous')
                    ->falseLabel('Signed-in'),
                Tables\Filters\TernaryFilter::make('success')
                    ->label('Result')
                    ->trueLabel('Succeeded')
                    ->falseLabel('Failed'),
                Tables\Filters\Filter::make('user')
                    ->form([\Filament\Forms\Components\TextInput::make('user_id')->label('User ID')->numeric()])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['user_id'] ?? null,
                        fn (Builder $q, $id) => $q->where('user_id', (int) $id),
                    )),
                Tables\Filters\Filter::make('occurred')
                    ->form([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('occurred_at', '>=', "{$date} 00:00:00"))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('occurred_at', '<=', "{$date} 23:59:59"))),
            ])
            ->paginated([25, 50, 100]);
    }
}
