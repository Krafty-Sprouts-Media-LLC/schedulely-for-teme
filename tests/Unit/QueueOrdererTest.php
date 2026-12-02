<?php
/**
 * Filename: QueueOrdererTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Choosing how the queue is ordered before scheduling: reorder with PHP
 *              or AI (falling back to PHP when AI fails), shuffle, or keep the order,
 *              and never reorder on an automatic run.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Ordering\AiOrderer;
use KraftySprouts\Schedulely\Ordering\OrderingMethod;
use KraftySprouts\Schedulely\Ordering\PhpOrderer;
use KraftySprouts\Schedulely\Ordering\QueueOrderer;
use KraftySprouts\Schedulely\Ordering\Spread;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Teme\Contracts\Ai\AiAnswer;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ItemRef;

function seriesQueue(): array
{
    return [
        new ItemRef('1', 'post', 'Best Pizza in Texas', 'draft', null, 'en'),
        new ItemRef('2', 'post', 'Best Pizza in Ohio', 'draft', null, 'en'),
        new ItemRef('3', 'post', 'Best Pizza in Utah', 'draft', null, 'en'),
        new ItemRef('4', 'post', 'Best Tacos in Texas', 'draft', null, 'en'),
        new ItemRef('5', 'post', 'Best Tacos in Ohio', 'draft', null, 'en'),
        new ItemRef('6', 'post', 'An Unrelated Post', 'draft', null, 'en'),
    ];
}

function orderIds(array $items): array
{
    return array_map(static fn (ItemRef $item): string => $item->id, $items);
}

function queueOrderer(bool $enabled, OrderingMethod $method, bool $shuffle, ?SiteAi $ai = null, int $seed = 3): QueueOrderer
{
    return new QueueOrderer($enabled, $method, $shuffle, new PhpOrderer(Spread::Even), new AiOrderer($ai ?? Mockery::mock(SiteAi::class), 'person'), new Randomizer(new Mt19937($seed)));
}

it('keeps oldest-first order when reordering and shuffling are both off', function (): void {
    $result = queueOrderer(false, OrderingMethod::Php, false)->order(seriesQueue(), true);

    expect(orderIds($result->items))->toBe(['1', '2', '3', '4', '5', '6'])->and($result->reordered)->toBeFalse();
});

it('shuffles when reordering is off and shuffling is on', function (): void {
    $result = queueOrderer(false, OrderingMethod::Php, true)->order(seriesQueue(), true);

    expect($result->reordered)->toBeFalse()
        ->and(orderIds($result->items))->not->toBe(['1', '2', '3', '4', '5', '6'])
        ->and(array_unique(orderIds($result->items)))->toHaveCount(6);
});

it('shuffles the same way for the same seed', function (): void {
    $a = queueOrderer(false, OrderingMethod::Php, true, seed: 11)->order(seriesQueue(), true);
    $b = queueOrderer(false, OrderingMethod::Php, true, seed: 11)->order(seriesQueue(), true);

    expect(orderIds($a->items))->toBe(orderIds($b->items));
});

it('orders in PHP when that is the method, without calling AI', function (): void {
    $result = queueOrderer(true, OrderingMethod::Php, true)->order(seriesQueue(), true);

    expect(orderIds($result->items))->toBe(['1', '4', '2', '6', '5', '3'])
        ->and($result->reordered)->toBeTrue()
        ->and($result->method)->toBe('php');
});

it('does not reorder an automatic run, which still shuffles when shuffling is on', function (): void {
    $result = queueOrderer(true, OrderingMethod::Php, true)->order(seriesQueue(), false);

    expect(orderIds($result->items))->not->toBe(['1', '4', '2', '6', '5', '3'])
        ->and($result->reordered)->toBeFalse();
});

it('uses the AI order when AI succeeds', function (): void {
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldReceive('ask')->once()->andReturn(new AiAnswer('model', null, ['ordered_ids' => [6, 5, 4, 3, 2, 1]], 40, 20, null, 'request'));

    $result = queueOrderer(true, OrderingMethod::Ai, true, $ai)->order(seriesQueue(), true);

    expect(orderIds($result->items))->toBe(['6', '5', '4', '3', '2', '1'])
        ->and($result->method)->toBe('ai');
});

it('falls back to PHP ordering and records the reason when Site AI refuses', function (): void {
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldReceive('ask')->once()->andThrow(new AiRefused('no-model', 'Choose an AI model.'));

    $result = queueOrderer(true, OrderingMethod::Ai, false, $ai)->order(seriesQueue(), true);

    expect(orderIds($result->items))->toBe(['1', '4', '2', '6', '5', '3'])
        ->and($result->method)->toBe('php')
        ->and($result->reordered)->toBeTrue()
        ->and($result->fallbackReason)->toBe('no-model');
});

it('leaves a queue of one or none alone', function (): void {
    $orderer = queueOrderer(true, OrderingMethod::Php, true);

    expect($orderer->order([], true)->items)->toBe([])
        ->and(orderIds($orderer->order([seriesQueue()[0]], true)->items))->toBe(['1']);
});
