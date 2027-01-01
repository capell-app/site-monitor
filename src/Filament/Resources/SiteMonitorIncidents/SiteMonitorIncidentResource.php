<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\SiteMonitor\Actions\DescribeSiteMonitorFailureAction;
use Capell\SiteMonitor\Actions\OrderSiteMonitorTimestampsAction;
use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Filament\Clusters\SiteMonitorCluster;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\Pages\EditSiteMonitorIncident;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\Pages\ListSiteMonitorIncidents;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Providers\SiteMonitorServiceProvider;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class SiteMonitorIncidentResource extends Resource
{
    protected static ?string $cluster = SiteMonitorCluster::class;

    protected static ?string $slug = 'incidents';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $recordTitleAttribute = 'summary';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-site-monitor::package.resources.incidents'))
                ->schema([
                    Select::make('status')->label(__('capell-site-monitor::package.fields.status'))->options(self::statusOptions())->disabled()->dehydrated(false),
                    TextInput::make('severity')->label(__('capell-site-monitor::package.fields.severity'))->required()->maxLength(120),
                    Textarea::make('summary')->label(__('capell-site-monitor::package.fields.summary'))->required()->rows(3)->columnSpanFull(),
                    TextInput::make('failure_count')->label(__('capell-site-monitor::package.fields.failure_count'))->numeric()->disabled()->dehydrated(false),
                    Text::make(fn (SiteMonitorIncident $record): string => self::operatorHistory($record))->columnSpanFull(),
                    Text::make(__('capell-site-monitor::package.actions.manual_transition_help'))->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('target.name')->label(__('capell-site-monitor::package.fields.target'))->searchable()->sortable()->limit(40)->tooltip(fn (SiteMonitorIncident $record): ?string => $record->target?->name),
            TextColumn::make('status')->label(__('capell-site-monitor::package.fields.status'))->badge()->sortable(),
            TextColumn::make('severity')->label(__('capell-site-monitor::package.fields.severity'))->badge()->sortable(),
            TextColumn::make('summary')->label(__('capell-site-monitor::package.fields.summary'))->searchable()->limit(60)->description(fn (SiteMonitorIncident $record): ?string => self::reason($record)),
            TextColumn::make('failure_count')->label(__('capell-site-monitor::package.fields.failure_count'))->numeric()->sortable(),
            TextColumn::make('opened_at')->label(__('capell-site-monitor::package.fields.opened_at'))->dateTime()->sortable(query: fn (Builder $query, string $direction): Builder => OrderSiteMonitorTimestampsAction::run($query, 'opened_at', $direction)),
            TextColumn::make('last_failure_at')->label(__('capell-site-monitor::package.fields.last_failure_at'))->dateTime()->sortable(query: fn (Builder $query, string $direction): Builder => OrderSiteMonitorTimestampsAction::run($query, 'last_failure_at', $direction))->toggleable(),
            TextColumn::make('resolved_at')->label(__('capell-site-monitor::package.fields.resolved_at'))->dateTime()->sortable(query: fn (Builder $query, string $direction): Builder => OrderSiteMonitorTimestampsAction::run($query, 'resolved_at', $direction))->toggleable(),
        ])->defaultSort('id', 'desc');
    }

    #[Override]
    public static function getModel(): string
    {
        return SiteMonitorIncident::class;
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('target', static fn (Builder $query): Builder => SiteScope::applyForCurrentActor($query))
            ->with(['target', 'latestRun']);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-site-monitor::package.resources.incidents');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(SiteMonitorServiceProvider::$packageName);
    }

    /**
     * @return array<string, PageRegistration>
     */
    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListSiteMonitorIncidents::route('/'),
            'edit' => EditSiteMonitorIncident::route('/{record}/edit'),
        ];
    }

    private static function operatorHistory(SiteMonitorIncident $record): string
    {
        $history = $record->metadata['operator_transitions'] ?? [];
        if (! is_array($history) || $history === []) {
            return __('capell-site-monitor::package.incident_history.empty');
        }

        return collect($history)->map(static function (mixed $entry): string {
            if (! is_array($entry)) {
                return '';
            }

            return __('capell-site-monitor::package.incident_history.entry', [
                'actor' => is_string($entry['actorId'] ?? null) ? $entry['actorId'] : '',
                'status' => is_string($entry['toStatus'] ?? null) ? __('capell-site-monitor::package.incident_statuses.' . $entry['toStatus']) : '',
                'at' => is_string($entry['occurredAt'] ?? null) ? $entry['occurredAt'] : '',
                'reason' => is_string($entry['reason'] ?? null) ? $entry['reason'] : '',
            ]);
        })->implode(' | ');
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return collect(SiteMonitorIncidentStatus::cases())
            ->mapWithKeys(static fn (SiteMonitorIncidentStatus $status): array => [$status->value => $status->getLabel()])
            ->all();
    }

    /** Read from the incident itself, so the reason still stands there once the target passes again. */
    private static function reason(SiteMonitorIncident $incident): ?string
    {
        $errorType = $incident->metadata['last_error_type'] ?? null;
        $statusCode = $incident->metadata['last_status_code'] ?? null;

        return DescribeSiteMonitorFailureAction::run(is_string($errorType) ? $errorType : null, is_int($statusCode) ? $statusCode : null);
    }
}
