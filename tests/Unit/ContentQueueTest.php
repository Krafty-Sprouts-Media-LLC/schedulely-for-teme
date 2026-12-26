<?php
/**
 * Counting Teme's queue: exact totals over more types than one query names.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Run\ContentQueue;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueueQuery;

/**
 * @param  list<int>  $times  publish times of scheduled posts
 */
function contentQueue(array $times): ContentQueue
{
    sort($times);
    $matching = static fn (QueueQuery $query): array => in_array('post', $query->types, true)
        ? array_values(array_filter($times, static fn (int $at): bool => $at >= ($query->scheduledFrom?->getTimestamp() ?? 0) && $at <= ($query->scheduledTo?->getTimestamp() ?? PHP_INT_MAX)))
        : [];
    $counter = Mockery::mock(QueueCounter::class);
    $counter->shouldReceive('count')->andReturnUsing(static fn (QueueQuery $query): int => count($matching($query)));

    return new ContentQueue(Mockery::mock(ContentReader::class), $counter);
}

it('counts over more types than one query names, and none when none are chosen', function (): void {
    $types = [...array_map(static fn (int $i): string => "type{$i}", range(1, 12)), 'post'];

    expect(contentQueue([5000, 6000])->count('scheduled', $types, 'person'))->toBe(2)
        ->and(contentQueue([5000, 6000])->count('scheduled', [], 'person'))->toBe(0);
});
