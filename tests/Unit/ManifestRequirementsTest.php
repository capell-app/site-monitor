<?php

declare(strict_types=1);

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Contracts\Extensions\ExtensionContribution;
use Capell\Core\Contracts\Extensions\RegistersExtensionAdminResource;
use Capell\Core\Contracts\Extensions\RunsScheduledExtensionJob;
use Capell\SiteMonitor\Console\Commands\RunSiteMonitorCommand;
use Capell\SiteMonitor\Console\Commands\SeedSiteMonitorScreenshotFixtureCommand;
use Capell\SiteMonitor\Console\Commands\SiteMonitorDoctorCommand;
use Capell\SiteMonitor\Events\SiteMonitorIncidentOpened;
use Capell\SiteMonitor\Events\SiteMonitorIncidentResolved;
use Capell\SiteMonitor\Filament\Pages\SiteMonitorDashboardPage;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\SiteMonitorIncidentResource;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorTargets\SiteMonitorTargetResource;
use Capell\SiteMonitor\Health\SiteMonitorHealthCheck;
use Capell\SiteMonitor\Manifest\SiteMonitorConsoleCommandsContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorDashboardPageContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorHealthContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorIncidentModelContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorIncidentResourceContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorRunModelContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorScheduledChecksContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorTargetModelContribution;
use Capell\SiteMonitor\Manifest\SiteMonitorTargetResourceContribution;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Models\SiteMonitorRun;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Capell\SiteMonitor\Providers\AdminServiceProvider;
use Capell\SiteMonitor\Providers\SiteMonitorServiceProvider;
use Capell\Tests\Support\CapellManifest;
use Illuminate\Support\ServiceProvider;

it('declares the implemented package surfaces in capell manifest', function (): void {
    $manifest = capell_json_file_array(__DIR__ . '/../../capell.json');
    $contributes = data_get($manifest, 'contributes');

    throw_unless(is_array($contributes), RuntimeException::class, 'Expected Site Monitor manifest contributions.');

    expect(data_get($manifest, 'providers.runtime', []))->toContain(SiteMonitorServiceProvider::class)
        ->and(data_get($manifest, 'providers.admin', []))->toContain(AdminServiceProvider::class)
        ->and(data_get($manifest, 'database.migrations'))->toBeTrue()
        ->and(data_get($manifest, 'commands.run'))->toBe('capell:site-monitor:run')
        ->and(data_get($manifest, 'commands.doctor'))->toBe('capell:site-monitor:doctor')
        ->and(data_get($manifest, 'capabilities', []))->toBe([])
        ->and(data_get($manifest, 'healthChecks', []))->not->toBeEmpty()
        ->and(data_get($manifest, 'security.publicSurface.routeNames', []))->toBe([])
        ->and(data_get($manifest, 'contributionTraceability.deferredContributions'))->toBe([]);

    expect($contributes)->toContain([
        'type' => 'admin-page',
        'label' => 'Monitoring overview',
        'class' => SiteMonitorDashboardPageContribution::class,
        'pageClass' => SiteMonitorDashboardPage::class,
        'labelKey' => 'capell-site-monitor::package.navigation.dashboard',
    ])
        ->and($contributes)->toContain([
            'type' => 'admin-resource',
            'label' => 'Monitor targets',
            'class' => SiteMonitorTargetResourceContribution::class,
            'resourceClass' => SiteMonitorTargetResource::class,
        ])
        ->and($contributes)->toContain([
            'type' => 'admin-resource',
            'label' => 'Monitor incidents',
            'class' => SiteMonitorIncidentResourceContribution::class,
            'resourceClass' => SiteMonitorIncidentResource::class,
        ])
        ->and($contributes)->toContain([
            'type' => 'model',
            'class' => SiteMonitorTargetModelContribution::class,
            'modelClasses' => [SiteMonitorTarget::class],
        ])
        ->and($contributes)->toContain([
            'type' => 'model',
            'class' => SiteMonitorRunModelContribution::class,
            'modelClasses' => [SiteMonitorRun::class],
        ])
        ->and($contributes)->toContain([
            'type' => 'model',
            'class' => SiteMonitorIncidentModelContribution::class,
            'modelClasses' => [SiteMonitorIncident::class],
        ])
        ->and($contributes)->toContain([
            'type' => 'scheduled-job',
            'class' => SiteMonitorScheduledChecksContribution::class,
            'command' => 'capell:site-monitor:run',
            'frequency' => 'everyMinute',
        ])
        ->and($contributes)->toContain([
            'type' => 'console-command',
            'class' => SiteMonitorConsoleCommandsContribution::class,
            'commands' => [
                'capell:site-monitor:run',
                'capell:site-monitor:doctor',
                'capell:site-monitor-screenshot-fixture',
            ],
            'commandClasses' => [
                RunSiteMonitorCommand::class,
                SiteMonitorDoctorCommand::class,
                SeedSiteMonitorScreenshotFixtureCommand::class,
            ],
        ])
        ->and($contributes)->toContain([
            'type' => 'health-check',
            'class' => SiteMonitorHealthContribution::class,
            'checkClass' => SiteMonitorHealthCheck::class,
        ]);

    foreach ($contributes as $contribution) {
        throw_unless(is_array($contribution), RuntimeException::class, 'Expected Site Monitor manifest contribution to be an array.');

        $class = $contribution['class'] ?? null;

        expect(is_string($class) ? class_implements($class) : [])->toContain(ExtensionContribution::class);
    }

    expect(class_implements(SiteMonitorTargetResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(SiteMonitorIncidentResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(SiteMonitorScheduledChecksContribution::class))->toContain(RunsScheduledExtensionJob::class)
        ->and(class_implements(SiteMonitorHealthContribution::class))->toContain(ChecksExtensionHealth::class)
        ->and(class_exists(SiteMonitorIncidentOpened::class))->toBeTrue()
        ->and(class_exists(SiteMonitorIncidentResolved::class))->toBeTrue();
});

it('declares the guarded screenshot command in the command map and contribution inventory', function (): void {
    $path = __DIR__ . '/../../capell.json';
    expect(CapellManifest::screenshotFixtureCommand($path))->toBe('capell:site-monitor-screenshot-fixture')
        ->and(CapellManifest::consoleCommandNames($path))->toContain('capell:site-monitor-screenshot-fixture')
        ->and(CapellManifest::consoleCommandClasses($path))->toContain(SeedSiteMonitorScreenshotFixtureCommand::class);
});

it('registers both target upgrade migrations for Laravel vendor publishing', function (): void {
    $paths = ServiceProvider::pathsToPublish(SiteMonitorServiceProvider::class, 'capell-site-monitor-migrations');
    $migrationFiles = array_map(basename(...), array_keys($paths));

    expect($migrationFiles)
        ->toContain('2026_11_20_000001_add_checks_windows_and_flapping_to_site_monitor_targets.php')
        ->toContain('2026_11_20_000002_add_alert_snooze_to_site_monitor_targets.php');
});
