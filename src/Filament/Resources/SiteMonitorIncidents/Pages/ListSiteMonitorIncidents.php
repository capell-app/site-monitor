<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\Pages;

use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\SiteMonitorIncidentResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListSiteMonitorIncidents extends ListRecords
{
    protected static string $resource = SiteMonitorIncidentResource::class;

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $open = SiteMonitorIncidentResource::getEloquentQuery()
            ->setEagerLoads([])
            ->reorder()
            ->where('status', SiteMonitorIncidentStatus::Open)
            ->count();

        $tab = fn (SiteMonitorIncidentStatus $status): Tab => Tab::make($status->getLabel())
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));

        return [
            'all' => Tab::make(__('capell-admin::generic.all')),
            'open' => $tab(SiteMonitorIncidentStatus::Open)
                ->badge($open ?: null)
                ->badgeColor('danger'),
            'resolved' => $tab(SiteMonitorIncidentStatus::Resolved),
        ];
    }
}
