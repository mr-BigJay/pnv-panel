# Reserved renew activation (cron)

## Run

Every minute (adjust path to your install):

```bash
* * * * * php /var/www/pnv-panel/scripts/renew_reserve_cron.php >> /var/log/pnv-renew-reserve.log 2>&1
```

Optional batch size:

```bash
PNV_RENEW_RESERVE_BATCH=20 php scripts/renew_reserve_cron.php
```

## Data

Reservations persist in `db/renew_reservations.json` (override in tests with `PNV_RENEW_RESERVE_PATH`).

## Rollback

1. Remove/disable the cron entry.
2. Existing reservations stay in JSON for manual review; no automatic deletion.
3. Revert application code to previous release if needed.

## Notes

- Worker uses file locks (`db/locks/renew_reserve_*.lock` and `renew_reserve_cron.lock`) to avoid duplicate activation.
- If XUI is unreachable, reservations remain `reserved` and are retried on the next run.
- Read-only check against live 3x-ui: `php scripts/renew_reserve_inspect.php` (optionally `--pending` or `--id=...`).
- Safe end-to-end test on a real panel (test client only, no production deploy): see [RENEW_RESERVE_REAL_SERVER_TEST.md](./RENEW_RESERVE_REAL_SERVER_TEST.md).

## Rollout for the rotating reservation queue and BankRelay Direct 0.9.3

Deploy the root PHP libraries, checkout and subscription views, subscription CSS,
admin/renews.php and both worker scripts together. Keep local configuration,
invoices, locks and the existing reservation JSON. The older selective policy
installer only handles the previous policy change. If the controller has its own
copies of the libraries, compare and update those copies too.

Run both jobs as the PHP service account with the same lock directory and
reservation path. Example for /var/www/html in the service account's crontab
(replace an existing activation line, avoid duplicate workers).

```cron
* * * * * php /var/www/html/scripts/renew_reserve_cron.php
*/5 * * * * php /var/www/html/scripts/renew_health_watch.php
```

The watchdog only prints a report by default. To enable delivery to configured
Bale administrators, set PNV_HEALTH_BALE=1 on the watchdog command. Repeated
alerts are limited to one per issue per chat per hour. This job can report a
stale worker, but cannot detect failure of the cron daemon itself.

The renewal worker returns nonzero on processing errors or manual review.
The dashboard snapshot in the locks directory counts waiting/review items
before the batch. A verified reset plus matching plan metadata can be finalized
after a failed follow-up read. Ambiguous writes without that proof remain on
hold. Inspect them before intervening. Never replay a payment or reset on the
basis of matching expiry and volume alone.

For existing Direct installations deploy deploy/direct-sms-inbox/inbox.php
to /opt/pnv-direct-sms/inbox.php and admin-sms-inbox.php to the installed
admin/sms-inbox.php. Preserve /var/lib/pnv-direct-sms. Health data starts
with the first authenticated heartbeat from the updated app. Build the direct
flavor with the existing signing identity for an in-place update. The CI debug
artifact may have a different signature. Preserve app data and pairing.
Inbox recovery is opt-in and limited to 24 hours since the most recent enable
boundary. A successful scan advances the cursor with a two-minute overlap.
