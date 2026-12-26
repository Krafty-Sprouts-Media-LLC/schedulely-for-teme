# Schedulely: feature inventory (WordPress 1.8.15 → TemeCMS)

Source: the WordPress plugin `schedulely` 1.8.15 (read only). Every feature is
marked:

- **same in Teme**: behaves the same way for the person using it.
- **different in Teme**: the goal is kept, the way it works changes (how is said).
- **can't yet**: Teme has no socket for it. The missing socket is named. Each one
  is also a "wall" in [FINDINGS.md](FINDINGS.md).

Classifications were made from the handbook, the generated references and
`teme/contracts` only. Where a later step proved one wrong, the entry says so.

> Checked against Teme 4.0.0 (plugin kit 1.36) on 26 December 2026. Earlier findings are kept in [FINDINGS.md](FINDINGS.md).

## 1. Scheduling engine

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 1.1 | Take items from a configured status and give them future publish times | **same** | Teme lists drafts and review items through `ContentReader::queue()`, including drafts created before enabling and drafts from an import. Schedulely writes publish times with `ContentWriter::schedule()`. |
| 1.2 | Random mode (random time in the window, trial-and-error against used times, min-interval respected) | **same** | Ported as is, including the attempt budget (200 + 50 per used time). |
| 1.3 | Sequential mode (the usable window split into `quota` equal slots, slot start) | **same** | |
| 1.4 | Hybrid mode (equal slots, a random second inside each) | **same** | |
| 1.5 | Daily quota (1–100) | **same** | Declared as a `number` setting with `min`/`max`; Teme enforces it. |
| 1.6 | Time window (start/end, `5:00 PM` style) | **same** | Teme's time picker, kept as `17:00`. Text saved by an earlier version, such as `5:00 PM`, is still read; a time that can't be read fails the run without writing. |
| 1.7 | Overnight windows (end at or before start → ends next morning), logical "anchor day" | **same** | |
| 1.8 | Minimum interval (1–1440 min), enforced in Random mode | **same** | As in WordPress, Sequential/Hybrid ignore it and only the capacity check uses it. |
| 1.9 | Active weekdays | **same** | A `multiselect` setting (Sun–Sat). |
| 1.10 | Site timezone for every time | **same** | The time zone is supplied by `SiteInfo::timeZone()`. |
| 1.11 | Safety buffer: never schedule less than 30 min ahead (`schedulely_schedule_safety_buffer_seconds` filter) | **different** | A `number` setting in minutes, default 30. |
| 1.12 | Deficit completion: if the furthest window holds fewer than `quota` items and has not closed, fill it first | **same** | Counts use a snapshot of all matching scheduled items visible to the run person through `ContentReader::queue()`. |
| 1.13 | Next active day logic, skipping inactive weekdays, 21-day lookahead for the first window | **same** | |
| 1.14 | Pool size: at most N (1–10000) items per run, oldest first | **same** | Teme supplies the oldest-first order; Schedulely loads up to the pool size. |
| 1.15 | Post types to schedule | **same** | A multi-type picker, defaulting to Post. Teme omits types it can no longer resolve when reading the queue. |
| 1.16 | Post status to monitor (`draft`, `pending`, …) | **different** | A `select` of `draft` / `review`, Teme's two pre-schedule statuses. |
| 1.17 | Polylang: fetch across all languages | **same** | Each language version is its own item in Teme and is queued like any other. |
| 1.18 | Retry a failed write up to 2 times with different times (Random mode) | **same** | `WriteRefused` plays the part of `WP_Error`. |
| 1.19 | Batched "Schedule Now" runs with a transient cursor so each request is short | **different** | A tracked background job with `progress()` replaces the HTTP batches. Batch size is still a setting. |
| 1.20 | Capacity maths (efficiency by mode, suggestions: lower interval / quota / widen window) | **same** | `Capacity::calculate()` is a straight port. |
| 1.21 | Live capacity pill and suggestion buttons on the settings page | **different** | Overview compares estimated daily capacity with the quota. A configuration warning gives a suggestion when capacity falls short. |

## 2. Queue ordering

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 2.1 | Shuffle the pool before scheduling | **same** | |
| 2.2 | PHP ordering: group by slug stem (US state removed), spread series | **different** | Teme's `ItemRef` has no slug (and no URL for a draft), so the stem comes from the title, slugified, which is what WordPress itself falls back to when a draft has no slug. |
| 2.3 | Spread strategies `even` (position based) and `round_robin` | **same** | |
| 2.4 | US timezone-aware ordering: state detected from title and slug, each item published inside its zone's 7 AM–11 PM overlap with the window, Random mode only | **same** | Pure logic, ported. |
| 2.5 | AI ordering with fallback to PHP ordering, response validation and reconciliation, prompt, JSON mode, temperature, max tokens | **different** | Teme handles model choice, access and structured output. Schedulely reconciles the numbered answer and falls back to PHP if it cannot use it. |
| 2.6 | AI through WordPress 7.0's `wp_ai_client_prompt()` (no stored key, provider chosen in Connectors) | **same** | Teme provides the site AI connection; configure Order the queue in Settings > AI. |
| 2.7 | AI runs only on a manual run, never from cron | **same** | |
| 2.8 | AI reorder log (last 25 attempts, shown in settings, with a Clear button) | **different** | Tools > AI activity records sent requests. Schedulely logs completed runs and PHP fallback reasons, without storing prompts or responses. Log rows can be deleted. |

## 3. Authors

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 3.1 | Random author on each scheduled item | **not built** | Teme supports credit assignment. Not built. The people picker can now hold several people (Teme #858). |
| 3.2 | Excluded authors / preserved authors (multi-selects of users) | **not built** | Not built. Teme's multi-person setting (#858) now makes it possible. |
| 3.3 | Needs "a person to act as" | **different** | Manual runs act for the person who clicked, and scheduled runs act for the enabling administrator. Both use `JobContext::personId()`. |
| 3.4 | Random acting person among eligible authors | **removed** | Schedulely schedules as the person Teme supplies. Rotating the acting person is no longer a setting. |

## 4. Automation

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 4.1 | Auto-schedule on/off | **same** | Teme reads the boolean schedule switch at each scheduler pass. It defaults to off. |
| 4.2 | WP-Cron `twicedaily` | **different** | Teme runs the native schedule every hour, 6 hours, 12 hours (WordPress's rhythm), day (default) or week. |
| 4.3 | Cron failure caught, error email sent | **different** | Permanent setup failures appear in Tools > Jobs. The enabling administrator can receive an inbox or email notice for automatic runs. |
| 4.4 | "Run Schedule Now" button | **same** | The Overview action queues the scheduling job as the person who clicked. |
| 4.5 | `wp cron event run schedulely_auto_schedule` | **different** | `php artisan teme:plugins:run-due-schedules`. |
| 4.6 | Last-run timestamp | **same** | Completed runs show their start time and result under Log. |

## 5. Notifications

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 5.1 | HTML email after a run with counts, windows, upcoming list | **different** | Automatic runs send a plain-text notice with their summary. Upcoming items appear in the Queue tab. |
| 5.2 | Recipients chosen from users with `publish_posts` | **different** | A scheduled-run notice goes to the administrator the run acts for. |
| 5.3 | AI-written summary paragraph | **not ported** | Run summaries are computed from actual scheduling results. |
| 5.4 | Error email | **different** | The starter can turn on email for Schedulely automatic run failures. |
| 5.5 | Capacity pill / "queue is empty" / pool-overflow messages on the settings page | **different** | Overview shows capacity and exact queue and schedule totals, up to Teme's limit of 10,000. It also shows the furthest publish date. |

## 6. Settings and surfaces

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 6.1 | Four tab settings page (Schedule, Queue, Authors, AI & Notifications) | **different** | Teme draws Schedule, Queue, Ordering and Automation sections in the area Settings tab. |
| 6.2 | Sanitizers on every field | **same** | Teme checks `min`/`max`/`options`; the engine also clamps. |
| 6.3 | API key stored, never shown, "remove stored key" box | **different** | The core AI connection owns credentials. Schedulely does not ask for a provider key. |
| 6.4 | Dashboard stat cards, status bar, upcoming posts list | **different** | The Tools area and optional Home panel show figures. Queue lists up to 200 of the longest-waiting items and of the next to publish. |
| 6.5 | Tools → Schedulely menu entry and a Settings link on the plugin row | **same** | A Schedulely card on Tools opens the area. |
| 6.6 | Welcome notice, dismissed per user | **different** | Not built. A `StatusNotice` cannot be dismissed per person. |
| 6.7 | Defaults written on activation, version upgrade migrations | **different** | Defaults are declared in the manifest. Plugin tables come from migrations. |
| 6.8 | Uninstall removes everything | **different** | After disabling, `php artisan teme:plugins:remove-data krafty-sprouts/schedulely` removes the owned run table and saved plugin settings. |
| 6.9 | "Needs an account" | **different** | New in Teme: every write names the person it acts for (see 3.3). |
| 6.10 | Multisite / Polylang / cache plugins | **same** (not needed) | Each language version is its own item; Teme purges its caches itself. |

## 7. Developer surface

| # | WordPress feature | Mark | Notes |
|---|---|---|---|
| 7.1 | WordPress Abilities (`run-schedule`, `check-capacity`, `get-furthest-scheduled-date`, `preview-next-slot`, `run-ai-reorder`) for the command palette, REST and AI agents | **different** | Run now and Preview publish times are admin actions. Not built. Teme #785 now lets a plugin offer its actions to the API and agents. |
| 7.2 | Filters `schedulely_max_posts_per_run`, `schedulely_capacity_efficiency`, `schedulely_ai_*`, `schedulely_php_spread`, `schedulely_feature_*` | **different** | The values used by Schedulely are settings. The plugin does not declare its own hooks. |
| 7.3 | Action `schedulely_clear_cache`, `schedulely_pre_ai_reorder` | **not ported** | Teme invalidates content caches when scheduling changes. Schedulely does not declare its own hooks. |
| 7.4 | Debug log to `debug.log` | **can't yet** | `teme/contracts` has no logger. |
| 7.5 | GitHub update checker | **same** (not needed) | Composer handles updates. |
| 7.6 | Translations (`.pot`) | **same** | Every word through `__()`. |
