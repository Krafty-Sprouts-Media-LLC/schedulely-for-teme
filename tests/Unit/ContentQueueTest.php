<?php
/**
 * Counting and searching Teme's queue: exact totals over more types than one
 * query names, and the furthest publish time of a long schedule.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Run\ContentQueue;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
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
    $reader = Mockery::mock(ContentReader::class);
    $reader->shouldReceive('queue')->andReturnUsing(static fn (QueueQuery $query): QueuePage => new QueuePage(array_map(
        static fn (int $at): QueuedItem => new QueuedItem(new ItemRef("i{$at}", 'post', 'Item', 'scheduled', null, 'en'), new DateTimeImmutable('@'.$at)),
        array_slice($matching($query), 0, $query->limit <= 10 ? $query->limit : throw new LogicException('Too many items listed.')),
    ), null));
    $counter = Mockery::mock(QueueCounter::class);
    $counter->shouldReceive('count')->atMost()->times(9)->andReturnUsing(static fn (QueueQuery $query): int => count($matching($query)));

    return new ContentQueue($reader, $counter);
}

it('finds the furthest publish time however long the schedule is', function (array $times): void {
    expect(contentQueue($times)->ahead(['post'], 'person', 1000, 8))->toBe(['count' => count($times), 'furthest' => max($times)]);
})->with([
    'one item' => [[5000]],
    'ten items' => [range(1000, 1009)],
    'weekdays only' => [array_values(array_filter(array_map(static fn (int $i): int => 1000 + $i * 10800, range(1, 2920)), static fn (int $at): bool => (int) gmdate('N', $at) < 6))],
    'a year at eight a day' => [array_map(static fn (int $i): int => 1000 + $i * 10800, range(1, 2920))],
    'far sparser than the quota' => [array_map(static fn (int $i): int => 1000 + $i * 86400, range(1, 400))],
    'busy, then sparse' => [[...array_map(static fn (int $i): int => 1000 + $i * 5000, range(1, 500)), ...array_map(static fn (int $i): int => 3_000_000 + $i * 86400, range(1, 200))]],
    'one far beyond the rest' => [[...range(1000, 1500), 90_000_000]],
]);

it('gives up rather than search on when a schedule is packed into one moment', function (): void {
    expect(contentQueue(array_fill(0, 300, 7000))->ahead(['post'], 'person', 1000, 8)['furthest'])->toBeNull();
});

it('answers nothing when nothing is scheduled from then on', function (): void {
    expect(contentQueue([10, 20])->ahead(['post'], 'person', 1000, 8)['furthest'])->toBeNull()
        ->and(contentQueue([5000])->ahead([], 'person', 1000, 8)['furthest'])->toBeNull();
});

it('counts over more types than one query names, and none when none are chosen', function (): void {
    $types = [...array_map(static fn (int $i): string => "type{$i}", range(1, 12)), 'post'];

    expect(contentQueue([5000, 6000])->count('scheduled', $types, 'person'))->toBe(2)
        ->and(contentQueue([5000, 6000])->count('scheduled', [], 'person'))->toBe(0);
});
