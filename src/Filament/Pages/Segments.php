<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Forms\Components\Builder as Conditions;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use Uniparticle\FilamentEngagement\Models\Segment;
use Uniparticle\FilamentEngagement\Push\CampaignException;
use Uniparticle\FilamentEngagement\Push\Campaigns as CampaignService;
use Uniparticle\FilamentEngagement\Reports\ReportQuery;
use Uniparticle\FilamentEngagement\Segments\Segments as SegmentService;

class Segments extends EngagementPage implements HasTable
{
    use InteractsWithTable;

    private const SHOWN_USERS = 100;

    protected static ?string $slug = 'engagement/segments';

    protected static ?string $navigationIcon = 'heroicon-o-funnel';

    protected static ?string $navigationLabel = 'Segments';

    protected static ?string $title = 'Segments';

    protected static ?int $navigationSort = 4;

    protected static string $view = 'engagement::pages.table';

    public function setupProblem(): ?string
    {
        return $this->segments()->setupProblem();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Segment::query())
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->description(fn (Segment $record): ?string => $record->description),
                Tables\Columns\TextColumn::make('conditions')
                    ->state(fn (Segment $record): array => $this->describe($record))
                    ->badge()
                    ->wrap(),
                Tables\Columns\TextColumn::make('size')->label('Users')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('refreshed_at')->label('Refreshed')->since()->sortable()->placeholder('never'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('create')
                    ->label('New segment')
                    ->icon('heroicon-o-plus')
                    ->visible(fn (): bool => $this->setupProblem() === null)
                    ->form(fn (): array => $this->segmentForm())
                    ->modalWidth('3xl')
                    ->action(fn (array $data, Tables\Actions\Action $action) => $this->save(new Segment(), $data, $action)),
            ])
            ->actions([
                Tables\Actions\Action::make('send')
                    ->label('Send push')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (): bool => $this->campaigns()->channel() !== null && $this->setupProblem() === null)
                    ->mountUsing(function (Segment $record, Form $form) {
                        // the numbers in the dialog are for the members as of now
                        $this->segments()->refresh($record);
                        $form->fill(['code' => 'CMP-' . now()->format('Ymd-His'), 'name' => mb_substr($record->name, 0, 100)]);
                    })
                    ->modalHeading(fn (Segment $record): string => "Send a push to “{$record->name}”")
                    ->modalDescription(fn (Segment $record): string => $this->audienceSummary($record))
                    ->modalSubmitActionLabel('Send push')
                    ->form(fn (): array => [
                        TextInput::make('code')
                            ->label('Campaign ID')
                            ->helperText('Created automatically.')
                            ->default(fn (): string => 'cmp-' . now()->format('ymd-His') . '-' . Str::lower(Str::random(4)))
                            ->disabled()
                            ->dehydrated()
                            ->required()
                            ->maxLength(64)
                            ->regex(CampaignService::CODE),
                        TextInput::make('name')->label('Campaign name')->required()->maxLength(100),
                        Group::make($this->campaigns()->channel()?->fields() ?? [])->statePath('message'),
                    ])
                    ->action(fn (Segment $record, array $data, Tables\Actions\Action $action) => $this->deliver($record, $data, $action)),
                Tables\Actions\Action::make('users')
                    ->icon('heroicon-o-users')
                    ->modalHeading(fn (Segment $record): string => $record->name)
                    ->modalContent(fn (Segment $record) => view('engagement::partials.segment-users', $this->members($record)))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Tables\Actions\Action::make('refresh')
                    ->icon('heroicon-o-arrow-path')
                    ->action(function (Segment $record) {
                        $this->authorizeAction();
                        $this->segments()->refresh($record);
                        Notification::make()->success()->title(number_format($record->size) . ' users in this segment.')->send();
                    }),
                Tables\Actions\Action::make('edit')
                    ->icon('heroicon-o-pencil-square')
                    ->form(fn (): array => $this->segmentForm())
                    ->fillForm(fn (Segment $record): array => $this->formState($record))
                    ->modalWidth('3xl')
                    ->action(fn (Segment $record, array $data, Tables\Actions\Action $action) => $this->save($record, $data, $action)),
                Tables\Actions\DeleteAction::make()->before(fn () => $this->authorizeAction()),
            ])
            ->emptyStateHeading('No segments yet')
            ->emptyStateDescription('A segment is a saved list of users who match conditions you choose.');
    }

    /** @return array<int, \Filament\Forms\Components\Component> */
    private function segmentForm(): array
    {
        $blocks = [];

        foreach ($this->segments()->rules() as $name => $rule) {
            $blocks[] = Conditions\Block::make($name)
                ->label($rule->label())
                ->columns(2)
                ->schema([
                    Toggle::make('exclude')->label('Exclude these users')->columnSpanFull(),
                    ...$rule->fields(),
                ]);
        }

        return [
            TextInput::make('name')->required()->maxLength(100),
            Textarea::make('description')->maxLength(500),
            Radio::make('match')
                ->label('Users must match')
                ->options(['all' => 'all conditions', 'any' => 'at least one condition'])
                ->default('all')
                ->inline()
                ->required(),
            Conditions::make('conditions')
                ->blocks($blocks)
                ->addActionLabel('Add condition')
                ->minItems(1)
                ->maxItems((int) config('engagement.segments.max_conditions'))
                ->required(),
        ];
    }

    /** @return array<string, mixed> */
    private function formState(Segment $segment): array
    {
        return [
            'name'        => $segment->name,
            'description' => $segment->description,
            'match'       => $segment->definition['match'],
            'conditions'  => array_map(fn (array $condition) => [
                'type' => $condition['rule'],
                'data' => array_diff_key($condition, ['rule' => true]),
            ], $segment->definition['conditions']),
        ];
    }

    /** @param array<string, mixed> $data */
    private function save(Segment $segment, array $data, Tables\Actions\Action $action): void
    {
        $this->authorizeAction();

        [$definition, $errors] = $this->segments()->validate([
            'match'      => $data['match'],
            'conditions' => array_values(array_map(
                fn (array $block) => ['rule' => $block['type'], 'exclude' => (bool) ($block['data']['exclude'] ?? false)]
                    + array_diff_key($block['data'], ['exclude' => true]),
                $data['conditions'],
            )),
        ]);

        if ($errors !== []) {
            $first = array_key_first($errors);
            $number = preg_match('/conditions\.(\d+)/', $first, $match) ? 'Condition ' . ($match[1] + 1) . ': ' : '';
            Notification::make()->danger()->title('The segment was not saved')->body($number . $errors[$first][0])->send();
            $action->halt();
        }

        $segment->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'definition' => $definition]);

        if (! $segment->exists) {
            $segment->created_by = 'admin: ' . filament()->auth()->id();
        }

        $segment->save();
        $this->segments()->refresh($segment);

        Notification::make()->success()->title('Saved: ' . number_format($segment->size) . ' users match.')->send();
    }

    /** @param array<string, mixed> $data */
    private function deliver(Segment $segment, array $data, Tables\Actions\Action $action): void
    {
        $this->authorizeAction();

        try {
            $campaign = $this->campaigns()->send(
                $segment,
                $data['code'],
                $data['name'],
                $data['message'] ?? [],
                'admin: ' . filament()->auth()->id(),
            );
        } catch (CampaignException $e) {
            Notification::make()->danger()->title('The push was not sent')->body($e->getMessage())->send();
            $action->halt();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('The push was not sent')->body('Details are in the application log.')->send();
            $action->halt();

            return;
        }

        Notification::make()->success()
            ->title("Campaign {$campaign->code} created for " . number_format($campaign->eligible) . ' users.')
            ->body('The notification scheduler delivers it.')
            ->send();
    }

    private function audienceSummary(Segment $segment): string
    {
        $counts = $this->campaigns()->counts($segment);
        $excluded = collect($counts['excluded'])->filter()
            ->map(fn (int $users, string $reason) => number_format($users) . ' ' . str_replace('_', ' ', $reason))
            ->implode(', ');

        return number_format($counts['eligible']) . ' of ' . number_format($counts['selected']) . ' users will receive it.'
            . ($excluded === '' ? '' : " Left out: {$excluded}.");
    }

    /** @return array{users: array<int, array<string, mixed>>, total: int, segment: Segment} */
    private function members(Segment $segment): array
    {
        $this->authorizeAction();

        $ids = $this->segments()->members($segment)->orderBy('sm.user_id')->limit(self::SHOWN_USERS)
            ->pluck('sm.user_id')->map(fn ($id) => (int) $id)->all();
        $profiles = ReportQuery::directoryProblem() === null ? ReportQuery::directory()->profiles($ids) : [];

        Log::info('engagement segment members viewed', ['admin_id' => filament()->auth()->id(), 'segment_id' => $segment->id]);

        return [
            'users'   => array_map(fn (int $id) => ['id' => $id] + ($profiles[$id] ?? ['name' => null, 'units' => []]), $ids),
            'total'   => $segment->size,
            'segment' => $segment,
        ];
    }

    /** @return array<int, string> */
    private function describe(Segment $segment): array
    {
        $rules = $this->segments()->rules();

        return array_map(
            fn (array $condition) => ($condition['exclude'] ? 'Not: ' : '') . (isset($rules[$condition['rule']])
                ? $rules[$condition['rule']]->label()
                : $condition['rule']),
            $segment->definition['conditions'],
        );
    }

    private function authorizeAction(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function segments(): SegmentService
    {
        return app(SegmentService::class);
    }

    private function campaigns(): CampaignService
    {
        return app(CampaignService::class);
    }
}
