# Shift Sales Report

Pulls every sale of the connected OnlyFans models from [Fans API](https://fansapi.com) every 15 minutes, splits it into the agency's three shifts and shows sales per model per shift, total sales per shift and the most profitable shift.

| Shift | Hours (New York time) |
|---|---|
| Shift 1 | 5am to 1pm |
| Shift 2 | 1pm to 9pm |
| Shift 3 | 9pm to 5am |

Stack: Laravel 13, PostgreSQL 18, Redis 8 with Horizon, React 19 with Inertia and TypeScript, all in Docker through Laravel Sail. The reasoning and the numbers behind the choices below are in [DESIGN.md](DESIGN.md).

## Running it

You need Docker. A Fans API key is only needed for real data.

```bash
git clone <repository-url> shift-sales-report
cd shift-sales-report
cp .env.example .env

docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/app" -w /app composer:2 \
    composer install --ignore-platform-reqs --no-scripts

docker compose up -d --build
docker compose exec -u sail laravel.test composer install
docker compose exec -u sail laravel.test php artisan key:generate
docker compose exec -u sail laravel.test php artisan migrate
docker compose exec -u sail laravel.test npm ci
docker compose exec -u sail laravel.test npm run build
```

Run the npm commands inside the container as shown: Vite 8 needs Node 20.19 or newer, and an older Node on the host fails to build.

Open <http://localhost:8080>. Without a key the page says the models are not synced yet. Horizon shows the queue at `/horizon`.

| Container | Runs |
|---|---|
| `laravel.test` | the web app |
| `horizon` | the queue workers that call the API |
| `scheduler` | `sales:sync` on its schedule |
| `pgsql`, `redis` | the database and the queue |

### Connecting a Fans API key

Nothing is sent to the paid API until you allow it. The app reads `.env` again on every request and every scheduled run; only the Horizon workers read it once, when they start, so restart them after a change.

The first sync reads the accounts the key can see and the sales and chargebacks of the whole report period for each. Later runs read only what is new.

- With 96 accounts, the first sync took about 8 minutes of API calls.
- It cost about 342 credits.
- The app syncs every account the key can see. To sync fewer models, limit the key's Account Scope in the Fans API dashboard.

#### Try it with one model first

Stop the scheduler before adding the key, because it syncs every account:

```bash
docker compose stop scheduler
```

```dotenv
FANSAPI_KEY=your-key
FANSAPI_ENABLED=true
```

```bash
docker compose restart horizon
docker compose exec -u sail laravel.test php artisan sales:accounts
docker compose exec -u sail laravel.test php artisan sales:sync --account=<account-id>
```

`sales:accounts` refreshes the list of models with one request and shows each connected account with its id, which looks like `acct_` followed by 32 characters.

To move on to every model, run `docker compose start scheduler`.

#### Sync every model

Add the same two lines to `.env` and run `docker compose restart horizon`. The scheduler picks up the change by itself and starts the first sync on its next run; `php artisan sales:sync` starts it right away.

`sales:import` is the one-off command that pulled the first history with a hard request cap. The scheduler does the same on its own, so it is not needed to run the app.

### Settings

| Variable | Default | Meaning |
|---|---|---|
| `FANSAPI_ENABLED` | `false` | Nothing is sent to the paid API until this is `true` |
| `FANSAPI_KEY` | | Fans API key |
| `FANSAPI_DAILY_REQUEST_LIMIT` | no limit | Stops all API calls for the rest of the day (New York time) once reached |
| `FANSAPI_HISTORY_DAYS` | `30` | How far back the report and the first sync go |
| `FANSAPI_MAX_PAGES_PER_RUN` | `7` | Most pages one job reads; the rest continue in the next run |
| `FANSAPI_RECORD_RESPONSES` | `false` | Saves every API answer to `storage/app/private/fansapi` for debugging. The files contain fan data, so leave it off |

### Checks

```bash
docker compose exec -u sail laravel.test composer test      # Pest, against a separate PostgreSQL database
docker compose exec -u sail laravel.test composer lint      # Pint
docker compose exec -u sail laravel.test composer analyse   # Larastan
docker compose exec -u sail laravel.test npm test           # Vitest and Testing Library
docker compose exec -u sail laravel.test npm run types      # TypeScript
```

The tests never reach the real API: any request a test has not faked fails. GitHub Actions runs all of the checks on every push.

## How it works

```
scheduler ──> sales:sync ──> one queued job per model ──> Fans API
                                       │
                                       ▼
                         PostgreSQL: sales with their shift
                                       │
browser <── reloads when the data changed ── report built in SQL
```

1. `sales:sync` queues one job per connected model. Once a day it also queues a chargeback check per model, and every 6 hours it refreshes the list of models.
2. A job asks `/{account}/transactions` only for sales since its last successful sync, so a normal run costs one request per model.
3. Each sale is saved under its Fans API id together with its shift and shift day, which are worked out once, when it is saved. The report is one grouped SQL query over those columns.

The code is split into `app/Integrations/FansApi` (the HTTP client), `app/Domain` (earnings, sync and reporting) and `resources/js` (the React page).

## Reliability and cost

- Temporary errors (timeouts, 5xx, 429) are retried with backoff; permanent ones are not.
- Sales are written by their Fans API id, so reading one again never makes a duplicate, and the point a model is synced up to moves only after everything is saved, so a failed run loses no sales.
- After the first sync it costs one request per model every 15 minutes, about 97 a day per model.
- `FANSAPI_DAILY_REQUEST_LIMIT` caps the requests of a day.

Details are in [DESIGN.md](DESIGN.md).

## Decisions

- **Time zone.** The task says EST. Shifts use `America/New_York`, so a shift starts at 5am on the agency's clock all year, while a fixed UTC−5 would move every shift an hour in summer. Switching is a one-line change in `ShiftResolver`.
- **Night shift.** Shift 3 belongs to the day it started: a sale at 2am on 3 December counts for the night shift of 2 December. On the nights the clocks change it is 7 or 9 hours long.
- **Report period.** Counted in shift days, today included, starting with the first shift of the first day. A night shift still running after midnight belongs to today. When two shifts have the same total, the earlier shift is the most profitable.
- **Gross and net.** A switch on the page shows either. Net, what the model earns after the OnlyFans fee, is the default.
- **Reversed sales** are deducted exactly once, whether the app learns about them from a chargeback or from the sale's `undo` status, whichever comes first.
- **Chargebacks** are taken off the shift that made the sale. They carry no sale id, so they are matched by model, time and amount; when two sales look exactly alike, the app does not guess and leaves both counted. The page lists each one and says whether it was deducted.
- **What the API does not document.** The documentation does not give the time zone of `startDate` and does not explain the statuses (`done`, `loading`, `undo`) or `refundReason`. The app sends UTC, counts `loading` as a sale whose payout is pending, treats `undo` as reversed and shows the refund reason as it came. These conclusions come from the real data.
- **What is stored.** Only the fields the report needs, not the raw API answer, which holds the fans' names and usernames. Rows saved before the refund reason column was added have no reason.
- **One app, no login.** React runs inside Laravel through Inertia instead of a separate SPA and API: one deploy, typed props from the controller, nothing to authenticate between them. The report is read-only and runs locally, so there is no login screen. Both agreed with the team on 11 December.

## Known limits

- The report adds up USD only. A sale in another currency is saved, logged and counted on the page as left out, but not converted.
- If the API rejects a page marker during a model's first sync, the new pass pays again for the pages it already read. Nothing is saved twice.
- Only 6 subscription payments came back, all for one model. Most of the models probably have free pages, which would explain it, but this was not checked against OnlyFans.
- Webhooks could cut the cost further, but they need a public URL and do not cover reversals, so this version polls.
