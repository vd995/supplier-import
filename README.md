# Supplier Import

A small Symfony API that takes supplier product feeds as CSV files, sends every row through
a four-stage pipeline (validate, normalize, map the category, apply the drop rules) and
stores the result in MySQL. The work happens in the background: the API puts a message on
a Redis queue, and a worker picks it up.

## Start

You need Docker with Compose.

```bash
docker compose up -d
```

The first start downloads the images and builds the app's own, which takes a few minutes.
After that a start takes about a minute: the database, the migrations, the app, the
worker, Redis and phpMyAdmin.

| What | Where |
|---|---|
| API | http://localhost:8080 |
| Dashboard | http://localhost:8080/dashboard |
| phpMyAdmin | http://localhost:8081 |

Every call to the API needs the header `X-API-KEY`. For local use the key is
`local-only-api-key` (`API_KEY` in `.env`). `/health` needs no key.

## Start an import

Through the API:

```bash
curl -H "X-API-KEY: local-only-api-key" -F "file=@data/sample_feed.csv" http://localhost:8080/api/imports
```

Or from the console:

```bash
docker compose exec app php bin/console app:import data/sample_feed.csv
```

Both answer at once with the ID of the import. The worker does the rest. In Windows
PowerShell, write `curl.exe` in place of `curl`.

## See the results

Open the dashboard and click an import, or ask the API with the import's ID:

```bash
curl -H "X-API-KEY: local-only-api-key" http://localhost:8080/api/imports/<id>
curl -H "X-API-KEY: local-only-api-key" "http://localhost:8080/api/imports/<id>/products?page=1&limit=20"
curl -H "X-API-KEY: local-only-api-key" http://localhost:8080/api/imports/<id>/dropped
```

The sample feed gives 4 imported products and 2 dropped rows: SKU002 has no name, and
SKU005 is an out-of-stock ACME product with a price of 0.

The worker writes what it does to its log: `docker compose logs worker`.

## Run the tests

```bash
docker compose exec app php bin/phpunit
```

GitHub runs the same tests at every push, and then sends the sample feed through the real
queue and worker: see `.github/workflows/ci.yml`.

## Stop

```bash
docker compose down
```

Add `-v` to delete the data as well.

## Design decisions

- **The rules are plain classes.** The four pipeline stages are plain PHP classes without
  framework or database code, so every rule is tested on its own, without a database.
  Controllers, the console command and the message handler only connect things.
- **Prices in cents, rounded.** `19.99 * 100` is `1998.9999999999998` in PHP, so a price is
  rounded before it becomes a whole number.
- **All or nothing.** A feed is read as a stream and saved in batches of 500 rows inside
  one transaction. Memory stays flat (about 21 MB for 100,000 rows), and an import that
  fails leaves no rows behind.
- **Failures.** A message that arrives twice is ignored. A try that fails is repeated,
  four tries in all, and then the import is marked `failed`. The tries are counted on the
  import itself, because the queue does not count a worker that dies in the middle.
- **Start-up order.** The migrations run in a container of their own. The app and the
  worker start only if it succeeded.

## Trade-offs

- **One worker.** Imports are handled one after another. More workers would each need a
  name of their own in the queue settings.
- **Placeholder secrets.** The key and the passwords in this repository are throwaway
  values, so that the project starts with one command. On a real server they come from
  the environment and are never committed.
- **Open pages.** The dashboard and phpMyAdmin ask for no login and are meant for local
  use. phpMyAdmin can only be opened from the machine it runs on.
