<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Actions;

use Capell\SiteMonitor\Data\SiteMonitorCheckResultData;
use Capell\SiteMonitor\Enums\SiteMonitorState;
use Capell\SiteMonitor\Models\SiteMonitorRun;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class RecordSiteMonitorRunAction
{
    use AsFake;
    use AsObject;

    public function handle(SiteMonitorTarget $target, SiteMonitorCheckResultData $result): SiteMonitorRun
    {
        return DB::transaction(function () use ($target, $result): SiteMonitorRun {
            $target = SiteMonitorTarget::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            $checkedAt = CarbonImmutable::now('UTC');

            $run = SiteMonitorRun::query()->create([
                'target_id' => $target->getKey(),
                'state' => $result->state,
                'status_code' => $result->statusCode,
                'response_ms' => $result->responseMs,
                'expires_at' => $result->expiresAt,
                'error_type' => $result->errorType,
                'error_message' => $result->errorMessage,
                'redirect_chain' => $result->redirectChain,
                'metadata' => $result->metadata,
                'checked_at' => $checkedAt,
            ]);

            $target->forceFill([
                'current_state' => $result->state,
                // A maintenance window holds the count at zero so planned downtime never carries into an incident.
                'consecutive_failures' => $result->state === SiteMonitorState::Failing && ! $target->isInMaintenance($checkedAt)
                    ? ((int) $target->consecutive_failures) + 1
                    : 0,
                'last_checked_at' => $checkedAt,
                'next_check_at' => $checkedAt->addMinutes((int) $target->interval_minutes),
            ])->save();

            if (! $target->isInMaintenance($checkedAt)) {
                DetectSiteMonitorFlappingAction::run($target, $run);
            }

            ReconcileSiteMonitorIncidentAction::run($target->refresh(), $run);
            AnnounceSiteMonitorExpiryAction::run($target, $run);

            return $run;
        });
    }
}
