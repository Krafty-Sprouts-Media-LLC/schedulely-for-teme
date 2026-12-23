# Schedulely for Teme

Schedulely assigns publish times to drafts or items in review using your daily quota, publishing window, and active weekdays. It supports Random, Sequential, and Hybrid placement, with optional ordering to space related items apart.

## Install

Schedulely needs plugin kit 1.25, which comes with Teme **2.1.0** and later. It was tested on Teme 2.2.0. Once Teme has discovered the package, enable it from your Teme checkout:

```sh
php artisan teme:plugins:enable krafty-sprouts/schedulely --agree --as=admin@example.com
```

Replace the example address with the administrator who should own scheduled runs. For a development checkout, add the plugin folder to `TEME_PLUGIN_PATHS` to make Teme discover it.

This rebuild has one fresh migration. If you enabled the unreleased prototype on a development site, disable it and remove its plugin data before enabling this version. Removing plugin data also removes its saved settings.

## Use Schedulely

Open **Tools → Schedulely** for the overview, waiting and scheduled previews, the completed-run log, and Settings. An editor can run or preview scheduling from Overview. **Preview publish times** proposes up to five times in queue order and reports them under **Tools → Jobs**, without reserving slots or using AI.

Automatic scheduling starts off. Enable it in Schedulely's settings and choose every hour, 6 hours, 12 hours, day, or week. Automatic run notices go to the enabling administrator's inbox by default; they can opt into email in **Account → Notifications**.

If you choose AI ordering, configure a model for **Order the queue** in **Settings → AI**. A manual run sends only numbered, title-derived slugs. Schedulely falls back to PHP ordering when the task is unavailable.

## Tests

The integration suite uses Teme's testing kit, Pest 5, and Teme's PostgreSQL test database. See [AGENTS.md](AGENTS.md#run-the-tests) for the commands.
