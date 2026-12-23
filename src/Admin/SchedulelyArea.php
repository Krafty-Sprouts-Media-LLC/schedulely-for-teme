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
use Teme\Contracts\Admin\AreaPeriod;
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
        // Two blocks, because Teme gives each its own 250 ms.
        return $block === 'schedule-ahead' ? $this->scheduleFigures($context) : $this->queueFigures($context);
    }

    /** @return array<string, Figure> */
    private function queueFigures(AreaContext $context): array
    {
        $options = $this->options();
        $capacity = (new Capacity($this->calendar, $options->mode))->calculate(
            $options->start, $options->end, $options->minInterval, $options->quota, $this->calendar->today(time()),
        );
        $figures = ['queued' => Figure::number($this->queue->count($options->status, $options->types, $context->personId))];

        if ($capacity->valid) {
            $figures['capacity'] = Figure::text($capacity->capacity.' / '.$capacity->desiredQuota);
        }

        $lastRun = $this->history->latest();
        if ($lastRun !== null) {
            $figures['last-scheduled'] = Figure::number((int) $lastRun->scheduled);
            $figures['last-failed'] = Figure::number((int) $lastRun->failed);
        }

        return $figures;
    }

    /** @return array<string, Figure> */
    private function scheduleFigures(AreaContext $context): array
    {
        $options = $this->options();
        $now = time();
        $ahead = $this->queue->ahead($options->types, $context->personId, $now, $options->quota);
        $today = $this->queue->count('scheduled', $options->types, $context->personId, ...$this->dayBounds($this->calendar->today($now)));
        $figures = ['scheduled-ahead' => Figure::number($ahead['count']), 'scheduled-today' => Figure::number($today)];

        if ($ahead['furthest'] !== null) {
            $figures['furthest'] = Figure::text($this->calendar->today($ahead['furthest']));
        }

        return $figures;
    }

    /** @return array{0: int, 1: int} the date's first and last second on the site's calendar */
    private function dayBounds(string $date): array
    {
        $day = new DateTimeImmutable($date, $this->calendar->timezone());

        return [$day->getTimestamp(), $day->modify('+1 day')->getTimestamp() - 1];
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
        $unit = $context->period->unit;
        $totals = $this->history->totals($start->getTimestamp(), $end->getTimestamp(), $zone->getName(), $unit);
        $labels = $this->labels($start, $end, $unit);
        $values = array_map(static fn (string $label): int => $totals[$label] ?? 0, $labels);

        return new Chart($labels, ['scheduled' => $values]);
    }

    /**
     * One label for each hour, day, week or month from start up to end, as Teme's chart reads
     * them: a week by its Monday.
     *
     * @return list<string>
     */
    private function labels(DateTimeImmutable $start, DateTimeImmutable $end, string $unit): array
    {
        [$format, $step] = match ($unit) {
            AreaPeriod::UNIT_HOUR => ['Y-m-d H:00', '+1 hour'],
            AreaPeriod::UNIT_WEEK => ['Y-m-d', '+1 week'],
            AreaPeriod::UNIT_MONTH => ['Y-m', '+1 month'],
            default => ['Y-m-d', '+1 day'],
        };
        $at = match ($unit) {
            AreaPeriod::UNIT_WEEK => $start->modify('monday this week'),
            AreaPeriod::UNIT_MONTH => $start->modify('first day of this month'),
            default => $start,
        };
        $labels = [];

        for (; $at < $end; $at = $at->modify($step)) {
            $labels[$at->format($format)] = true;
        }

        return array_slice(array_keys($labels), 0, Chart::MOST_LABELS);
    }

    /** @return array<string, int> */
    public function counts(AreaContext $context): array
    {
        $options = $this->options();

        return [
            'log' => $this->history->count(),
            'queue' => $this->queue->count($options->status, $options->types, $context->personId),
        ];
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
        $rows = array_map($record === 'upcoming' ? $this->upcomingRow(...) : $this->waitingRow(...), $preview->items ?? []);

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

    private function waitingRow(QueuedItem $entry): Row
    {
        return new Row($entry->item->id, [
            'title' => Cell::text($entry->item->title),
            'type' => Cell::text($entry->item->type),
            'status' => Cell::badge(match ($entry->item->status) {
                'draft' => Words::say('Draft'),
                'review' => Words::say('In review'),
                default => $entry->item->status,
            }),
        ]);
    }

    private function upcomingRow(QueuedItem $entry): Row
    {
        return new Row($entry->item->id, [
            'title' => Cell::text($entry->item->title),
            'type' => Cell::text($entry->item->type),
            'publish-at' => Cell::text($entry->scheduledFor?->setTimezone($this->calendar->timezone())->format('Y-m-d H:i') ?? ''),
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
