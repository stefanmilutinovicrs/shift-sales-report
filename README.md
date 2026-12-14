# Shift Sales Report

Pulls every sale of the connected OnlyFans models from [Fans API](https://fansapi.com), splits it into the agency's three shifts and shows sales per model per shift, total sales per shift and the most profitable shift. New sales are pulled every 15 minutes.

| Shift | Hours (New York time) |
|---|---|
| Shift 1 | 5am to 1pm |
| Shift 2 | 1pm to 9pm |
| Shift 3 | 9pm to 5am |

Stack: Laravel 13, PostgreSQL 18, Redis 8 with Horizon, React 19 with Inertia and TypeScript, all in Docker through Laravel Sail.

## Running it

You need Docker. A Fans API key is only needed for real data, see [Connecting a Fans API key](#connecting-a-fans-api-key).

```bash
git clone <repository-url> shift-sales-report
cd shift-sales-report
cp .env.example .env
```

Install the PHP packages once, which the Docker setup is built from, then start everything:

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 \
    composer install --ignore-platform-reqs --no-scripts

docker compose up -d --build
docker compose exec -u sail laravel.test composer install
docker compose exec -u sail laravel.test php artisan key:generate
docker compose exec -u sail laravel.test php artisan migrate
docker compose exec -u sail laravel.test npm ci
docker compose exec -u sail laravel.test npm run build
```

Run the npm commands inside the container as shown. It has Node 24, and Vite 8 needs Node 20.19 or newer, so an older Node on the host fails to build.

Open <http://localhost:8080>. Without a key the page is empty and says the models are not synced yet. Horizon shows the queue at <http://localhost:8080/horizon>.

| Container | Runs |
|---|---|
| `laravel.test` | the web app |
| `horizon` | the queue workers that call the API |
| `scheduler` | `sales:sync` every 15 minutes |
| `pgsql`, `redis` | the database and the queue |

### Connecting a Fans API key

Nothing is sent to the paid API until you allow it. Put the key in `.env` and turn the API on:

```dotenv
FANSAPI_KEY=your-key
FANSAPI_ENABLED=true
```

The queue workers and the scheduler read `.env` only when they start, so restart them:

```bash
docker compose restart horizon scheduler
```

The scheduler starts the first sync within 15 minutes. To start it right away:

```bash
docker compose exec -u sail laravel.test php artisan sales:sync
```

**What the first sync does.** It reads the list of accounts the key can see and saves each one as a model. For every model it then reads the sales of the last 30 days, page by page, and the chargebacks of the same 30 days. Every later sync reads only what is new.

**How long it takes.** With 96 models the API calls of the first sync took about 8 minutes in total. A job reads at most 7 pages per run, so the busiest model, with about 11 pages, needs two runs and finishes in the next 15-minute run. Until every model is synced the page says how many are done and that the totals are incomplete.

**What it costs.** The first sync for 96 models cost about 342 credits. After that, each model costs one request every 15 minutes plus one chargeback check a day, about 97 requests per model per day. The numbers are in [API requests](#api-requests).

**Which models are synced.** The app syncs every account the key can see; for this key that is 96. There is no model limit in the code. To sync fewer models, limit the key's Account Scope in the Fans API dashboard to the accounts you want. The list of models is refreshed every 6 hours. A model taken out of the scope is no longer synced after the next refresh; the sales already saved for it stay in the report, marked as disconnected.

### Settings

| Variable | Default | Meaning |
|---|---|---|
| `FANSAPI_ENABLED` | `false` | Nothing is sent to the paid API until this is `true` |
| `FANSAPI_KEY` | | Fans API key |
| `FANSAPI_DAILY_REQUEST_LIMIT` | no limit | Stops all API calls for the rest of the day (New York time) once reached |
| `FANSAPI_HISTORY_DAYS` | `30` | How far back the report and the first sync go |
| `FANSAPI_MAX_PAGES_PER_RUN` | `7` | Pages one job reads before it leaves the rest to the next run |
| `FANSAPI_RECORD_RESPONSES` | `false` | Saves every API answer under `storage/app/private/fansapi` for debugging. These files contain fan data, so leave it off |

### Checks

```bash
docker compose exec -u sail laravel.test composer test      # Pest, against a separate PostgreSQL database
docker compose exec -u sail laravel.test composer lint      # Pint
docker compose exec -u sail laravel.test composer analyse   # Larastan
docker compose exec -u sail laravel.test npm test           # Vitest and Testing Library
docker compose exec -u sail laravel.test npm run types      # TypeScript
```

The tests never call the real API: every outgoing request that a test has not faked fails. GitHub Actions runs all of the checks on every push.

## How it works

```
scheduler ── every 15 min ──> sales:sync ──> one queued job per model ──> Fans API
                                                    │
                                                    ▼
                                      PostgreSQL: sales with their shift
                                                    │
browser <── Inertia, reloads when the data changed ── report built in SQL
```

1. `sales:sync` queues one job per connected model. Once a day it also queues a chargeback check per model, and every 6 hours it refreshes the list of models.
2. A job asks `/{account}/transactions` only for sales since its last successful sync, so a normal run costs one request per model.
3. Each sale is saved under its Fans API id, together with its shift and shift day, which are worked out once when it is saved.
4. The report is a single grouped SQL query over those columns.

```
app/Integrations/FansApi   HTTP client, response mapping, retries, request limit
app/Domain/Earnings        sales, chargebacks, shifts
app/Domain/Sync            sync actions, queued jobs, run tracking
app/Domain/Reporting       report queries and the data sent to the page
resources/js               React dashboard
```

### Keeping the page current

Once a minute, and only while the tab is visible, the page asks `/report/version` for a short fingerprint of the data. The fingerprint is a hash of the current shift day, the last change to any model's sync state, the last change to the list of models and the newest sync run. When it differs from the one the page has, the page reloads the report through Inertia. When the tab becomes visible again, it checks right away.

The fingerprint changes after every change to a sync state, also when a sync found no new sales, so in practice the page reloads one to three times per 15 minutes. That is a small JSON request most of the time and a full report only when something was written.

I considered WebSockets and long polling. The data changes at most every 15 minutes, so a push channel would add a server and a moving part for no visible gain, and a long-polling request holds a PHP-FPM worker for as long as it is open. I also considered a counter that every write increases, and left it out: every place that writes would have to remember to increase it, and it would be lost whenever Redis is flushed. The hash is built from data that is already there.

## Decisions

**Time zone.** The task says EST. Shifts use `America/New_York`, the agency's local time, which is EST in winter and EDT in summer, so a shift always starts at 5am on the clock. With a fixed UTC−5, every shift would start at 6am on the agency's clock for the eight months of daylight saving time. The whole current 30-day window falls in EST, so both readings give the same numbers today. A fixed UTC−5 would be a one-line change in `ShiftResolver`.

**Night shift.** Shift 3 runs from 9pm to 5am and belongs to the day it started. A sale at 2am on 11 December counts for the night shift of 10 December. On the two nights a year when the clocks change, the night shift is 7 or 9 hours long.

**Last 30 days** means the last 30 shift days, today included. The period starts at 5am New York time on the first day, the start of its first shift. While the night shift is still running after midnight, it is still today's shift.

**Gross and net.** A switch on the page shows either. Net, what the model actually earns after the OnlyFans fee, is the default.

**Currency.** All amounts came back in USD. The report adds up only USD sales, because adding amounts in different currencies would give a wrong number. A sale in another currency is still saved, logged, and the page shows how many were left out. Converting them would need exchange rates, which the task does not ask for.

**Sale statuses.** Fans API returns three statuses, which its documentation does not describe. From the data:

- `done`: a completed sale.
- `loading`: a sale whose payout OnlyFans has not released yet. It is a real sale and counts.
- `undo`: a reversed sale. Fans API also returns the reason in `refundReason`.

Sales with a negative amount are skipped and logged, because a sale cannot be negative.

**Reversed sales** are known from two sources: a chargeback from the chargeback check, or the `undo` status on the sale itself. A reversed sale is deducted exactly once, whichever source arrives first. Both are needed. Of the 132 reversed sales in the data, 74 got their status more than 24 hours after the sale, while a normal sync only reads back about 25 hours, so it would often miss the status change. The median time to reversal was 31.9 hours and the longest 19.5 days. The daily chargeback check covers the whole 30 days and catches them.

**Matching a chargeback to its sale.** A chargeback does not carry the sale's id: its own id is always 0 and its payment id is not the transaction id. So a chargeback is matched by model, time, gross and net amount. All 132 reversed sales matched their chargeback this way. When two sales of the same model look exactly alike, the app does not guess and leaves both counted.

**Which shift a chargeback hits.** A chargeback is taken off the shift that made the sale, not the shift in which the money was taken back. Fans API filters chargebacks by the date of the chargeback, not of the sale, so a chargeback in the last 30 days can belong to an older sale. Those are listed but not deducted, because their sale is not in the report.

**The chargeback list** on the page shows every reversal in the period, its source (a chargeback, or the `undo` status while the chargeback has not arrived yet), the refund reason when there is one, and whether it was deducted and why not. A line at the top sums up how many were deducted and how much. `refund_reason` is filled from the moment the column was added; sales saved earlier keep it empty, and the page then shows no reason.

**What is stored.** Only the fields the report needs are saved. The raw API answer is not kept in the database on purpose, because it contains the fans' names and usernames.

**No login screen.** The report is read-only and runs locally. Agreed with the team on 11 December.

### API requests

The task asks for new sales every 15 minutes, and Fans API has no endpoint that returns sales for several models at once. Each model therefore costs one request per run:

| What | How often | Requests per day for 96 models |
|---|---|---|
| New sales | every 15 minutes | 96 × 96 = 9,216 |
| Chargebacks | once a day | 96 |
| List of models | every 6 hours | 4, the credits header reported 0 credits for them |
| **Total** | | **about 9,316**, about 97 per model |

The first sync of 96 models cost about 342 credits: one or more pages of sales per model and one page of chargebacks per model.

What keeps it at one request per model:

- After the first sync it reads only sales since the last one, with an overlap so that a sale that shows up late is not missed. The sync starts 60 minutes before the point it reached last time, and asks the API for sales one more day back, in case the API reads `startDate` in a time zone other than UTC. The documentation does not say; the app sends UTC because the API returns its times in UTC. That is about 25 hours per request.
- The overlap costs no extra credits, because the 25 hours still fit on one page. A page holds 100 sales, and the busiest model made about 34 sales a day, at most 77 in any 25 hours.
- Chargebacks are checked once a day. The most any model had in 30 days was 25, so one page of 100 covers them.
- A failed run resumes from the last saved page instead of paying for the pages it already saved.
- `FANSAPI_DAILY_REQUEST_LIMIT` puts a hard cap on a day's spend.

Fewer requests are possible with Fans API webhooks: `transactions.new` could tell the app which models sold something, and only those would be read. That would bring it down to roughly 800 requests a day. I left it out because the task asks for an update every 15 minutes and because a webhook needs a public URL, which a local setup does not have.

### Reliability

- **Retries.** Timeouts, 5xx, 408, 425 and 429 are temporary. A job retries them after about 30 seconds, 2 minutes and 5 minutes plus up to 15 seconds of jitter. On a rate limit it waits at least as long as `Retry-After` asks, which is read as a number of seconds. Other 4xx answers are permanent and are not retried. Waiting for the app's own rate limiter does not count as a failed attempt.
- **Nothing lost.** The point a model has been synced up to moves only after every page of a run has been saved, in the same transaction as the last page. If a run fails, the next one starts from the same point, so the data catches up by itself.
- **Long first syncs.** A job reads at most 7 pages and leaves the rest to the next run, which continues from the saved page marker. Each request may take up to 30 seconds plus 10 seconds to connect, so 7 pages take at most 280 seconds and always fit in the job's 300-second limit.
- **A first sync that is interrupted.** Fans API returns sales newest first, and the chain of page markers is a snapshot from the moment the first page was read. So after an interrupted first sync, the point the model is synced up to becomes the time of that first page, not the time the last page was saved. Sales that arrived while the pages were read come with the next run.
- **A rejected page marker.** When the API rejects a saved page marker with 400, 404, 410 or 422, the marker is dropped, the event is logged, and the same run starts again from the last synced point with the overlap. It starts over at most once per run. Other errors, like 401, 402, 403, 429 or 5xx, keep the marker, because the marker is not the problem.
- **Nothing counted twice.** Sales are upserted by model and Fans API id, so a sale read twice, by overlap or by a retry, stays one row.
- **One job per model at a time.** Jobs are unique and use `WithoutOverlapping`, so a slow run and the next scheduled one never sync the same model together.
- **Failures are visible.** A job that gives up closes its run as failed and records the error on the model's sync state, for sales and chargebacks separately. The page then counts that model as behind. When the list of models cannot be refreshed, the page says so. An empty list of accounts from the API is logged and ignored, so a glitch on their side does not disconnect every model.
- **Diagnosis.** Every run is stored in `sync_runs` with its requests, credits and saved records. A failed run also keeps the API's error answer in `error_details`. The page shows when the last sync finished and which models are behind, without the error text.

## Known limits

- If the API rejects a page marker during a model's first sync, the new pass starts from the beginning of the 30 days and pays again for the pages it already read. Nothing is saved twice, but those credits are spent twice.
- Only 6 subscriptions came back across 96 models, all from one model. Most of these pages may be free, but this has not been checked against OnlyFans itself.
- Amounts in other currencies than USD are not converted and stay out of the totals.
- `sales:import` is the one-off command that pulled the first history with a hard request cap. The scheduler does the same job on its own, so it is not needed to run the app.
