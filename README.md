# Comelo Web

Web application, API and sync server for Comelo, an open source, self-hosted pantry and food
expiry manager.

Built with Laravel 13, Livewire, Filament and Tailwind CSS.

## Requirements

- PHP 8.3+ with the `mbstring`, `intl`, `openssl`, `fileinfo` and PDO
  extensions for your database (`pdo_sqlite`, `pdo_mysql` or `pdo_pgsql`)
- Composer 2
- Node.js 22+ and npm, only for development (to build the front end and copy the API contract)
- A database: SQLite, MySQL 8 or PostgreSQL 16

## Local setup

```bash
composer run setup
composer run dev
```

`composer run setup` installs dependencies, creates `.env`, generates the app key, runs the
migrations (SQLite by default) and builds the frontend. `composer run dev` starts the web
server, queue worker, log viewer and Vite together.

## Tests

```bash
composer run test
```

The tests use an in-memory SQLite database by default. To run them on MySQL or PostgreSQL,
set the `DB_*` variables in the environment; they take precedence over `phpunit.xml`:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=comelo_test \
DB_USERNAME=comelo DB_PASSWORD=secret php artisan test
```

CI runs the suite on SQLite, MySQL and PostgreSQL.

## Self-hosting

### Install

```bash
git clone https://github.com/ElCresh/Comelo-Web.git comelo-web
cd comelo-web
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
php artisan migrate --force
```

The built front end (`public/build/`) and the API contract the server validates requests
against (`resources/contract/`, copied from the pinned `comelo-shared` package) are committed,
so a server needs no Node.js. When you change the front end or move to another `comelo-shared`
commit, run `npm run build` and commit both folders: CI fails if they are out of date.

Point the web server at `public/`. Set `APP_ENV=production`, `APP_DEBUG=false` and `APP_URL`
to the public address of the instance.

### Update

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
```

Filament's assets are published by Composer's `post-autoload-dump` script, so do not pass
`--no-scripts` to `composer install`: the admin panel would be left without them.

### Configuration

Comelo reads these variables besides the usual Laravel ones:

| Variable | Default | Meaning |
| --- | --- | --- |
| `COMELO_REGISTRATION_OPEN` | `true` | When `false`, only people with a valid household invitation can create an account (closed registration). |
| `COMELO_EMAIL_VERIFICATION` | `false` | When `true`, new accounts must verify their email address before using the web app. Requires working mail settings (`MAIL_*`). |
| `COMELO_SOURCE_URL` | `https://github.com/ElCresh/Comelo-Web` | Where the source code of this instance is published. Shown as "Source code" in the web app. |
| `TRUSTED_PROXIES` | empty | Reverse proxies whose `X-Forwarded-*` headers are trusted, so that the server sees the real client IP, scheme and host: a comma-separated list of addresses or CIDR ranges (for example `127.0.0.1` when nginx runs on the same machine), or `*` for any. Leave it empty when the server is exposed directly: otherwise anyone could forge those headers, get around the rate limits and alter the links in emails. |
| `COMELO_OFF_USER_AGENT` | `Comelo/<version> (<APP_URL>)` | User agent sent to Open Food Facts, which asks every client to identify itself. |
| `COMELO_OFF_REQUESTS_PER_MINUTE` | `15` | Product requests the whole instance sends to Open Food Facts per minute at most, the [limit Open Food Facts sets](https://openfoodfacts.github.io/openfoodfacts-server/api/#rate-limits) per IP address. Beyond it, barcode lookups answer 503 (`lookup_unavailable`) and the completion job tries again later. The count is kept in the cache store. |
| `COMELO_OFF_SEARCHES_PER_MINUTE` | `8` | Name searches the whole instance sends to Open Food Facts per minute at most, below the limit of 10 per minute per IP that Open Food Facts sets for its search. Results are cached for 7 days and only uncached searches count. The web app searches Open Food Facts only when someone asks for it (a button or Enter), never while typing; beyond the limit it shows only the household's own products. |
| `COMELO_OFF_DAILY_UPDATES` | `true` | Update the cached Open Food Facts products every day from their delta files (see [Daily Open Food Facts updates](#daily-open-food-facts-updates)). Set to `false` to turn it off. |
| `COMELO_OFF_DELTA_TIMEOUT` | `3600` | Longest time, in seconds, the download of one daily file may take. |

### Administration

The admin panel lives at `/admin` and is open to administrators only; everyone else gets a 404.
Sign in on the site as usual: administrators see an "Administration" entry in the settings menu.
Grant the role to an existing account from the command line:

```bash
php artisan comelo:admin you@example.com
```

Remove it with `--revoke`. The last administrator cannot be revoked, and the account page warns
them before they delete their own account:

```bash
php artisan comelo:admin you@example.com --revoke
```

### Source code of modified instances

Comelo is licensed under the AGPL-3.0. If you run a modified version and let people use it over
a network, section 13 of the license requires you to offer them its source code. Publish your
changes and set `COMELO_SOURCE_URL` to that repository: the "Source code" link on the sign-in
pages and in the app sidebar points there.

### Queue worker

After a sync, the server completes products that have a barcode with data from Open Food
Facts. This runs as a queued job, so run a queue worker with the database queue:

```env
QUEUE_CONNECTION=database
```

```bash
php artisan queue:work
```

Keep the worker running with a process manager (for example systemd or Supervisor) and restart
it after every update (`php artisan queue:restart`).

With `QUEUE_CONNECTION=sync` there is no worker: the completion runs in the PHP process after
the response is sent, with up to 5 seconds per product while Open Food Facts answers, which
keeps that PHP worker busy. Use it only for small, private instances.

At most one completion job per household waits in the queue, which relies on cache locks (a
lock expires after 24 hours at the latest). In production use a cache store that all PHP
processes and workers share, such as `CACHE_STORE=database` (the default in `.env.example`) or
`redis`; not `file` across several servers, and never `array`.

### Scheduler

Run the Laravel scheduler every minute from cron:

```cron
* * * * * cd /path/to/comelo-web && php artisan schedule:run >> /dev/null 2>&1
```

It runs `php artisan comelo:purge-deleted-households` daily, which permanently removes households
deleted more than 30 days ago, with all their data.

### Daily Open Food Facts updates

Open Food Facts publishes a file every day with the products changed in the last day. Between
08:00 and 12:00 UTC the scheduler checks every hour for the files not read yet and updates the
products of the shared cache that changed; the administrator corrections stay. The products of
the households that still hold the values received from Open Food Facts then get the new ones
through the queue, so both the scheduler and a [queue worker](#queue-worker) are needed. The
changes are listed in the admin panel under "Changes from OFF".

The files take about 1.5 GB of download a month, with peaks of about 150 MiB a day. Each file is
saved in `storage/app/off-delta` while it is read and deleted afterwards, so that directory needs
room for one file. Set `COMELO_OFF_DAILY_UPDATES=false` to turn the updates off, and
`COMELO_OFF_DELTA_TIMEOUT` to give a slow connection more time for a download.

After upgrading from a version without the daily updates, run once:

```bash
php artisan comelo:off-remember-values
```

It records which fields of the products completed before still hold the Open Food Facts values,
so that they receive the updates; the fields changed by people are left as they are.

Run it with `--again` after upgrading from a version where it already ran: it works the values
out again with the current rule (a name received in English, or in the main language, because
the language of the household had none counts as that language's name) and brings every
product up to date.

```bash
php artisan comelo:off-remember-values --again
```

### Sending products to Open Food Facts

From the admin panel an administrator can review the products that Open Food Facts does not know
(name, brand, quantity) and send them. Nothing is sent without that review, and only the
reviewed values are sent: no photos, categories, shape, or data about people or households. The
data becomes public under the Open Database License (ODbL).

Sending is off until you set these variables in `.env`:

```dotenv
COMELO_OFF_WRITE_USER=
COMELO_OFF_WRITE_PASSWORD=
COMELO_OFF_WRITE_URL=https://world.openfoodfacts.org
COMELO_OFF_WRITE_BASIC_AUTH=
```

Writes use the Open Food Facts API v3 and need an account created on the server you write to;
the production server and the test server have separate accounts. The send runs as a queued job,
so a [queue worker](#queue-worker) must be running. Automatic retries after a temporary error
need the worker: with `QUEUE_CONNECTION=sync` a temporary error ends the send as failed, and
Retry in the panel starts it again.

To try it first, use the test server, which needs its own account and basic auth:

```dotenv
COMELO_OFF_WRITE_URL=https://world.openfoodfacts.net
COMELO_OFF_WRITE_BASIC_AUTH=off:off
```

### Appearance

The pantry has a day look and an evening look, with darker wood and wall. The choice (Day,
Evening or Automatic) is saved in the account, so it follows the person to every browser and is
the same one the mobile app uses. With Automatic, the pantry follows the device's light or dark
mode. Change it in Settings → Appearance.

During development, `/styleguide` shows every pantry component in both looks. It is available
only when `APP_ENV=local` or `APP_DEBUG=true`.

### Account settings

Everyone's settings live at `/settings`, in five pages: account (name, email, deleting the
account), security (password and two-factor authentication), appearance, preferences (language,
time zone, showcase threshold and notifications) and households (the households of the account
and their members and invitations).

The interface follows the language saved in the account (English or Italian). Before sign-in,
and on the registration page, it follows the browser's language, with English as the fallback.

### Rate limits

The API limits registration and token requests to 10 per minute per IP, invitation preview and
acceptance to 20 per minute per IP, barcode lookups to 30 per minute per person (in the API and
in the web app), and the rest of the API to 120 per minute per person. Behind a reverse proxy, set `TRUSTED_PROXIES` and
have the proxy send `X-Forwarded-For`, otherwise every request seems to come from the proxy and
all clients share the same limits.

## Credits

- Product data from [Open Food Facts](https://world.openfoodfacts.org), available under the
  [Open Database License (ODbL)](https://opendatacommons.org/licenses/odbl/1-0/).
- The pantry fonts (Inter, Lora, Patrick Hand; SIL Open Font License 1.1), textures (CC0) and
  package shapes come from [Comelo-Shared](https://github.com/ElCresh/Comelo-Shared) and are
  bundled into the build; their sources are listed in its `assets/CREDITS.md`.

## License

Copyright the Comelo contributors. Licensed under the [GNU Affero General Public License v3.0 only](LICENSE)
(AGPL-3.0-only). Contributions are accepted under the [Comelo CLA](CLA.md); see
[CONTRIBUTING.md](CONTRIBUTING.md).
