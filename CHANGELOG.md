# Changelog

## Unreleased

- What you type on the screens for incidents is kept for you until you save. Come back after a closed tab and you are asked whether to continue. Needs Capell Admin 1.0.101.
- You are told before a certificate or a domain expires, once for each expiry date: a domain when it enters the warning window, a certificate 14 days before (`ssl_expiry_alert_days`). A new certificate or domain check is suggested once a day.
- A target added by Site Discovery is switched off when its page is deleted or renamed, and on again when the address returns.
- Checks that waited in the queue while the worker was away are answered by one check.
- The incidents list shows the newest first. The target form refuses intervals and failure counts that cannot be stored.
- A target can be deleted from its page, together with its results and incidents. Targets that Site Discovery adds by itself are switched off instead.
- The minute-by-minute clean-up and the overview read only the results they need, however long monitoring has run.
- A renewal date that cannot be looked up, for example for a `.de` domain or while the registry is silent, is shown as Unknown with the reason. It opens no incident and sends no alert, and incidents opened for it earlier are closed. The overview counts unknown results.
- A domain check on a `www` or other host name finds the renewal date of the domain it belongs to.
- Alerts, the list of targets and the list of incidents say in words why a check failed. The webhook keeps the short code.
- An outage that begins while a target's alerts are snoozed or while it is flapping, and is still going on afterwards, is announced as soon as that ends. Its recovery is announced too.
- A health check looks up only what it was asked about.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- The overview beneath Site Health is now called Monitoring overview, so it no longer shares its name with the group that holds the targets. The boxes of a target say what they do, for example "Wait for an answer (ms)".
- A deleted site is no longer checked, so nobody is told that it is down. Its checks go on when the site is restored.
- A target's language is chosen from a list by name. Before, the form asked for a number, and an unknown one ended in a server error.
- Sorting incidents by a time no longer reads each incident's target from an incomplete record, which stopped the list on sites that report such reads as errors.
- Saving a target keeps metadata recorded while its page was open. A save is refused with a message when someone else changed the same entry.
- A target that has been checked can be saved again on current Filament versions. Its recorded check times are shown read-only and kept.
- Added alert snoozing: set "Snooze alerts until" on a target and incidents are still opened and recorded but no notification is sent until that time. An incident that opens and closes within a snooze sends no alert at all.
- Verified that target timeouts below one second (down to 100ms) reach the HTTP request unrounded, and documented it.
- Added keyword and latency checks to page targets: a page check fails when the optional expected keyword is missing from the response, or when the response is slower than the optional `max_response_ms` limit (slower than `warning_response_ms` still only warns).
- Added maintenance windows per target: failures inside the window are recorded but open no incident and send no alert, and do not count towards the failure threshold.
- Added flap detection: a target whose up/down state changes `flap_change_threshold` times within its last `flap_window_runs` runs is marked flapping and sends one alert; outage and recovery alerts pause until it settles. Set `flap_window_runs` to 0 to switch it off.
- Added `incident_retention_days` (default 365): the scheduled run now deletes resolved incidents older than that, keeping open incidents. Previously only check results were pruned.
- Added configurable Slack and generic HTTPS webhook delivery for incident openings and automatic recoveries, with optional webhook bearer authentication and independent delivery failures.
- Removed credentials, query strings and fragments from target addresses in incident alerts.
- Fixed the SSL certificate check reporting a host-name mismatch as unavailable instead of untrusted on OpenSSL 4, which words the error differently.
- Added a security weakness check with package-owned posture evidence.
