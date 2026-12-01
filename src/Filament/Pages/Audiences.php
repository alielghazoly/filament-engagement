<?php

namespace Uniparticle\FilamentEngagement\Filament\Pages;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Url;
use Throwable;
use Uniparticle\FilamentEngagement\Audiences\Audiences as AudienceRepository;
use Uniparticle\FilamentEngagement\Contracts\NotificationSender;

class Audiences extends EngagementPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'engagement/audiences';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Audiences';

    protected static ?string $title = 'Audiences';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'engagement::pages.audiences';

    #[Url]
    public ?string $type = null;

    #[Url]
    public ?string $item = null;

    /** @var array<int, string> */
    public array $signals = [];

    public ?string $from = null;

    public ?string $until = null;

    public function mount(): void
    {
        $this->form->fill([
            'type'    => $this->type,
            'item'    => $this->item,
            'signals' => $this->allSignals($this->type),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Section::make()->columns(2)->schema([
                Select::make('type')
                    ->label('What did they engage with?')
                    ->options(fn (): array => array_map(fn (array $d) => $d['label'], $this->audiences()->all()))
                    ->live()
                    ->afterStateUpdated(function (?string $state) {
                        $this->item = null;
                        $this->signals = $this->allSignals($state);
                        $this->refreshAudience();
                    }),
                Select::make('item')
                    ->label('Which one?')
                    ->placeholder('Search by title or ID')
                    ->searchable()
                    ->options(fn (): array => $this->type ? $this->audiences()->items($this->type) : [])
                    ->getSearchResultsUsing(fn (string $search): array => $this->type ? $this->audiences()->items($this->type, $search) : [])
                    ->getOptionLabelUsing(fn ($value): ?string => $this->audiences()->itemLabel((string) $this->type, (string) $value))
                    ->disabled(fn (): bool => $this->type === null)
                    ->live()
                    ->afterStateUpdated(fn () => $this->refreshAudience()),
                CheckboxList::make('signals')
                    ->label('Include users who')
                    ->options(fn (): array => array_map(
                        fn (array $source) => $source['label'],
                        $this->audiences()->find($this->type)['sources'] ?? [],
                    ))
                    ->visible(fn (): bool => $this->audiences()->find($this->type) !== null)
                    ->columns(2)
                    ->live()
                    ->afterStateUpdated(fn () => $this->refreshAudience())
                    ->columnSpanFull(),
                DatePicker::make('from')->label('From')->live()->afterStateUpdated(fn () => $this->refreshAudience()),
                DatePicker::make('until')->label('Until')->live()->afterStateUpdated(fn () => $this->refreshAudience()),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        $columns = [];

        foreach ((array) config('engagement.users.columns') as $attribute => $label) {
            $columns[] = Tables\Columns\TextColumn::make($attribute)->label($label)->searchable()->placeholder('—')->copyable();
        }

        $reachable = config('engagement.users.reachable');

        return $table
            ->query(fn (): Builder => $this->audienceQuery()
                ->when($reachable, fn (Builder $q) => $q->withExists("{$reachable} as engagement_reachable")))
            ->defaultSort(fn (Builder $query): Builder => $this->selection() === null
                ? $query
                : $query->orderByDesc('engagement_audience.engagement_last_at'))
            ->columns([
                Tables\Columns\TextColumn::make(config('engagement.users.name_attribute'))
                    ->label('User')
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn ($record): string => "ID {$record->getKey()}"),
                ...$columns,
                Tables\Columns\TextColumn::make('engagement_signals')
                    ->label('Did')
                    ->badge()
                    ->state(fn ($record): array => array_map(
                        fn (string $signal) => $this->audiences()->find($this->type)['sources'][$signal]['label'] ?? $signal,
                        array_filter(explode(',', (string) $record->engagement_signals)),
                    )),
                Tables\Columns\TextColumn::make('engagement_times')->label('Times'),
                Tables\Columns\TextColumn::make('engagement_last_at')->label('Last time')->dateTime('j M Y H:i'),
                Tables\Columns\IconColumn::make('engagement_reachable')
                    ->label('Push')
                    ->boolean()
                    ->tooltip(fn ($record): string => $record->engagement_reachable ? 'Has a registered device' : 'No registered device')
                    ->visible((bool) $reachable),
            ])
            ->headerActions([
                Tables\Actions\Action::make('notifyAll')
                    ->label(fn (): string => 'Send notification to all ' . number_format($this->audienceCount()))
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (): bool => $this->sender() !== null && $this->audienceCount() > 0)
                    ->modalHeading(fn (): string => 'Send to ' . number_format($this->audienceCount()) . ' users')
                    ->modalDescription(fn (): ?string => $this->audiences()->itemLabel((string) $this->type, $this->item))
                    ->modalSubmitActionLabel('Send notification')
                    ->form(fn (): array => $this->sender()?->fields((string) $this->type, (string) $this->item) ?? [])
                    ->action(fn (array $data) => $this->deliver(
                        $this->selection() === null ? [] : $this->audienceQuery()
                            ->pluck($this->audiences()->userModel()->getQualifiedKeyName())
                            ->all(),
                        $data,
                    )),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('notifySelected')
                    ->label('Send notification to selected')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (): bool => $this->sender() !== null)
                    ->modalSubmitActionLabel('Send notification')
                    ->form(fn (): array => $this->sender()?->fields((string) $this->type, (string) $this->item) ?? [])
                    ->action(fn (Collection $records, array $data) => $this->deliver($records->modelKeys(), $data))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading(fn (): string => $this->selection() === null ? 'Choose an item' : 'Nobody yet')
            ->emptyStateDescription(fn (): string => $this->selection() === null
                ? 'Pick a type and an item above to see who engaged with it.'
                : 'No signed-in user matches these choices.')
            ->paginated([25, 50, 100]);
    }

    public function setupProblem(): ?string
    {
        return $this->audiences()->setupProblem();
    }

    /** @return array{users: int, reachable: int|null, anonymous: int}|null */
    public function stats(): ?array
    {
        $selection = $this->selection();

        if ($selection === null) {
            return null;
        }

        $reachable = config('engagement.users.reachable');

        return [
            'users'     => $this->audienceCount(),
            'reachable' => $reachable ? $this->audienceQuery()->whereHas($reachable)->count() : null,
            'anonymous' => $this->audiences()->anonymousCount(...$selection),
        ];
    }

    /** @var array<string, int> */
    private array $counts = [];

    /** @var array<string, array<int, mixed>|null> */
    private array $selections = [];

    private function audienceCount(): int
    {
        return $this->counts[$this->choices()] ??= $this->selection() === null ? 0 : $this->audienceQuery()->count();
    }

    private function choices(): string
    {
        return (string) json_encode([$this->type, $this->item, $this->signals, $this->from, $this->until]);
    }

    private function audienceQuery(): Builder
    {
        $selection = $this->selection();

        return $selection === null
            ? $this->audiences()->userModel()->newQuery()->whereRaw('1 = 0')
            : $this->audiences()->users(...$selection);
    }

    /**
     * The validated choices. Component properties come from the browser and the URL.
     *
     * @return array{0: string, 1: string, 2: array<int, string>, 3: string|null, 4: string|null}|null
     */
    private function selection(): ?array
    {
        $key = $this->choices();

        if (! array_key_exists($key, $this->selections)) {
            $this->selections[$key] = $this->validatedSelection();
        }

        return $this->selections[$key];
    }

    /** @return array{0: string, 1: string, 2: array<int, string>, 3: string|null, 4: string|null}|null */
    private function validatedSelection(): ?array
    {
        $definition = $this->audiences()->find($this->type);

        if ($definition === null || $this->setupProblem() !== null) {
            return null;
        }

        $signals = array_values(array_intersect(array_keys($definition['sources']), $this->signals));

        if ($signals === [] || $this->audiences()->itemLabel($this->type, $this->item) === null) {
            return null;
        }

        return [$this->type, $this->item, $signals, $this->date($this->from), $this->date($this->until)];
    }

    private function date(?string $value): ?string
    {
        return $value !== null && preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $match) ? $match[1] : null;
    }

    /** @return array<int, string> */
    private function allSignals(?string $type): array
    {
        // a source marked "default => false" (such as impressions) starts unticked
        return array_keys(array_filter(
            $this->audiences()->find($type)['sources'] ?? [],
            fn (array $source) => $source['default'] ?? true,
        ));
    }

    private function refreshAudience(): void
    {
        $this->deselectAllTableRecords();
        $this->resetPage();
    }

    /**
     * @param array<int, int|string> $userIds
     * @param array<string, mixed> $data
     */
    private function deliver(array $userIds, array $data): void
    {
        abort_unless(static::canAccess(), 403);

        $max = (int) config('engagement.notifications.max_recipients');
        $sender = $this->sender();

        if ($sender === null || $this->selection() === null || $userIds === []) {
            Notification::make()->warning()->title('There is nobody to send to.')->send();

            return;
        }

        if (count($userIds) > $max) {
            Notification::make()->danger()
                ->title('Too many recipients')
                ->body('One notification can go to at most ' . number_format($max) . ' users. Narrow the dates or select users.')
                ->send();

            return;
        }

        try {
            $message = $sender->send($userIds, $data, $this->type, $this->item);
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->title('The notification was not sent')->body('Details are in the application log.')->send();

            return;
        }

        Log::info('engagement audience notification', [
            'admin_id'   => auth()->id(),
            'audience'   => $this->type,
            'item'       => $this->item,
            'recipients' => count($userIds),
        ]);

        Notification::make()->success()->title($message)->send();
    }

    private function sender(): ?NotificationSender
    {
        $class = config('engagement.notifications.sender');

        return $class ? app($class) : null;
    }

    private function audiences(): AudienceRepository
    {
        return app(AudienceRepository::class);
    }
}
