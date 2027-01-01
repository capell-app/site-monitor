<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Actions;

use Capell\SiteMonitor\Enums\SiteMonitorCheckType;
use Capell\SiteMonitor\Events\SiteMonitorTargetExpiresSoon;
use Capell\SiteMonitor\Models\SiteMonitorRun;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Tells people before a certificate or a domain expires, once for each expiry date. Certificates that renew
 * themselves do so inside the warning window, so theirs is announced only when the date is closer than that.
 */
final class AnnounceSiteMonitorExpiryAction
{
    use AsFake;
    use AsObject;

    public const string ANNOUNCED_DATE = 'expiry_announced_for';

    public function handle(SiteMonitorTarget $target, SiteMonitorRun $run): void
    {
        $expiresAt = $run->expires_at;

        if ($run->error_type !== 'expires_soon' || ! $expiresAt instanceof CarbonImmutable || $target->alertsAreSnoozed()) {
            return;
        }

        $certificateAlertDays = config('capell-site-monitor.ssl_expiry_alert_days', 14);

        if ($target->check_type === SiteMonitorCheckType::SslCertificate
            && $expiresAt->greaterThan(CarbonImmutable::now('UTC')->addDays(is_numeric($certificateAlertDays) ? (int) $certificateAlertDays : 14))) {
            return;
        }

        $date = $expiresAt->utc()->toDateString();

        if (($target->metadata[self::ANNOUNCED_DATE] ?? null) === $date) {
            return;
        }

        $target->forceFill(['metadata' => [...($target->metadata ?? []), self::ANNOUNCED_DATE => $date]])->save();

        DB::afterCommit(static fn () => event(new SiteMonitorTargetExpiresSoon($target, $run)));
    }
}
