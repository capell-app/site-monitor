<?php

declare(strict_types=1);

namespace Capell\SiteMonitor\Actions;

use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** Says in the reader's words why a check did not pass. Stored results and webhooks keep the short code. */
final class DescribeSiteMonitorFailureAction
{
    use AsFake;
    use AsObject;

    public function handle(?string $errorType, ?int $statusCode = null): ?string
    {
        return match ($errorType) {
            null => null,
            'timeout' => (string) __('capell-site-monitor::package.failures.timeout'),
            'connection_error' => (string) __('capell-site-monitor::package.failures.connection_error'),
            'request_error' => (string) __('capell-site-monitor::package.failures.request_error'),
            'unexpected_status_code' => (string) __('capell-site-monitor::package.failures.unexpected_status_code', ['status' => $statusCode ?? '-']),
            'response_too_slow' => (string) __('capell-site-monitor::package.failures.response_too_slow'),
            'slow_response' => (string) __('capell-site-monitor::package.failures.slow_response'),
            'response_too_large' => (string) __('capell-site-monitor::package.failures.response_too_large'),
            'too_many_redirects' => (string) __('capell-site-monitor::package.failures.too_many_redirects'),
            'keyword_missing' => (string) __('capell-site-monitor::package.failures.keyword_missing'),
            'ssl_certificate_unavailable' => (string) __('capell-site-monitor::package.failures.ssl_certificate_unavailable'),
            'ssl_certificate_untrusted' => (string) __('capell-site-monitor::package.failures.ssl_certificate_untrusted'),
            'domain_expiry_tld_unsupported' => (string) __('capell-site-monitor::package.failures.domain_expiry_tld_unsupported'),
            'domain_expiry_unavailable' => (string) __('capell-site-monitor::package.failures.domain_expiry_unavailable'),
            'expired' => (string) __('capell-site-monitor::package.failures.expired'),
            'expires_soon' => (string) __('capell-site-monitor::package.failures.expires_soon'),
            'invalid_status_range' => (string) __('capell-site-monitor::package.failures.invalid_status_range'),
            'target_host_unresolvable' => (string) __('capell-site-monitor::package.failures.target_host_unresolvable'),
            'monitor_job_failed' => (string) __('capell-site-monitor::package.failures.monitor_job_failed'),
            'invalid_target_url',
            'missing_target_host',
            'target_url_credentials',
            'unsafe_target_address',
            'unsafe_target_host',
            'unsupported_target_scheme' => (string) __('capell-site-monitor::package.failures.address_refused'),
            default => (string) __('capell-site-monitor::package.failures.other'),
        };
    }
}
