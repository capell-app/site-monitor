<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Support;

use Capell\Core\Support\Http\OutboundHttp;
use Capell\Core\Support\Http\OutboundHttpPolicy;
use Capell\Core\Support\Http\OutboundHttpRetry;
use Capell\SiteMonitor\Actions\GuardSiteMonitorOutboundUrlAction;
use Capell\SiteMonitor\Actions\ResolveRdapEndpointAction;
use Capell\SiteMonitor\Contracts\SiteMonitorDomainExpiryClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Override;
use Throwable;

final class RdapDomainExpiryClient implements SiteMonitorDomainExpiryClient
{
    /** RDAP domain records are small JSON documents. */
    private const int MAX_RESPONSE_BYTES = 1024 * 1024;

    #[Override]
    public function expiresAt(string $domain): ?CarbonImmutable
    {
        $domain = strtolower(trim($domain));
        $response = $domain === '' ? null : $this->lookUp($domain);

        // A registry holds example.com, not www.example.com or shop.example.com. When it does not know the name,
        // ask for the one it belongs to, down to two labels.
        while ($response instanceof Response && $response->notFound() && substr_count($domain, '.') > 1) {
            $domain = substr($domain, (int) strpos($domain, '.') + 1);
            $response = $this->lookUp($domain);
        }

        if (! $response instanceof Response || ! $response->successful()) {
            return null;
        }

        $events = $response->json('events');

        if (! is_array($events)) {
            return null;
        }

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $eventAction = $event['eventAction'] ?? null;
            $eventDate = $event['eventDate'] ?? null;

            if ($eventAction !== 'expiration' || ! is_string($eventDate)) {
                continue;
            }

            return CarbonImmutable::parse($eventDate);
        }

        return null;
    }

    /** Null when no registry is configured for the name, or it could not be reached. */
    private function lookUp(string $domain): ?Response
    {
        $url = ResolveRdapEndpointAction::run($domain);

        if (! is_string($url)) {
            return null;
        }

        try {
            GuardSiteMonitorOutboundUrlAction::run($url);
            $timeoutSeconds = max(1, (int) ceil($this->integerConfig('capell-site-monitor.rdap_timeout_ms', 5000) / 1000));
            $port = parse_url($url, PHP_URL_PORT);

            // An RDAP domain lookup is an idempotent read of registry data, so retrying is safe here.
            return OutboundHttpRetry::fromConfig('capell-site-monitor.rdap')
                ->apply(
                    // Core resolves the registry host, refuses non-public addresses,
                    // pins the connection and follows no redirects.
                    OutboundHttp::guarded(new OutboundHttpPolicy(
                        schemes: ['https', 'http'],
                        ports: [is_int($port) ? $port : (strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'http' ? 80 : 443)],
                        maxBytes: self::MAX_RESPONSE_BYTES,
                        connectTimeoutSeconds: $timeoutSeconds,
                        timeoutSeconds: $timeoutSeconds,
                    ))->acceptJson(),
                )
                ->get($url);
        } catch (Throwable) {
            return null;
        }
    }

    private function integerConfig(string $key, int $default): int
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
