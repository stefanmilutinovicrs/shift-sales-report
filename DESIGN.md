# Design notes

The details behind the README: how the page stays current, what the API costs, how failed syncs recover, and the data behind the rules for reversed sales.

## Keeping the page current

Once a minute, and only while the tab is visible, the page asks `/report/version` for a short fingerprint of the data: a hash of the current shift day, the last change to any model's sync state, the last change to the list of models and the newest sync run. When the fingerprint differs from the one the page has, the page reloads the report through Inertia. When the tab becomes visible again, it checks right away.

The fingerprint changes after every change to a sync state, also when a run found no new sales, so the page reloads one to three times per sync run. Most checks are a small JSON request.

I considered WebSockets and long polling. The data changes only when a sync runs, so a push channel would add a server and another moving part for no visible gain, and a long-polling request keeps a PHP-FPM worker busy for as long as it is open. I also considered a counter that every write increases, and left it out: every place that writes would have to remember it, and it would be lost whenever Redis is flushed. The hash is built from data that is already there.

## API requests

Fans API has no endpoint that returns sales for several models at once, so each model costs one request per run.

| What | How often | Requests |
|---|---|---|
| New sales | every run | one per model |
| Chargebacks | daily | one per model |
| List of models | every 6 hours | one for all models; the credits header reported 0 credits for it |

What keeps it at one request per model:

- After the first sync a job reads only sales since the point it reached last time, minus a 60-minute overlap, so a sale that shows up late is not missed. It also asks the API to start one more day back, in case the API reads `startDate` in a time zone other than UTC; the app sends UTC because the API returns its times in UTC. Each request therefore covers about 25 hours.
- The overlap costs no extra credits, because those hours still fit on one page. A page holds 100 sales, and the busiest model averaged about 34 sales a day and never had more than 77 in such a window.
- The most chargebacks any model had in the report period was 25, so the chargeback check also needs one page.
- A failed run resumes from the last saved page instead of paying for the pages it already saved.
- `FANSAPI_DAILY_REQUEST_LIMIT` puts a hard cap on a day's spend.

Fans API webhooks are free and cover sales events, so the next step to cut cost would be a hybrid: take sales from webhooks as they happen and keep a slower API sync (hourly or daily) to catch missed events and reversals, which the documented webhooks don't cover. I didn't build it here because it needs a public URL and signature checks, and the exact list of sale events isn't documented.

## Reliability

- Timeouts, 5xx, 408, 425 and 429 are temporary. A job retries them after about 30 seconds, 2 minutes and 5 minutes, plus up to 15 seconds of jitter. On a rate limit it waits at least as long as `Retry-After` asks, read as a number of seconds. Other 4xx answers are permanent and are not retried. Waiting for the app's own rate limiter does not count as a failed attempt.
- Nothing is lost. The point a model is synced up to moves only after every page of a run is saved, in the same transaction as the last page. If a run fails, the next one starts from the same point.
- A job reads at most `FANSAPI_MAX_PAGES_PER_RUN` pages, by default 7, and leaves the rest to the next run, which continues from the saved page marker. A request may take up to 30 seconds plus 10 seconds to connect, so a full run takes at most 280 seconds and fits in the job's limit of 300. The busiest model has about 11 pages, so its first sync takes two runs.
- Fans API returns sales newest first, and the chain of page markers is a snapshot from the moment the first page was read. So after an interrupted first sync, the model counts as synced up to the time of that first page, not the time the last page was saved. Sales that arrived in between come with the next run.
- When the API rejects a saved marker with 400, 404, 410 or 422, the marker is dropped, the event is logged and the same run starts again from the last synced point, at most once. Any other error, from authentication to rate limits and server errors, keeps the marker, because the marker is not the problem.
- Sales are upserted by model and Fans API id, so a sale read twice, by the overlap or by a retry, stays one row.
- Only one job syncs a model at a time. Jobs are unique and use `WithoutOverlapping`, so a slow run and the next scheduled one never sync the same model together.
- A job that gives up closes its run as failed and records the error on the model's sync state, for sales and chargebacks separately, and the page counts that model as behind. When the list of models cannot be refreshed, the page says so. An empty list of accounts is logged and ignored, so a glitch on the API side does not disconnect every model.
- Every run is stored in `sync_runs` with its requests, credits and saved records, and a failed run keeps the API's error answer in `error_details`. The page shows the cost of the last run and which models are behind, without the error text.

## Reversed sales: the data behind the rules

132 of the 140 reversed sales in the data have a matching chargeback. The other 8 were all made on 10 November, before the period, and their chargebacks came before the window the app reads, so they never show up in the report.

Both sources are needed. Of the matched ones, 74 were charged back more than 24 hours after the sale, later than a normal run reads back, so the status alone would often miss them. The median time to the chargeback was 31.9 hours and the longest 19.5 days. The chargeback check covers the whole period and catches them.

A chargeback does not carry the sale's id: its own id is always 0 and its payment id is not the transaction id. So a chargeback is matched to its sale by model, time, gross and net amount, and every matched sale above was found that way.

Fans API filters chargebacks by the date of the chargeback, not of the sale, so a chargeback in the period can belong to an older sale. Those are listed on the page but not deducted, because their sale is not in the report.
