<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Actions;

use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Enums\SiteMonitorState;
use Capell\SiteMonitor\Events\SiteMonitorIncidentOpened;
use Capell\SiteMonitor\Events\SiteMonitorIncidentResolved;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Models\SiteMonitorRun;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class ReconcileSiteMonitorIncidentAction
{
    use AsFake;
    use AsObject;

    /** @var list<string> */
    private const array RENEWAL_DATE_NOT_KNOWN = ['domain_expiry_tld_unsupported', 'domain_expiry_unavailable'];

    public function handle(SiteMonitorTarget $target, SiteMonitorRun $run): ?SiteMonitorIncident
    {
        if ($run->state === SiteMonitorState::Passing) {
            $this->resolveOpenIncident($target, $run);

            return null;
        }

        if ($run->state === SiteMonitorState::Failing && $target->isInMaintenance()) {
            $incident = $target->openIncident()->first();

            return $incident instanceof SiteMonitorIncident ? $incident : null;
        }

        if ($run->state !== SiteMonitorState::Failing) {
            $incident = $target->openIncident()->first();

            // Earlier versions opened an incident when a renewal date could not be looked up. There was no outage,
            // so it is closed without a recovery alert.
            if ($incident instanceof SiteMonitorIncident
                && $run->state === SiteMonitorState::Unknown
                && in_array($incident->metadata['last_error_type'] ?? null, self::RENEWAL_DATE_NOT_KNOWN, true)) {
                $this->close($incident, $run);

                return null;
            }

            return $incident instanceof SiteMonitorIncident ? $incident : null;
        }

        if ((int) $target->consecutive_failures < (int) $target->failure_threshold) {
            return null;
        }

        $incident = $target->openIncident()->first();

        if ($incident instanceof SiteMonitorIncident) {
            $metadata = [
                ...($incident->metadata ?? []),
                'last_error_type' => $run->error_type,
                'last_status_code' => $run->status_code,
            ];

            // Nobody was told when this outage began, because alerts were snoozed or the target was flapping.
            // It is still going on now that alerts are back, so tell them.
            $announce = (($metadata['alert_snoozed'] ?? false) === true || ($metadata['alert_flapping'] ?? false) === true)
                && ! $target->is_flapping
                && ! $target->alertsAreSnoozed();

            if ($announce) {
                unset($metadata['alert_snoozed'], $metadata['alert_flapping']);
            }

            $incident->forceFill([
                'latest_run_id' => $run->getKey(),
                'failure_count' => max((int) $incident->failure_count + 1, (int) $target->consecutive_failures),
                'last_failure_at' => $run->checked_at,
                'metadata' => $metadata,
            ])->save();

            if ($announce) {
                DB::afterCommit(static fn () => event(new SiteMonitorIncidentOpened($incident, $target, $run)));
            }

            return $incident;
        }

        $incident = SiteMonitorIncident::query()->create([
            'target_id' => $target->getKey(),
            'latest_run_id' => $run->getKey(),
            'status' => SiteMonitorIncidentStatus::Open,
            'severity' => 'critical',
            'summary' => sprintf('%s is failing', Str::limit($target->name, 200)),
            'failure_count' => max(1, (int) $target->consecutive_failures),
            'opened_at' => CarbonImmutable::now('UTC'),
            'last_failure_at' => $run->checked_at,
            'metadata' => [
                'last_error_type' => $run->error_type,
                'last_status_code' => $run->status_code,
                ...($target->is_flapping ? ['alert_flapping' => true] : []),
            ],
        ]);

        // A flapping target alerts once for the flapping itself, not on every flip.
        if (! $target->is_flapping) {
            DB::afterCommit(static fn () => event(new SiteMonitorIncidentOpened($incident, $target, $run)));
        }

        return $incident;
    }

    private function resolveOpenIncident(SiteMonitorTarget $target, SiteMonitorRun $run): void
    {
        $incident = $target->openIncident()->first();

        if (! $incident instanceof SiteMonitorIncident) {
            return;
        }

        $this->close($incident, $run);

        if (! $target->is_flapping) {
            DB::afterCommit(static fn () => event(new SiteMonitorIncidentResolved($incident, $target, $run)));
        }
    }

    private function close(SiteMonitorIncident $incident, SiteMonitorRun $run): void
    {
        $incident->forceFill([
            'latest_run_id' => $run->getKey(),
            'status' => SiteMonitorIncidentStatus::Resolved,
            'resolved_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }
}
