<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets;

use BackedEnum;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\SiteMonitor\Actions\BuildSiteMonitorEvidenceAction;
use Capell\SiteMonitor\Actions\DescribeSiteMonitorFailureAction;
use Capell\SiteMonitor\Actions\OrderSiteMonitorTimestampsAction;
use Capell\SiteMonitor\Actions\QueueSiteMonitorTargetCheckAction;
use Capell\SiteMonitor\Enums\SiteMonitorCheckType;
use Capell\SiteMonitor\Enums\SiteMonitorState;
use Capell\SiteMonitor\Filament\Clusters\SiteMonitorCluster;
use Capell\SiteMonitor\Filament\Forms\Components\RecordedDetailsKeyValue;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\Pages\CreateSiteMonitorTarget;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\Pages\EditSiteMonitorTarget;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\Pages\ListSiteMonitorTargets;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Capell\SiteMonitor\Providers\SiteMonitorServiceProvider;
use Capell\SiteMonitor\Support\SiteMonitorTimeout;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Override;

final class SiteMonitorTargetResource extends Resource
{
    private const int DAILY_MINUTES = 1440;

    protected static ?string $cluster = SiteMonitorCluster::class;

    protected static ?string $slug = 'targets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $recordTitleAttribute = 'name';

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('capell-site-monitor::package.resources.targets'))
                ->description(fn (?SiteMonitorTarget $record): ?string => $record instanceof SiteMonitorTarget && BuildSiteMonitorEvidenceAction::run($record)->invalidStatusRange ? Lang::string('capell-site-monitor::package.validation.repair_status_range') : null)
                ->schema([
                    TextInput::make('name')->label(__('capell-site-monitor::package.fields.name'))->required()->maxLength(255),
                    TextInput::make('url')->label(__('capell-site-monitor::package.fields.url'))->url()->required()->maxLength(2048),
                    Select::make('check_type')->label(__('capell-site-monitor::package.fields.check_type'))->options(self::checkTypeOptions())->required()->live()->afterStateUpdated(self::suggestInterval(...)),
                    Toggle::make('enabled')->label(__('capell-site-monitor::package.fields.enabled'))->default(true),
                    Select::make('site_id')->label(__('capell-site-monitor::package.fields.site_id'))->options(self::siteOptions(...))->searchable()->required(fn (): bool => ! SiteAccess::current()->isGlobal()),
                    Select::make('language_id')->label(__('capell-site-monitor::package.fields.language_id'))->options(static fn (): array => Language::query()->orderBy('name')->pluck('name', 'id')->all())->searchable(),
                    TextInput::make('interval_minutes')->label(__('capell-site-monitor::package.fields.interval_minutes'))->numeric()->required()->minValue(1)->maxValue(65535)->default(self::integerConfig('capell-site-monitor.default_interval_minutes', 5)),
                    TextInput::make('timeout_ms')->label(__('capell-site-monitor::package.fields.timeout_ms'))->numeric()->required()->minValue(SiteMonitorTimeout::MINIMUM_MS)->maxValue(SiteMonitorTimeout::maximumMs())->default(min(self::integerConfig('capell-site-monitor.default_timeout_ms', 5000), SiteMonitorTimeout::maximumMs())),
                    TextInput::make('failure_threshold')->label(__('capell-site-monitor::package.fields.failure_threshold'))->numeric()->required()->minValue(1)->maxValue(255)->default(self::integerConfig('capell-site-monitor.default_failure_threshold', 2)),
                    TextInput::make('expected_status_minimum')->label(__('capell-site-monitor::package.fields.expected_status_minimum'))->numeric()->required()->minValue(100)->maxValue(599)->default(200)->visible(fn (Get $get): bool => $get('check_type') === SiteMonitorCheckType::HttpStatus->value),
                    TextInput::make('expected_status_maximum')->label(__('capell-site-monitor::package.fields.expected_status_maximum'))->numeric()->required()->minValue(100)->maxValue(599)->default(399)->gte('expected_status_minimum')->validationMessages(['gte' => __('capell-site-monitor::package.validation.status_range')])->helperText(__('capell-site-monitor::package.validation.status_range'))->visible(fn (Get $get): bool => $get('check_type') === SiteMonitorCheckType::HttpStatus->value),
                    TextInput::make('expected_keyword')->label(__('capell-site-monitor::package.fields.expected_keyword'))->maxLength(255)->visible(fn (Get $get): bool => $get('check_type') === SiteMonitorCheckType::HttpStatus->value),
                    TextInput::make('max_response_ms')->label(__('capell-site-monitor::package.fields.max_response_ms'))->numeric()->minValue(1)->visible(fn (Get $get): bool => $get('check_type') === SiteMonitorCheckType::HttpStatus->value),
                    DateTimePicker::make('maintenance_starts_at')->label(__('capell-site-monitor::package.fields.maintenance_starts_at')),
                    DateTimePicker::make('maintenance_ends_at')->label(__('capell-site-monitor::package.fields.maintenance_ends_at'))->after('maintenance_starts_at'),
                    DateTimePicker::make('alerts_snoozed_until')->label(__('capell-site-monitor::package.fields.alerts_snoozed_until'))->helperText(__('capell-site-monitor::package.validation.snooze_help')),
                    TextInput::make('source_package')->label(__('capell-site-monitor::package.fields.source_package'))->maxLength(255),
                    TextInput::make('source_key')->label(__('capell-site-monitor::package.fields.source_key'))->maxLength(255),
                    TextInput::make('route_name')->label(__('capell-site-monitor::package.fields.route_name'))->maxLength(255),
                    RecordedDetailsKeyValue::make('metadata')->label(__('capell-site-monitor::package.fields.metadata'))->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label(__('capell-site-monitor::package.fields.name'))->searchable()->sortable()->limit(40)->tooltip(fn (SiteMonitorTarget $record): string => $record->name),
            TextColumn::make('url')->label(__('capell-site-monitor::package.fields.url'))->searchable()->limit(56)->copyable(),
            TextColumn::make('check_type')->label(__('capell-site-monitor::package.fields.check_type'))->badge()->sortable(),
            TextColumn::make('current_state')->label(__('capell-site-monitor::package.fields.current_state'))->badge()->sortable()->description(fn (SiteMonitorTarget $record): ?string => DescribeSiteMonitorFailureAction::run($record->latestRun?->error_type, $record->latestRun?->status_code)),
            TextColumn::make('evidence')->label(__('capell-site-monitor::package.fields.evidence'))->state(fn (SiteMonitorTarget $record): string => BuildSiteMonitorEvidenceAction::run($record)->label())->badge()->description(fn (SiteMonitorTarget $record): ?string => BuildSiteMonitorEvidenceAction::run($record)->guidance()),
            TextColumn::make('latestRun.response_ms')->label(__('capell-site-monitor::package.fields.response_ms'))->numeric()->suffix(' ms')->sortable(),
            TextColumn::make('consecutive_failures')->label(__('capell-site-monitor::package.fields.consecutive_failures'))->numeric()->sortable(),
            TextColumn::make('last_checked_at')->label(__('capell-site-monitor::package.fields.last_checked_at'))->dateTime()->sortable(query: fn (Builder $query, string $direction): Builder => OrderSiteMonitorTimestampsAction::run($query, 'last_checked_at', $direction)),
            TextColumn::make('next_check_at')->label(__('capell-site-monitor::package.fields.next_check_at'))->dateTime()->sortable(query: fn (Builder $query, string $direction): Builder => OrderSiteMonitorTimestampsAction::run($query, 'next_check_at', $direction))->toggleable(),
            IconColumn::make('enabled')->label(__('capell-site-monitor::package.fields.enabled'))->boolean()->sortable(),
        ])->filters([
            SelectFilter::make('current_state')
                ->label(__('capell-site-monitor::package.fields.current_state'))
                ->options(SiteMonitorState::class),
            TernaryFilter::make('enabled')
                ->label(__('capell-site-monitor::package.fields.enabled')),
        ])->recordActions([
            self::runNowAction(),
        ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return SiteMonitorTarget::class;
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(parent::getEloquentQuery())->with(['latestRun', 'openIncident']);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-site-monitor::package.resources.targets');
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
            'index' => ListSiteMonitorTargets::route('/'),
            'create' => CreateSiteMonitorTarget::route('/create'),
            'edit' => EditSiteMonitorTarget::route('/{record}/edit'),
        ];
    }

    /** A certificate or a domain changes its date once in months, so a new target asks for it once a day. */
    private static function suggestInterval(mixed $state, Get $get, Set $set, string $operation): void
    {
        $minutes = $get('interval_minutes');
        $default = self::integerConfig('capell-site-monitor.default_interval_minutes', 5);

        if ($operation !== 'create' || ! is_numeric($minutes) || ! in_array((int) $minutes, [$default, self::DAILY_MINUTES], true)) {
            return;
        }

        $type = $state instanceof SiteMonitorCheckType ? $state->value : $state;
        $set('interval_minutes', $type === SiteMonitorCheckType::HttpStatus->value ? $default : self::DAILY_MINUTES);
    }

    /**
     * @return array<string, string>
     */
    private static function checkTypeOptions(): array
    {
        return collect(SiteMonitorCheckType::cases())
            ->mapWithKeys(static fn (SiteMonitorCheckType $type): array => [$type->value => $type->getLabel()])
            ->all();
    }

    private static function runNowAction(): Action
    {
        return Action::make('run_now')
            ->label(__('capell-site-monitor::package.actions.run_now'))
            ->icon('heroicon-o-play')
            ->authorize(fn (SiteMonitorTarget $record): bool => Gate::allows('update', $record))
            ->disabled(fn (SiteMonitorTarget $record): bool => ! $record->enabled)
            ->tooltip(fn (SiteMonitorTarget $record): ?string => $record->enabled ? null : Lang::string('capell-site-monitor::package.actions.enable_before_running'))
            ->action(function (SiteMonitorTarget $record): void {
                Gate::authorize('update', $record);
                if (! QueueSiteMonitorTargetCheckAction::run($record)) {
                    Notification::make('capell_site_monitor_target_check_not_queued')
                        ->title(__('capell-site-monitor::package.actions.enable_before_running'))
                        ->warning()
                        ->send();

                    return;
                }

                Notification::make('capell_site_monitor_target_check_queued')
                    ->title(__('capell-site-monitor::package.notifications.target_check_queued'))
                    ->success()
                    ->send();
            });
    }

    /** @return array<int, string> */
    private static function siteOptions(): array
    {
        return SiteScope::applyForCurrentActor(Site::query(), 'id')
            ->get(['id', 'name'])
            ->mapWithKeys(static fn (Site $site): array => [$site->id => (string) $site->name])
            ->all();
    }

    private static function integerConfig(string $key, int $default): int
    {
        $value = config($key);

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }
}
