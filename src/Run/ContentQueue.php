<?php
/**
 * Reads Schedulely's items from Teme in the order the queue returns them.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use DateTimeImmutable;
use Generator;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\QueueQuery;

/**
 * Pages through and counts Teme's queue without persisting a copy of it.
 *
 * @since next
 */
final readonly class ContentQueue
{
    private const int PAGE_SIZE = 200;

    private const int TYPE_FILTER_LIMIT = 10;

    /** How many items ahead() lists at most: Teme reads each listed item on its own, and an area has 250 ms. */
    private const int TAIL = 10;

    /** How many times ahead() narrows a long schedule before giving up. */
    private const int MOST_PROBES = 8;

    /** @since next */
    public function __construct(private ContentReader $reader, private QueueCounter $counter) {}

    /**
     * Returns a bounded queue preview, or null when the type filter won't fit in one read.
     * Scheduled items come soonest first, others oldest first.
     *
     * @param  list<string>  $types
     *
     * @since next
     */
    public function preview(string $status, array $types, string $personId, int $limit): ?QueuePage
    {
        if ($types === []) {
            return new QueuePage([], null);
        }

        return count($types) > self::TYPE_FILTER_LIMIT
            ? null
            : $this->reader->queue(new QueueQuery([$status], $types, limit: $limit, sort: $status === 'scheduled' ? 'scheduledFor' : 'id'), $personId);
    }

    /**
     * How many items have the status, optionally only those scheduled between two instants, both included.
     *
     * @param  list<string>  $types
     *
     * @since next
     */
    public function count(string $status, array $types, string $personId, ?int $from = null, ?int $to = null): int
    {
        $total = 0;

        // No types means every type to Teme, and none here. A query names ten at most.
        foreach (array_chunk($types, self::TYPE_FILTER_LIMIT) as $some) {
            $total += $this->counter->count(new QueueQuery([$status], $some, scheduledFrom: self::instant($from), scheduledTo: self::instant($to)), $personId);
        }

        return $total;
    }

    /**
     * How many items are scheduled from an instant on, and the latest publish time among
     * them: null when there are none, or when it can't be found quickly. Teme lists soonest
     * first only, and listing is slow where counting is not, so this jumps ahead, first by
     * the daily quota and then by the spacing it finds, until only the last few items are left, then lists those.
     *
     * @param  list<string>  $types
     * @param  int  $perDay  about how many items a day holds
     *
     * @return array{count: int, furthest: int|null}
     *
     * @since next
     */
    public function ahead(array $types, string $personId, int $from, int $perDay): array
    {
        $total = 0;
        $furthest = null;

        foreach (array_chunk($types, self::TYPE_FILTER_LIMIT) as $some) {
            $count = $this->count('scheduled', $some, $personId, $from);
            $found = $this->furthestOf($some, $personId, $from, $count, max(1, $perDay));
            $total += $count;
            $furthest = $found === null ? $furthest : max($furthest ?? $found, $found);
        }

        return ['count' => $total, 'furthest' => $furthest];
    }

    /**
     * Returns items that wait for a time, oldest first, up to the supplied limit. What a
     * visitor sent through a public form is left out: it waits for a person to review it.
     *
     * @param  list<string>  $types
     *
     * @return Generator<int, QueuedItem>
     *
     * @since next
     */
    public function waiting(string $status, array $types, string $personId, int $limit): Generator
    {
        foreach ($this->items($status, $types, $personId) as $item) {
            if ($item->item->submission) {
                continue;
            }

            yield $item;

            if (--$limit <= 0) {
                return;
            }
        }
    }

    /**
     * Returns every scheduled item, oldest first.
     *
     * @param  list<string>  $types
     *
     * @return Generator<int, QueuedItem>
     *
     * @since next
     */
    public function scheduled(array $types, string $personId): Generator
    {
        return $this->items('scheduled', $types, $personId);
    }

    /**
     * @param  list<string>  $types
     *
     * @return Generator<int, QueuedItem>
     */
    private function items(string $status, array $types, string $personId): Generator
    {
        if ($types === []) {
            return;
        }

        // For more than ten selected types, keep one cursor over Teme's global order.
        $typeFilter = count($types) <= self::TYPE_FILTER_LIMIT ? $types : [];
        $after = null;

        do {
            $page = $this->reader->queue(new QueueQuery([$status], $typeFilter, $after, self::PAGE_SIZE), $personId);

            foreach ($page->items as $item) {
                if (in_array($item->item->type, $types, true)) {
                    yield $item;
                }
            }

            $after = $page->next;
        } while ($after !== null);
    }

    /** @param  list<string>  $types */
    private function furthestOf(array $types, string $personId, int $from, int $left, int $perDay): ?int
    {
        $empty = null;
        $spacing = 86400 / $perDay;

        for ($probes = 0; $left > self::TAIL; $probes++) {
            if ($probes === self::MOST_PROBES) {
                return null;
            }

            $probe = $empty === null
                ? $from + max(1, (int) (($left - self::TAIL / 2) * $spacing))
                : intdiv($from + $empty, 2);
            $count = $this->count('scheduled', $types, $personId, $probe);

            if ($count === 0) {
                $empty = $probe;
            } else {
                // From the first jump on, go by the spacing seen, not the quota's.
                $spacing = $count < $left ? ($probe - $from) / ($left - $count) : $spacing * 2;
                [$from, $left] = [$probe, $count];
            }
        }

        if ($left === 0) {
            return null;
        }

        $page = $this->reader->queue(new QueueQuery(['scheduled'], $types, limit: self::TAIL, scheduledFrom: self::instant($from), sort: 'scheduledFor'), $personId);
        $last = $page->items === [] ? null : $page->items[array_key_last($page->items)];

        return $last?->scheduledFor?->getTimestamp();
    }

    private static function instant(?int $timestamp): ?DateTimeImmutable
    {
        return $timestamp === null ? null : new DateTimeImmutable('@'.$timestamp);
    }
}
