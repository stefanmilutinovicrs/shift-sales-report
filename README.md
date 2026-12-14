# Shift Sales Report

Pulls every sale of the connected OnlyFans models from [Fans API](https://fansapi.com), splits it into the agency's three shifts and shows sales per model per shift, total sales per shift and the most profitable shift. New sales are pulled every 15 minutes.

| Shift | Hours (New York time) |
|---|---|
| Shift 1 | 5am – 1pm |
| Shift 2 | 1pm – 9pm |
| Shift 3 | 9pm – 5am |

Stack: Laravel 13, PostgreSQL 18, Redis 8 with Horizon, React 19 with Inertia and TypeScript, all in Docker through Laravel Sail.

## Running it

You need Docker and a Fans API key.

```bash
git clone <repository-url> shift-sales-report
cd shift-sales-report
cp .env.example .env
```

Set the key in `.env` and allow the app to call the API:

```dotenv
FANSAPI_KEY=your-key
FANSAPI_ENABLED=true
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

Open <http://localhost:8080>. The scheduler starts the first sync within 15 minutes. To start it right away:

```bash
docker compose exec -u sail laravel.test php artisan sales:sync
```

The first sync reads the last 30 days of every model. Every later sync reads only what is new. Horizon shows the queue at <http://localhost:8080/horizon>.

| Container | Runs |
|---|---|
| `laravel.test` | the web app |
| `horizon` | the queue workers that call the API |
| `scheduler` | `sales:sync` every 15 minutes |
| `pgsql`, `redis` | the database and the queue |

### Settings

| Variable | Default | Meaning |
|---|---|---|
| `FANSAPI_ENABLED` | `false` | Nothing is sent to the paid API until this is `true` |
| `FANSAPI_KEY` | | Fans API key |
| `FANSAPI_DAILY_REQUEST_LIMIT` | no limit | Stops all API calls for the rest of the day (New York time) once reached |
| `FANSAPI_HISTORY_DAYS` | `30` | How far back the report and the first sync go |

### Checks

```bash
docker compose exec -u sail laravel.test composer test      # Pest, against a separate PostgreSQL database
docker compose exec -u sail laravel.test composer lint      # Pint
docker compose exec -u sail laravel.test composer analyse   # Larastan
docker compose exec -u sail laravel.test npm test           # Vitest and Testing Library
docker compose exec -u sail laravel.test npm run types      # TypeScript
```

GitHub Actions runs all of them on every push.

## How it works

```
scheduler ── every 15 min ──> sales:sync ──> one queued job per model ──> Fans API
                                                    │
                                                    ▼
                                      PostgreSQL: sales with their shift
                                                    │
browser <── Inertia, reloads every minute ── report built in SQL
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

## Decisions

**Time zone.** The task says EST. Shifts use `America/New_York`, the agency's local time, which is EST in winter and EDT in summer, so a shift always starts at 5am on the clock. The whole current 30-day window falls in EST, so both readings give the same numbers today. A fixed UTC−5 would be a one-line change in `ShiftResolver`.

**Night shift.** Shift 3 runs from 9pm to 5am and belongs to the day it started. A sale at 2am on 11 December counts for the night shift of 10 December.

**Last 30 days** means the last 30 shift days, today included. While the night shift is still running after midnight, it is still today's shift.

**Gross and net.** A switch on the page shows either. Net, what the model actually earns after the OnlyFans fee, is the default.

**Chargebacks** are taken off the shift that made the sale, not the shift in which the money was taken back. A chargeback and its sale have different ids in Fans API, so they are matched by model, time and amount. When two sales of the same model look exactly alike, the app does not guess and leaves both counted. Every chargeback is listed on the page with whether it was deducted and why not.

**Sales that are still pending** at OnlyFans (`loading`) count as sales, because they are sales. Reversed ones (`undo`) come back through the chargeback check and are deducted there.

**No login screen.** The report is read-only and runs locally. Agreed with the team on 11 December.

### API requests

The task asks for new sales every 15 minutes, and Fans API has no endpoint that returns sales for several models at once. Each model therefore costs one request per run:

| What | How often | Requests per day for 96 models |
|---|---|---|
| New sales | every 15 minutes | 96 × 96 = 9,216 |
| Chargebacks | once a day | 96 |
| List of models | every 6 hours | 4, free |
| **Total** | | **about 9,300** |

What keeps it at one request per model:

- After the first sync it reads only sales since the last one, starting a little earlier so a sale that shows up late is not missed.
- The busiest model makes about 60 sales a day and a page holds 100, so one page is always enough.
- Chargebacks change rarely and are checked once a day.
- A failed run resumes from the last saved page instead of paying for the pages it already saved.
- `FANSAPI_DAILY_REQUEST_LIMIT` puts a hard cap on a day's spend.

Fewer requests are possible with Fans API webhooks: `transactions.new` could tell the app which models sold something, and only those would be read. That would bring it down to roughly 800 requests a day. I left it out because the task asks for an update every 15 minutes and because a webhook needs a public URL, which a local setup does not have.

### Reliability

- **Retries.** Timeouts, 5xx, 408, 425 and 429 are temporary. A job retries them with growing waits of about 30 seconds, 2 minutes and 5 minutes plus jitter, and follows `Retry-After` on a rate limit. Other 4xx answers are permanent and are not retried. Waiting for the app's own rate limiter does not count as a failed attempt.
- **Nothing lost.** The point a model has been synced up to moves only after every page of a run has been saved, in the same transaction as the last page. If a run fails, the next one starts from the same point, so the data catches up by itself.
- **Nothing counted twice.** Sales are upserted by model and Fans API id, so a sale read twice, by overlap or by a retry, stays one row.
- **One job per model at a time.** Jobs are unique and use `WithoutOverlapping`, so a slow run and the next scheduled one never sync the same model together.
- **Diagnosis.** Every run is stored in `sync_runs` with its requests, credits and saved records. A failed run also keeps the API's full answer in `error_details`. The page shows the last sync's request count and which models are behind, without the error text.

## Known limits

- Only 6 subscriptions came back across 96 models, all from one model. Most of these pages may be free, but this has not been checked against OnlyFans itself.
- Sales are stored in USD cents as Fans API returns them. Other currencies are not converted.
- `sales:import` is the one-off command that pulled the first history with a hard request cap. The scheduler does the same job on its own, so it is not needed to run the app.
