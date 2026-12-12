<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Filament\Clusters;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Filament\Clusters\Cluster;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Override;

/**
 * Groups the package's screens behind one sidebar item; its screens appear as
 * the cluster's sub-navigation.
 */
final class SiteMonitorCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $slug = 'site-monitor';

    // Core silences the inherited flag on every contributed page; a cluster is the sidebar entry, so it keeps its own.
    protected static bool $shouldRegisterNavigation = true;

    /**
     * A cluster has no screen of its own: let in only someone who can open one of its screens, so others get a 403
     * rather than an empty page.
     */
    #[Override]
    public static function canAccess(): bool
    {
        return self::canAccessClusteredComponents();
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-site-monitor::cluster.label');
    }

    #[Override]
    public static function getClusterBreadcrumb(): string
    {
        return (string) __('capell-site-monitor::cluster.label');
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Reports;
    }

    /**
     * The Site Health dashboard subpage already answers at /site-monitor, so the cluster's own
     * landing (which only redirects to its first screen) sits one level down. The slug stays
     * "site-monitor", so the screens keep their site-monitor/targets and site-monitor/incidents addresses.
     */
    #[Override]
    public static function getRoutePath(Panel $panel): string
    {
        return '/' . self::getSlug($panel) . '/monitoring';
    }
}
