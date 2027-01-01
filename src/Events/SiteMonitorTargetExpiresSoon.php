<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Events;

use Capell\SiteMonitor\Models\SiteMonitorRun;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Illuminate\Foundation\Events\Dispatchable;

/** Sent once for each expiry date of a certificate or a domain. The run carries the date. */
final class SiteMonitorTargetExpiresSoon
{
    use Dispatchable;

    public function __construct(
        public readonly SiteMonitorTarget $target,
        public readonly SiteMonitorRun $run,
    ) {}
}
