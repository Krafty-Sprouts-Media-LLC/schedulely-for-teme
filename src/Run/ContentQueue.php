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

use Generator;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\QueueQuery;

/**
 * Pages through Teme's queue without persisting a copy of it.
 *
 * @since next
 */
final readonly class ContentQueue
{
    private const int PAGE_SIZE = 200;

    private const int TYPE_FILTER_LIMIT = 10;

    /** @since next */
    public function __construct(private ContentReader $reader) {}

    /**
     * Returns a bounded queue preview, or null when the type filter won't fit in one read.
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
            : $this->reader->queue(new QueueQuery([$status], $types, limit: $limit), $personId);
    }

    /**
     * Returns matching items, oldest first, up to the supplied limit.
     *
     * @param  list<string>  $types
     *
     * @return Generator<int, QueuedItem>
     *
     * @since next
     */
    public function items(string $status, array $types, string $personId, int $limit = PHP_INT_MAX): Generator
    {
        if ($types === []) {
            return;
        }

        // For more than ten selected types, keep one cursor over Teme's global order.
        $typeFilter = count($types) <= self::TYPE_FILTER_LIMIT ? $types : [];
        $after = null;

        do {
            $page = $this->reader->queue(new QueueQuery([$status], $typeFilter, $after, min($limit, self::PAGE_SIZE)), $personId);

            foreach ($page->items as $item) {
                if (in_array($item->item->type, $types, true)) {
                    yield $item;
                    if (--$limit === 0) {
                        return;
                    }
                }
            }

            $after = $page->next;
        } while ($after !== null);
    }
}
