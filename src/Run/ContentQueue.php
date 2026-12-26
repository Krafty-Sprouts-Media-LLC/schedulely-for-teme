<?php
/**
 * Reads Schedulely's items from Teme in the order the queue returns them.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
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
 * @since 0.1.0
 */
final readonly class ContentQueue
{
    private const int PAGE_SIZE = 200;

    private const int TYPE_FILTER_LIMIT = 10;

    /** @since 0.1.0 */
    public function __construct(private ContentReader $reader, private QueueCounter $counter) {}

    /**
     * Returns a bounded queue preview, or null when the type filter won't fit in one read.
     * Scheduled items come soonest first, others oldest first.
     *
     * @param  list<string>  $types
     *
     * @since 0.1.0
     */
    public function preview(string $status, array $types, string $personId, int $limit): ?QueuePage
    {
        if ($types === []) {
            return new QueuePage([], null);
        }

        return count($types) > self::TYPE_FILTER_LIMIT
            ? null
            : $this->reader->queue(new QueueQuery([$status], $types, limit: $limit, sort: $status === 'scheduled' ? 'scheduledFor' : 'id', submissions: self::submissions($status)), $personId);
    }

    /**
     * How many items have the status, optionally only those scheduled between two instants, both included.
     *
     * @param  list<string>  $types
     *
     * @since 0.1.0
     */
    public function count(string $status, array $types, string $personId, ?int $from = null, ?int $to = null): int
    {
        $total = 0;

        // No types means every type to Teme, and none here. A query names ten at most.
        foreach (array_chunk($types, self::TYPE_FILTER_LIMIT) as $some) {
            $total += $this->counter->count(new QueueQuery([$status], $some, scheduledFrom: self::instant($from), scheduledTo: self::instant($to), submissions: self::submissions($status)), $personId);
        }

        return $total;
    }

    /**
     * The latest publish time in the schedule, or null when nothing is scheduled.
     *
     * @param  list<string>  $types
     *
     * @since 0.1.0
     */
    public function furthest(array $types, string $personId): ?int
    {
        $latest = null;

        foreach (array_chunk($types, self::TYPE_FILTER_LIMIT) as $some) {
            $page = $this->reader->queue(new QueueQuery(['scheduled'], $some, limit: 1, sort: 'scheduledFor', descending: true), $personId);
            $found = ($page->items[0] ?? null)?->scheduledFor?->getTimestamp();
            $latest = $found === null ? $latest : max($latest ?? $found, $found);
        }

        return $latest;
    }

    /**
     * Returns items that wait for a time, oldest first, up to the supplied limit. What a
     * visitor sent through a public form is left out: it waits for a person to review it.
     *
     * @param  list<string>  $types
     *
     * @return Generator<int, QueuedItem>
     *
     * @since 0.1.0
     */
    public function waiting(string $status, array $types, string $personId, int $limit): Generator
    {
        foreach ($this->items($status, $types, $personId) as $item) {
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
     * @since 0.1.0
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
            $page = $this->reader->queue(new QueueQuery([$status], $typeFilter, $after, self::PAGE_SIZE, submissions: self::submissions($status)), $personId);

            foreach ($page->items as $item) {
                if (in_array($item->item->type, $types, true)) {
                    yield $item;
                }
            }

            $after = $page->next;
        } while ($after !== null);
    }

    /**
     * Whether to list what visitors sent: never among items waiting for a time, and as Teme
     * has them once a person has scheduled one.
     */
    private static function submissions(string $status): ?bool
    {
        return $status === 'scheduled' ? null : false;
    }

    private static function instant(?int $timestamp): ?DateTimeImmutable
    {
        return $timestamp === null ? null : new DateTimeImmutable('@'.$timestamp);
    }
}
