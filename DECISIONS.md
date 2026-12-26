# Decisions

Design decisions for Schedulely. Prototype history is retained where it explains how the rebuild was reached.

**D1. Source of truth for Teme.** Only `teme-dev/docs/guides/developers/` (handbook), `docs/reference/` (generated), and `packages/teme-contracts/` (contracts and schema) were read. Not read: `docs/plans/`, `docs/proposals/`, `docs/architecture/`, Teme's `app/`, and the other two plugins on the site. Teme's `CHANGELOG.md` was read once for H1 (migrations) because it was the only place the answer was written down; this is recorded as a handbook gap. The `docs/plans/plugin-sockets-2.md` file that arrived with `git pull` was left unread on purpose: a developer outside the project would not use a plan to build against.

**D2. Updating teme-dev.** `git pull` brought two commits that only added planning documents. `composer.lock`, `package-lock.json` and every source file were unchanged, so `composer install` and `npm ci && npm run build` had nothing to do. The `composer install` that was started hung for eight minutes with no output (it was not the database or a lock: the site, `php artisan --version` and `migrate` all worked) and was stopped; the build output in `public/build` was already current. `php artisan migrate` said "Nothing to migrate". No other port session was running when this was done (checked in the session list), and the AdPlacr and Writura plugins were left enabled and untouched.

**D3. `TEME_PLUGIN_PATHS`** has the absolute path of this folder appended after the two existing entries, comma separated. No other line of the site's `.env` was changed; in particular `TEME_VERSION` stays (see FINDINGS H2).

**D4. Require `^1.30`, for both `requires.teme` and `teme/contracts`.** From Teme 2.0.0 the plugin kit has its own version, and Teme accepts a plugin whose range matches either one. 1.30 (Teme 2.8.0) is the kit whose queue can be read furthest first and without visitors' submissions. Tested on Teme 4.0.0.

**D5. Plugin identity.** Composer name and manifest `name`: `krafty-sprouts/schedulely`; `code`: `schedulely`; `author`: `Krafty Sprouts Media, LLC`; PHP namespace `KraftySprouts\Schedulely`; settings group `plugin.schedulely`; tables `schedulely_*`; the license stays GPL-2.0-or-later like the WordPress plugin.

**D6. PHP headers follow the handbook.** They carry the purpose, Composer package, `@since` and license. New public members use `@since next` until release.

**D7. `declare(strict_types=1)` and one-to-three-sentence class docblocks** everywhere, as the handbook recommends. Pint and PHPStan are used where they run (see REPORT.md).

**D8. Tests use Pest 5 and `teme/testing`.** The real plugin lifecycle and jobs run on Teme PostgreSQL; the scheduler, calendar and ordering rules also have isolated tests.

**D9. Randomness and time are injected.** `Random\Randomizer` and a `Clock` are constructor arguments so every algorithm is deterministic under test. WordPress's `rand()`, `shuffle()` and `time()` calls were the only non-determinism in the engine.

**D11. Slot-based and random placement keep WordPress's exact rules**, including its quirks: Sequential/Hybrid ignore the minimum interval; a failed slot counts toward the day's quota so the day advances; the safety buffer is applied to the start of the usable span.

**D12. Scheduling safety buffer and pool size remain Schedulely settings.** Provider options belong to the site’s AI connection.

**D13. AI ordering uses SiteAi.** Only numbered title-derived slugs are sent, in a fenced input. Model choice, access and usage live in Teme.

**D14. Run now uses Teme's native action.** The action and schedule queue the same job; only the action can use AI or PHP series ordering.

**D15. Automatic runs use Teme's schedule switch and interval.** Schedulely offers one, six or twelve hours, a day or a week, with daily as the default.

**D16. Teme owns the queue.** Reading it on each run finds drafts and scheduled items from before enablement. Schedulely applies the selected status and types.

**D17. A manual run is a background job, not a request.** It reports progress every "progress batch size" items (setting, default 75, as WordPress's batch size), and cancelling it (JobStopped) leaves what was scheduled in place and the rest queued. A retry after a crash simply continues, because scheduled items have left the queue.

**D18. ContentWriter owns scheduling writes.** Schedulely reads scheduled items at the start of each run and keeps newly assigned times in memory for that run.

**D19. AI ordering sends numbers, not IDs.** Numbered lines keep the answer short. The answer's limit grows with the queue, several times what the numbers need, up to the 64,000 tokens Teme allows, so a valid order is never cut short even for the largest pool. It isn't set to 64,000 for every request, because Teme passes the limit to the model as it is and a smaller model refuses one above its own.

**D20. Automatic runs use Teme notices.** The starter receives inbox notices by default and can opt into email. Manual action results use the core job summary.

**D21. Author rotation is deferred.** All queue reads and writes use `JobContext::personId()`; Teme #858 has since added the multi-person setting, so it can be built now.

**D22. Formatting.** `pint.json` is Teme's own Pint configuration with two rules turned off, `phpdoc_no_package` and `blank_line_after_opening_tag`, because they would strip the file header the project owner asked for. PHPStan runs at level 6 with no errors. Both run with the development site's binaries.

**D23. The live check is limited to what the public console can do** (FINDINGS H9). A permission check refused reading Teme's own application folder when I looked for a way to create content; the brief limits sources to the handbook, references and contracts, so that stands, and no workaround was tried.

**D25 (22 November). Docs updated, code not ported to the new sockets.** Teme's `main` moved to 1.0.0 while this work sat, and its handbook now documents most of what the port had to work around. The request was to update the docs, record where I stopped, and push, so that is what was done: the test fakes were repaired for the new contract methods (the suite broke on `OutboundHttp::postForm`, `ContentWriter::linkTranslations`, `JobContext::personId()` and `QueueOptions`; 228 tests pass again), the notes say what the new handbook claims, and the redesign is listed as the next round instead of being started unasked. The code still runs on the old workarounds and enables on the dev site.

**D24. The plugin is left enabled on the development site** with its tables, as the other two plugins are. Disabling it and `teme:plugins:remove-data` undo it fully.

**D26 (23 December). What a visitor sent is never scheduled.** With **In review** as the source status, items sent through a public form (`ItemRef::$submission`) would have been published without anyone reading them. A run skips them; a person can still schedule one by hand. The Waiting count and the Queue page leave them out too.

**D27 (23 December). A retry keeps the item's waking hours.** WordPress retries a failed Random write anywhere in the window, even with US timezone-aware ordering on. That contradicts the setting, so the port doesn't copy it.
