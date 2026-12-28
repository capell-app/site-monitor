<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\SiteMonitor\Filament\Clusters\SiteMonitorCluster;
use Capell\SiteMonitor\Filament\Pages\SiteMonitorDashboardPage;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\SiteMonitorIncidentResource;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\SiteMonitorTargetResource;
use Filament\Facades\Filament;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

it('shows site monitor as one Reports sidebar item with its screens inside the cluster', function (): void {
    // Catches: a screen dropping out of the cluster and coming back as its own sidebar item.
    expect(SiteMonitorCluster::getNavigationGroup())->toBe(NavigationGroupEnum::Reports)
        ->and(SiteMonitorCluster::getNavigationLabel())->toBe('Site monitor')
        ->and(SiteMonitorCluster::getClusterBreadcrumb())->toBe('Site monitor')
        ->and(SiteMonitorTargetResource::getCluster())->toBe(SiteMonitorCluster::class)
        ->and(SiteMonitorIncidentResource::getCluster())->toBe(SiteMonitorCluster::class)
        ->and(SiteMonitorTargetResource::getNavigationGroup())->toBeNull()
        ->and(SiteMonitorIncidentResource::getNavigationGroup())->toBeNull();
});

it('keeps the clustered site monitor screens at their existing admin addresses', function (): void {
    // The cluster adds its own slug in front, so screen slugs leave the package prefix out.
    expect(SiteMonitorCluster::getSlug() . '/' . SiteMonitorTargetResource::getSlug())->toBe('site-monitor/targets')
        ->and(SiteMonitorCluster::getSlug() . '/' . SiteMonitorIncidentResource::getSlug())->toBe('site-monitor/incidents');
});

it('leaves the Site Health dashboard at /site-monitor and moves only the cluster landing', function (): void {
    // Catches: the cluster and the dashboard subpage both registering /site-monitor, where the later route silently replaces the other.
    $actionsByPath = collect(Route::getRoutes()->getRoutes())
        ->mapWithKeys(static fn (RoutingRoute $route): array => [$route->uri() => $route->getActionName()]);
    $panelPath = Filament::getDefaultPanel()->getPath();

    expect($actionsByPath->get($panelPath . '/site-monitor'))->toBe(SiteMonitorDashboardPage::class)
        ->and($actionsByPath->get($panelPath . '/site-monitor/monitoring'))->toBe(SiteMonitorCluster::class);
});

/*
 * Bug caught: the overview beneath Site Health and the group with the targets carried the same name, so nobody could tell them apart.
 */
it('gives its two menu entries names of their own, in every language', function (string $locale): void {
    app()->setLocale($locale);

    expect(SiteMonitorDashboardPage::getNavigationLabel())->not->toBe(SiteMonitorCluster::getNavigationLabel());
})->with(['en', 'de']);
