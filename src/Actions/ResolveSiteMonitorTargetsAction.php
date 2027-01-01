<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Actions;

use Capell\Core\Models\Site;
use Capell\DiscoveryFoundation\Actions\BuildPublicUrlRegistryAction;
use Capell\SiteMonitor\Enums\SiteMonitorCheckType;
use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Enums\SiteMonitorState;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class ResolveSiteMonitorTargetsAction
{
    use AsFake;
    use AsObject;

    private const string DISCOVERY_PACKAGE = 'capell-app/site-discovery';

    private const string NO_LONGER_LISTED = 'no_longer_listed';

    private const string PUBLIC_URL_REGISTRY_ACTION = BuildPublicUrlRegistryAction::class;

    /**
     * @return Collection<int, SiteMonitorTarget>
     */
    public function handle(?int $siteId = null, ?int $targetId = null): Collection
    {
        $this->syncSiteDiscoveryTargets();

        return SiteMonitorTarget::query()
            ->where('enabled', true)
            // A deleted site is down on purpose. Its checks wait, and go on when the site is restored.
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('site_id')
                ->orWhereIn('site_id', Site::query()->select('id')))
            ->when($siteId !== null, fn (Builder $query): Builder => $query->where('site_id', $siteId))
            ->when($targetId !== null, fn (Builder $query): Builder => $query->whereKey($targetId))
            ->orderBy('id')
            ->get()
            ->filter(static fn (SiteMonitorTarget $target): bool => $target->next_check_at === null || $target->next_check_at->lessThanOrEqualTo(CarbonImmutable::now('UTC')))
            ->sort(static fn (SiteMonitorTarget $left, SiteMonitorTarget $right): int => ($left->next_check_at <=> $right->next_check_at) ?: ($left->getKey() <=> $right->getKey()))
            ->take($this->integerConfig('capell-site-monitor.batch_size', 50))
            ->values();
    }

    private function syncSiteDiscoveryTargets(): void
    {
        if (! (bool) config('capell-site-monitor.site_discovery_auto_targets_enabled', false)) {
            return;
        }

        if (! class_exists(self::PUBLIC_URL_REGISTRY_ACTION)) {
            return;
        }

        /** @var class-string $actionClass */
        $actionClass = self::PUBLIC_URL_REGISTRY_ACTION;
        $entries = $actionClass::run();
        /** @var Collection<string, SiteMonitorTarget> $known */
        $known = SiteMonitorTarget::query()->where('source_package', self::DISCOVERY_PACKAGE)->get()->keyBy('source_key');
        $listed = [];

        foreach ($entries as $entry) {
            if (! is_object($entry)) {
                continue;
            }

            $canonicalUrl = data_get($entry, 'canonicalUrl');
            $isSitemapEligible = data_get($entry, 'isSitemapEligible');

            if (! is_string($canonicalUrl) || $canonicalUrl === '' || $isSitemapEligible !== true) {
                continue;
            }

            $sourceKey = hash('sha256', implode('|', [
                $canonicalUrl,
                $this->stringValue(data_get($entry, 'siteKey', '')),
                $this->stringValue(data_get($entry, 'languageKey', '')),
            ]));
            $title = data_get($entry, 'title');
            $routeName = data_get($entry, 'routeName');

            $listed[$sourceKey] = true;
            $target = $known->get($sourceKey) ?? new SiteMonitorTarget([
                'source_package' => self::DISCOVERY_PACKAGE,
                'source_key' => $sourceKey,
            ]);

            // The address was gone for a while and is back, for example after its page was published again.
            if (($target->metadata[self::NO_LONGER_LISTED] ?? false) === true) {
                $target->fill([
                    'enabled' => true,
                    'metadata' => Arr::except($target->metadata ?? [], [self::NO_LONGER_LISTED]),
                ]);
            }

            if (! $target->exists) {
                $target->fill([
                    'check_type' => SiteMonitorCheckType::HttpStatus,
                    'interval_minutes' => $this->integerConfig('capell-site-monitor.default_interval_minutes', 5),
                    'timeout_ms' => $this->integerConfig('capell-site-monitor.default_timeout_ms', 5000),
                    'failure_threshold' => $this->integerConfig('capell-site-monitor.default_failure_threshold', 2),
                    'expected_status_minimum' => 200,
                    'expected_status_maximum' => 399,
                    'enabled' => true,
                    'current_state' => SiteMonitorState::Unknown,
                ]);
            }

            // Discovery owns identity, not an operator's settings or recorded health.
            $target->fill([
                'site_id' => $this->nullableInteger(data_get($entry, 'siteId')),
                'language_id' => $this->nullableInteger(data_get($entry, 'languageId')),
                'name' => is_string($title) && $title !== '' ? $title : $canonicalUrl,
                'url' => $canonicalUrl,
                'route_name' => is_string($routeName) ? $routeName : null,
            ])->save();
            $known->put($sourceKey, $target);
        }

        // An empty list more likely means that nothing could be read than that every page is gone.
        if ($listed !== []) {
            $known->diffKeys($listed)->each($this->stopChecking(...));
        }
    }

    /** A deleted page or a renamed address answers "not found" on purpose, so it is not an outage. */
    private function stopChecking(SiteMonitorTarget $target): void
    {
        if (! $target->enabled) {
            return;
        }

        $target->forceFill([
            'enabled' => false,
            'metadata' => [...($target->metadata ?? []), self::NO_LONGER_LISTED => true],
        ])->save();

        $target->openIncident()->first()?->forceFill([
            'status' => SiteMonitorIncidentStatus::Resolved,
            'resolved_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    private function integerConfig(string $key, int $default): int
    {
        return $this->nullableInteger(config($key)) ?? $default;
    }

    private function nullableInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    private function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return '';
    }
}
