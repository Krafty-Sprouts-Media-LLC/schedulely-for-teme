# Changelog

## [Unreleased]

The first release will be 0.1.0. Since the rebuild on Teme 1.9:

### Added

- Automatic runs every 6 or 12 hours.
- A time picker for when the window opens and closes. Times saved as text are still read.

### Changed

- Needs plugin kit 1.25 (Teme 2.1.0 or later).
- **Upcoming** lists the next items to publish first, instead of the oldest items.

### Removed

- **Furthest publish date** on Overview, until Teme can sort the schedule latest first (temecms/teme#1309).

### Fixed

- Items a visitor sent through a public form are never scheduled, so nothing unread is published.
- Overview's totals no longer go blank with more than 50 items.
- The chart covers the whole of a long period, by hour, day, week or month as Teme titles it.
- Titles in scripts such as Chinese or Arabic are no longer treated as one series.
- AI ordering has room for a complete answer for any pool size, and up to 10 minutes to give it.
- With US timezone-aware ordering, an item whose first time was refused stays within its state's waking hours.
- Opening the Queue page no longer logs two plugin errors.
- The Queue and Log pages no longer offer an Add button that could only fail.
- The two notice names read "Schedulely’s" again.
