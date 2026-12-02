<?php
/**
 * Supplies the Tools area with bounded live queue reads and persisted run history.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Admin;

use DateTimeImmutable;
use KraftySprouts\Schedulely\Engine\Capacity;
use KraftySprouts\Schedulely\Run\ContentQueue;
use KraftySprouts\Schedulely\Settings\Options;
use KraftySprouts\Schedulely\Storage\RunHistory;
use KraftySprouts\Schedulely\Support\Words;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use stdClass;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasAreaCounts;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Settings\SettingsReader;

/**
 * Answers Teme's overview, Queue and Log blocks, and deletes selected run log rows.
 *
 * @since next
 */
final readonly class SchedulelyArea implements HasAreaCounts, PluginArea
{
    private const int PREVIEW_ROWS = 20;

    private const int FIGURE_ROWS = 50;

    /** @since next */
    public function __construct(
        private ContentQueue $queue,
        private RunHistory $history,
        private SettingsReader $settings,
        private SiteCalendar $calendar,
    ) {}

    /** @return array<string, Figure> */
    public function figures(string $page, string $block, AreaContext $context): array
    {
        $options = $this->options();
        $now = time();
        $today = $this->calendar->today($now);
        $capacity = (new Capacity($this->calendar, $options->mode))->calculate(
            $options->start, $options->end, $options->minInterval, $options->quota, $today,
        );
        $figures = [];

        if ($capacity->valid) {
            $figures['capacity'] = Figure::text($capacity->capacity.' / '.$capacity->desiredQuota);
        }

        $lastRun = $this->history->latest();
        if ($lastRun !== null) {
            $figures['last-scheduled'] = Figure::number((int) $lastRun->scheduled);
            $figures['last-failed'] = Figure::number((int) $lastRun->failed);
        }

        $waiting = $this->preview($options->status, $options, $context, self::FIGURE_ROWS);
        if ($waiting !== null && $waiting->next === null) {
            $figures['queued'] = Figure::number(count($waiting->items));
        }

        $scheduled = $this->preview('scheduled', $options, $context, self::FIGURE_ROWS);

        return $figures + $this->scheduledFigures($scheduled, $today, $now);
    }

    /** @return array<string, Figure> */
    private function scheduledFigures(?QueuePage $page, string $today, int $now): array
    {
        if ($page === null || $page->next !== null) {
            return [];
        }

        $todayCount = 0;
        $aheadCount = 0;
        $furthest = null;

        foreach ($page->items as $entry) {
            $publishAt = $entry->scheduledFor?->getTimestamp();
            if ($publishAt === null) {
                continue;
            }

            if ($this->calendar->today($publishAt) === $today) {
                $todayCount++;
            }

            if ($publishAt >= $now) {
                $aheadCount++;
                $furthest = max($furthest ?? $publishAt, $publishAt);
            }
        }

        $figures = ['scheduled-today' => Figure::number($todayCount), 'scheduled-ahead' => Figure::number($aheadCount)];
        if ($furthest !== null) {
            $figures['furthest'] = Figure::text($this->calendar->today($furthest));
        }

        return $figures;
    }

    /** @since next */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        if ($context->period === null) {
            return new Chart([], []);
        }

        $zone = $this->calendar->timezone();
        $start = new DateTimeImmutable($context->period->start, $zone);
        $end = new DateTimeImmutable($context->period->end, $zone)->modify('+1 day');
        $totals = $this->history->totalsByDay($start->getTimestamp(), $end->getTimestamp(), $zone->getName());
        $labels = [];
        $values = [];

        for ($day = $start; $day < $end && count($labels) < Chart::MOST_LABELS; $day = $day->modify('+1 day')) {
            $label = $day->format('Y-m-d');
            $labels[] = $label;
            $values[] = $totals[$label] ?? 0;
        }

        return new Chart($labels, ['scheduled' => $values]);
    }

    /** @return array<string, int> */
    public function counts(AreaContext $context): array
    {
        $options = $this->options();
        $waiting = $this->preview($options->status, $options, $context, self::FIGURE_ROWS);
        $counts = ['log' => $this->history->count()];

        if ($waiting !== null && $waiting->next === null) {
            $counts['queue'] = count($waiting->items);
        }

        return $counts;
    }

    /** @since next */
    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        if ($record === 'run') {
            return new RowPage(
                array_map($this->runRow(...), $this->history->page($query->page, $query->perPage)),
                $this->history->count(),
            );
        }

        if ($query->page !== 1 || ! in_array($record, ['waiting', 'upcoming'], true)) {
            return new RowPage([]);
        }

        $options = $this->options();
        $status = $record === 'upcoming' ? 'scheduled' : $options->status;
        $preview = $this->preview($status, $options, $context, self::PREVIEW_ROWS);
        $rows = array_map($this->queueRow(...), $preview->items ?? []);

        return new RowPage($rows, $preview !== null && $preview->next === null ? count($rows) : null);
    }

    /** @since next */
    public function values(string $record, string $id, AreaContext $context): ?array
    {
        return null;
    }

    /** @since next */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        throw new WriteRefused(Words::say('Schedulely records cannot be edited.'));
    }

    /** @since next */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        if ($record !== 'run' || $action !== 'delete' || ! in_array('manage', $context->permissions, true) || $ids === []) {
            throw new WriteRefused(Words::say('Only run history can be deleted.'));
        }

        $runIds = [];
        foreach ($ids as $id) {
            $number = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($number === false) {
                throw new WriteRefused(Words::say('A run ID was not valid.'));
            }
            $runIds[] = $number;
        }

        return new Saved($ids[0], $this->history->delete($runIds));
    }

    private function options(): Options
    {
        return Options::read($this->settings, $this->calendar->timezone()->getName());
    }

    private function preview(string $status, Options $options, AreaContext $context, int $limit): ?QueuePage
    {
        return $this->queue->preview($status, $options->types, $context->personId, $limit);
    }

    private function queueRow(QueuedItem $entry): Row
    {
        $status = match ($entry->item->status) {
            'draft' => Words::say('Draft'),
            'review' => Words::say('In review'),
            'scheduled' => Words::say('Scheduled'),
            default => $entry->item->status,
        };
        $publishAt = $entry->scheduledFor?->setTimezone($this->calendar->timezone())->format('Y-m-d H:i');

        return new Row($entry->item->id, [
            'title' => Cell::text($entry->item->title),
            'type' => Cell::text($entry->item->type),
            'status' => Cell::badge($status),
            'publish-at' => Cell::text($publishAt ?? ''),
        ]);
    }

    private function runRow(stdClass $run): Row
    {
        $ordering = match (true) {
            $run->ordered_by === 'ai' => Words::say('AI'),
            $run->ai_fallback !== null => Words::say('PHP fallback (:reason)', ['reason' => (string) $run->ai_fallback]),
            $run->ordered_by === 'php' => Words::say('PHP'),
            default => '',
        };

        return new Row((string) $run->id, [
            'started' => Cell::text($this->calendar->format('Y-m-d H:i', (int) $run->started_at)),
            'trigger' => Cell::text($run->manual ? Words::say('Run now') : Words::say('Automatic')),
            'summary' => Cell::text((string) $run->summary),
            'ordering' => Cell::text($ordering),
        ]);
    }
}
