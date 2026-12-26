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

        // Later (temecms/teme#1310): leave visitors' submissions out of the count, as waiting() does.
        // No types means every type to Teme, and none here. A query names ten at most.
        foreach (array_chunk($types, self::TYPE_FILTER_LIMIT) as $some) {
            $total += $this->counter->count(new QueueQuery([$status], $some, scheduledFrom: self::instant($from), scheduledTo: self::instant($to)), $personId);
        }

        return $total;
    }

    // Later (temecms/teme#1309): the furthest publish time, read as the first item of the
    // schedule sorted latest first. Teme sorts soonest first only.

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

    private static function instant(?int $timestamp): ?DateTimeImmutable
    {
        return $timestamp === null ? null : new DateTimeImmutable('@'.$timestamp);
    }
}
