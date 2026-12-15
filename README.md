# Pixelforge Studio

A Laravel + Vue + Inertia app where users generate images through the
[Pixelforge API](https://pixelforge.promptedit.dev/docs), see what an image will
cost before submitting it, and pay exactly the Pixelforge cost plus 25%.

- **Generate**: prompt, size, quality and up to 4 reference image URLs. The price
  range updates as you type, and the Generate button is disabled when your
  balance can't cover the worst case.
- **History**: live status (submitting, waiting for a slot, queued, processing,
  succeeded, failed), estimated range against the actual charge, the image (or a
  placeholder once Pixelforge's 24-hour link has expired), and a readable reason
  when something failed.
- **Credits**: a fake "Buy credits" button. The maximum estimate is held while an
  image is generated, then only the real cost is charged. Failed images are free.
- **Cost report** (admins): credits spent, Pixelforge cost and profit per UTC day
  and per user, checked day by day against `GET /v1/usage`.

**Live demo: <https://pixelforge.vittoriobarile.com>.** Register an account, press
"Buy credits" (fake, adds $5) and generate. The admin cost report needs an admin
account; its credentials are in the application form.

Stack: Laravel 13, PHP 8.4+, Inertia 3, Vue 3 + TypeScript (official Vue starter
kit), PHPUnit, Larastan, Pint. Any database Laravel supports; SQLite locally,
PostgreSQL or MySQL in production.

## Running it locally

```bash
composer install
cp .env.example .env           # then fill in PIXELFORGE_API_KEY and the SEED_* passwords
php artisan key:generate
php artisan migrate --seed     # creates admin@example.com (admin) and demo@example.com ($5 credit)
npm install
composer run dev               # web server, queue listener and Vite
php artisan schedule:work      # in a second terminal: runs the polling fallback every minute
```

Open http://localhost:8000 and log in with the seeded accounts.

### Environment variables

| Variable                        | Purpose                                                                                                                                                                                                                                        |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PIXELFORGE_BASE_URL`           | `https://pixelforge.promptedit.dev/v1`                                                                                                                                                                                                         |
| `PIXELFORGE_API_KEY`            | The API key for **this environment**. Use a different key locally and in production: each key has its own webhook URL, signing secret and usage report.                                                                                        |
| `PIXELFORGE_WEBHOOK_SECRET`     | The key's signing secret (`whsec_...`), from the Pixelforge Webhooks page. While it is empty the webhook endpoint refuses every request (an HMAC keyed with an empty secret can be forged by anyone); polling still finishes every generation. |
| `PIXELFORGE_POLL_AFTER_SECONDS` | How long an in-flight generation can go without news before the scheduler polls it (default 120). Set it to a few seconds locally if you have no tunnel.                                                                                       |
| `SEED_ADMIN_*`, `SEED_DEMO_*`   | Emails and passwords for `php artisan db:seed`. Seeding refuses to run without passwords.                                                                                                                                                      |

Markup, retry limits, cache times and the top-up amount live in `config/pixelforge.php`.

### Background processes

Two things must run next to the web server, in development and in production:

- a **queue worker** (`php artisan queue:work`, or `queue:listen` via `composer run dev`):
  submissions to Pixelforge and webhook processing happen in jobs;
- the **scheduler** (`php artisan schedule:work` locally, a cron entry in production):
  it runs `pixelforge:poll` every minute.

### Webhooks in local development

Pixelforge only delivers webhooks to public URLs, not to `localhost`. To receive
them locally, expose the app with a tunnel (Expose, ngrok or Cloudflare Tunnel),
set `https://<tunnel-host>/webhooks/pixelforge` as the webhook URL of your
**local** API key in the Pixelforge dashboard, and copy that key's signing secret
into `PIXELFORGE_WEBHOOK_SECRET`.

Without a tunnel everything still works: the poller picks up every result. Lower
`PIXELFORGE_POLL_AFTER_SECONDS` so you don't wait two minutes.

## Testing

```bash
composer test     # Pint (check), Larastan level 7, PHPUnit
npm run check     # formatting + lint
npm run types:check
npm test          # Vitest: the browser estimate matches the server's
```

Tests never reach the real API: `phpunit.xml` points Pixelforge at a fake host
with a dummy key, and `Http::preventStrayRequests()` fails any request that isn't faked.

They cover the docs' worked example (0.373875000 USD), the exact 25% markup,
failed = free, signatures (valid, tampered, wrong secret, stale, missing secret),
duplicate and out-of-order events, a webhook that arrives before the POST
response, retries with the same Idempotency-Key until `submit_failed`, waiting
for a concurrency slot, polling, balances (hold, settle, release, insufficient
funds) and the admin report against a faked `/v1/usage`.

### Trying failure modes by hand

Put a keyword anywhere in the prompt (from the Pixelforge docs):

| Keyword        | What you should see                                                            |
| -------------- | ------------------------------------------------------------------------------ |
| `[succeed]`    | Succeeds; never fails at random.                                               |
| `[fail]`       | Accepted, then **Failed**, charged nothing, hold released.                     |
| `[blocked]`    | **Not submitted** right away with the content-policy message; charged nothing. |
| `[overloaded]` | Retried 5 times with growing delays, then **Not submitted**; charged nothing.  |
| `[slow]`       | Takes 60 to 90 seconds; the history page keeps refreshing until it's done.     |
| `[duplicate]`  | Every webhook is delivered twice; the charge appears once.                     |

Submit four or more at once to see **Waiting for a slot**: Pixelforge runs at most
3 generations per account.

## Decisions

**Money is integer picodollars.** Pixelforge rates are USD per 1M tokens with two
decimals, so one token costs `rate × 10^6` picodollars (10^-12 USD), always a whole
number. Costs are sums of integers, comparable to the nanodollar with the 9-decimal
strings from `/v1/usage`, and the 25% markup (`cost × 125 / 100`) is always exact
because every cost is a multiple of 10^4 pico. `CostCalculator::charge()` throws
rather than round if that ever stops being true. Columns are `BIGINT`, which holds
up to about 9.2 million USD per value. Amounts reach the browser as strings and are
formatted with `BigInt`; they are only rounded for display (6 decimals, the exact
value in a tooltip). Floats never touch money.

**Rates are never hardcoded.** The estimate uses `GET /v1/pricing` (cached for 5
minutes). The actual charge uses the `rates` Pixelforge returns on the generation,
stored on our row, so a price change between estimate and completion can't skew it.

**The estimate is a range.** Text tokens are only known within ±15% and reasoning
tokens within a range per quality, so the form shows "from X to Y", markup
included. The same formula runs in PHP (`CostCalculator::estimate`, the source of
truth, stored on the generation) and in TypeScript (`resources/js/lib/estimate.ts`,
for instant feedback); a PHPUnit and a Vitest test pin both to the docs' example.

**Balances hold the maximum.** Submitting holds the top of the range in a ledger
row (`hold`). When the generation ends the hold is released (`release`) and, only
if it succeeded, the actual charge is booked (`settle`). The balance is the sum of
the ledger. The user row is locked during the check, so two simultaneous submits
can't both spend the same credit. The charge is never capped at the hold: if
Pixelforge ever bills more than the estimate's maximum, the user pays what it cost.

**One state machine, ranked statuses.** Webhooks, the submit job and the poller all
call `GenerationStateMachine::apply()`, which locks the generation row and only
moves to a higher rank (`queued` < `processing` < `succeeded`/`failed`). A late
`processing` after `succeeded` is a no-op, and a generation enters `succeeded`
(and is charged) at most once. Our own `submit_failed` shares rank 0 with
`pending_submit` on purpose: if we gave up after a timeout but Pixelforge did accept
the request, whatever Pixelforge reports later wins, so its cost isn't lost.

**Charged exactly once, twice over.** Besides the rank check, ledger rows are unique
per `(generation_id, type)` in the database and written with `createOrFirst`, so a
repeated settle is a no-op.

**Webhooks: verify, deduplicate, queue.** The endpoint lives outside the `web`
middleware group (no session or CSRF). It checks the HMAC-SHA256 of
`<timestamp>.<raw body>` with `hash_equals` and a 300-second tolerance, stores the
event under a unique `event_id` (so a redelivery hits the existing row), answers
204 immediately and processes the event in a job that skips already-processed
events. The job finds the generation by Pixelforge id or by `metadata.local_id`,
which handles a webhook arriving before our POST has returned.

**Submitting is idempotent.** Our generation's UUID is the `Idempotency-Key` and
`metadata.local_id`, and the request body is rebuilt from stored columns, so every
retry is identical. 503, rate limits, 5xx and network errors are retried honouring
`Retry-After` with growing back-off (`max(Retry-After, 2^attempt)`), 5 attempts at
most, then the generation is `submit_failed` and the hold is released.
`concurrency_limit_exceeded` is normal back-pressure: it waits for a free slot
without using up attempts, for up to 30 minutes. Content-policy rejections,
validation errors and the daily quota fail immediately with Pixelforge's message.

**Polling as a safety net.** Delivery isn't guaranteed, so every minute
`pixelforge:poll` re-reads generations that are still queued or processing and
haven't changed for two minutes, through the same state machine.

**Billing day = `completed_at` in UTC.** The admin report groups generations by the
UTC day they completed, as `/v1/usage` does, and compares each day's cost with
Pixelforge's to the nanodollar. A generation created at 23:59 and finished at 00:01
counts on the next day. Failed generations aren't counted (Pixelforge doesn't count
them either).

**Expired images.** Pixelforge's image links stop working 24 hours after
completion; after that the history shows a placeholder instead of a broken image.

**Email verification is offered, not required**, because the demo deployment sends
no mail.

## Verified against the real API

With a development key, eight generations were submitted through the app's own
action, queue worker and poller (one per keyword above, plus a ninth from the
browser). `GET /v1/usage` for that day and the app's records matched exactly:
6 billed generations, 84 text, 2,295 image, 10,180 output and 3,952 reasoning
tokens, **0.479970000 USD** on both sides, charged to the user as 0.599962500 USD.
`[blocked]` and `[overloaded]` cost nothing, `[fail]` cost nothing and isn't counted
by Pixelforge.

## With more time

- Copy finished images to S3 (or similar) before Pixelforge's 24-hour links expire.
- Push status changes with Laravel Reverb instead of polling the history page.
- A cap on how many generations one user can have in flight (today submits are only
  throttled to 10 a minute and top-ups to 5 an hour per user).
- Recover generations stuck in `pending_submit` if a queue worker dies mid-job.
- A ledger page for users, and real payments behind "Buy credits".
- Alerting when the report finds a day that doesn't match Pixelforge.

## Deployment

See [docs/deploy-vps.md](docs/deploy-vps.md) for an Ubuntu VPS with Nginx, PHP-FPM,
PostgreSQL or MySQL, Supervisor and cron.

The live demo runs on such a VPS (PostgreSQL, a systemd queue worker, cron for the
scheduler) and is released with [`scripts/deploy-vps.sh`](scripts/deploy-vps.sh):
it refuses commits whose CI isn't green, builds locally, backs up the database,
uploads a new release directory, migrates, switches the `current` symlink
atomically and checks `/up`. `--rollback` switches back to the previous release.
Its production key has its own webhook URL and signing secret, and both the test
ping and real `generation.*` webhooks are answered with 204.
