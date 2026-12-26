# Schedulely

Schedulely gives your waiting drafts publish times. Choose how many items go live a day, on which weekdays and between which hours, and it spreads the queue over the coming days for you.

## Features

- **Your own rhythm.** Set the number of items a day, the weekdays, the hours, and the smallest gap between two items. The hours may run past midnight.
- **Three ways to place items.** Random looks most natural, Sequential spaces items evenly, and Hybrid picks a random moment inside even slots.
- **Fills gaps first.** If the last scheduled day isn't full yet, new items go there before a new day starts.
- **Drafts or items in review,** for the content types you choose. Drafts that were waiting before you installed Schedulely count too.
- **Keeps a series apart.** "Best pizza in Texas" and "Best pizza in Ohio" don't have to go out one after the other. Schedulely can space them by their titles, or ask the AI model your site uses.
- **US time zones.** An item about a US state can go live while people there are awake.
- **By hand or on its own.** Press a button, or let it run every hour, 6 hours, 12 hours, day or week.
- **Preview.** See example times for the first items before anything is scheduled.
- **An overview.** What is waiting, what is scheduled, how far ahead the schedule reaches, and a log of every finished run.

Items a visitor sent through a public form are never scheduled. They wait for a person to read them.

## Requirements

- Teme 2.8.0 or later.
- Teme's queue workers and scheduler running, as for Teme's own background work.
- For AI ordering only: an AI connection in **Settings › AI**.

## Install

1. In **Plugins**, choose to add a plugin, find **Schedulely** in Teme's directory and install it.
2. Turn it on and agree to what it asks for. Automatic runs act for the administrator who turned it on.

From the command line, name that administrator:

```sh
php artisan teme:plugins:enable krafty-sprouts/schedulely --agree --as=admin@example.com
```

## Usage

Open **Schedulely** from **Plugins**. Before Teme 4, it is under **Tools**.

1. In **Settings**, choose your hours, weekdays and items a day.
2. On **Overview**, press **Preview publish times**. Example times appear in **Tools › Jobs**, and nothing is scheduled.
3. Press **Schedule the queue now**. Each waiting item gets a publish time, and Teme publishes it then.

To change one item afterwards, open it in the editor as usual. Administrators and editors can use Schedulely; an administrator can change its settings.

## Configuration

| Section | What you choose |
|---|---|
| Schedule | Items a day, opening and closing time, smallest gap, weekdays, how items are placed, and how soon from now the first may go out |
| Queue | Drafts or items in review, the content types, the most items a run takes, and how often it reports progress |
| Ordering | Spacing a series apart, by title or with AI, US time zones, or a shuffle |
| Automation | Whether it runs on its own, and how often |

Automatic running is off until you turn it on. Spacing a series apart happens only when you start a run yourself; automatic runs shuffle the queue or take the oldest first.

If the hours are too short for the items a day you asked for, Schedulely says so and suggests what to change.

## Permissions

| Schedulely asks to | Because |
|---|---|
| Read content | It lists the items that wait and the ones already scheduled |
| Write content | It gives items their publish times. It never changes their words |
| Run background jobs | A long queue is scheduled in the background |
| Use AI | Only for AI ordering, and only when you choose it |
| Send notices | It tells the administrator it runs for how an automatic run went |

Schedulely can do only what the person it acts for may do.

## Privacy

Schedulely contacts no service of its own. If you choose AI ordering, a run you start sends the waiting items' titles, in a shortened form and never their text, to the AI model your site uses. If AI can't answer, Schedulely orders the queue itself.

It keeps one table, the log of its runs: when each ran, how many items it scheduled, and the result.

## Support

Report a problem or ask for a feature in [the issue list](https://github.com/Krafty-Sprouts-Media-LLC/schedulely-for-teme/issues). What changed in each version is in the [changelog](CHANGELOG.md).

## Licence

Copyright © 2026 Krafty Sprouts Media, LLC. Released under the [GNU General Public License](LICENSE), version 2 or later.
