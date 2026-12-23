# Schedulely for Teme

Spreads queued drafts across future publishing windows. Items in the chosen status (draft or in review) are given publish times inside a daily window, up to a daily quota, with a minimum gap, on chosen weekdays, in Random, Sequential or Hybrid mode, optionally ordered so a series is spaced apart (in PHP, or by an AI service with PHP as the fallback). A Teme port of the WordPress plugin of the same name; `FEATURES.md` says what is the same, different, or not yet possible.

## Teme contributions (`teme-plugin.json`)

- Capabilities: `content.read`, `content.write`, `jobs`, `notices.send`, `ai` (the `order-queue` task runs only for manual AI ordering).
- Jobs: `run` is queued by the Run now button and by the native schedule, which is off by default. `preview` proposes times without writing.
- Tables (`owns`): `schedulely_runs`, from `database/migrations`.
- Admin: the Schedulely area is under Tools and uses the `manage` plugin permission. Teme appends a Settings tab with the `plugin.schedulely` group.
- Runs act for the person Teme provides. Automatic runs use the administrator who enabled Schedulely; the site time zone comes from `SiteInfo`.

## Layout

- `src/Time`, `src/Engine`, and `src/Ordering`: windows, capacity, the planner and ordering rules, including the Site AI adapter.
- `src/Storage` owns run history. `src/Run` reads the live queue and runs the scheduler. `src/Admin` serves the Tools area; `src/Status` supplies configuration warnings and `src/Settings` reads and validates options.
- `src/SchedulelyPlugin.php` is the only class Teme builds.

Rules for this package: `declare(strict_types=1)`; a file header (description, `@package`, `@since`, `@license`) on every PHP file and `@since` on public additions; every runtime sentence a person reads goes through `Support\Words::say()`; no class from Teme's `App` namespace, ever.

## Enable

Needs plugin kit 1.25 (Teme 2.1.0 or later). `requires.teme` may name either Teme's own version or the kit's; this package names the kit's.

From the Teme site, name the administrator automatic runs will act for:

```sh
php artisan teme:plugins:enable krafty-sprouts/schedulely --agree --as=admin@example.com
```

## Run the tests

Never run the tests in a real site such as balafama. Point `SCHEDULELY_TEME_DEV` at a separate Teme checkout, 2.1.0 or later, with its Composer dependencies installed. Start its PostgreSQL test service with `docker compose up -d postgres_test` from that checkout. From this plugin folder:

```powershell
$env:SCHEDULELY_TEME_DEV = (Resolve-Path ..\teme-dev).Path # set the path to your Teme checkout
$env:TEME_VERSION = '2.2.0'
php "$env:SCHEDULELY_TEME_DEV/vendor/bin/pest" --configuration="$env:SCHEDULELY_TEME_DEV/phpunit.xml" --bootstrap=tests/bootstrap.php tests
php "$env:SCHEDULELY_TEME_DEV/vendor/bin/pint" --config=pint.json --test src tests database
php "$env:SCHEDULELY_TEME_DEV/vendor/bin/phpstan" analyse -c phpstan.neon --no-progress
```

Without Docker, copy the checkout's `phpunit.xml`, change `DB_PORT` and `DB_DATABASE` to a database of your own whose name ends in `_test`, and give that file to `--configuration`. Pest refuses a path with a folder named only in digits.

The kit only refreshes a test database. `bin/smoke.ps1 -Site <Teme path> -AdminEmail admin@example.com` enables the plugin on a development site.

## Handbook

[Your first plugin](../teme-dev/docs/guides/developers/start/first-plugin.md), [Hooks](../teme-dev/docs/guides/developers/concepts/hooks.md), and [Rules for plugins and themes](../teme-dev/docs/guides/developers/rules/plugins-and-themes.md). Where the handbook was silent or wrong, `FINDINGS.md` says so.
