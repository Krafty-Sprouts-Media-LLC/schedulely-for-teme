<?php
/**
 * Tests the plugin's request to Teme and its handling of numbered answers.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Ordering\AiOrderer;
use Teme\Contracts\Ai\AiAnswer;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ItemRef;

function aiItems(): array
{
    return [
        new ItemRef('private-a', 'post', 'Best Pizza in Texas', 'draft', null, 'en'),
        new ItemRef('private-b', 'post', 'Best Pizza in Ohio', 'draft', null, 'en'),
        new ItemRef('private-c', 'post', 'A Standalone Piece', 'draft', null, 'en'),
    ];
}

it('asks the site AI as the job person and sends numbered titles as fenced inputs', function (): void {
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldReceive('ask')->once()->withArgs(function (AiAsk $ask, string $personId): bool {
        expect($ask->task)->toBe('order-queue')
            ->and($personId)->toBe('acting-person')
            ->and($ask->timeoutSeconds)->toBe(300)
            ->and($ask->schema['properties']['ordered_ids']['items']['type'])->toBe('integer')
            ->and($ask->instructions)->not->toContain('best-pizza-in-texas')
            ->and($ask->inputs)->toBe(['items' => "1\tbest-pizza-in-texas\n2\tbest-pizza-in-ohio\n3\ta-standalone-piece"]);

        return true;
    })->andReturn(new AiAnswer('model', null, ['ordered_ids' => [3, 1, 1, 99]], 90, 13, null, 'request'));

    $ordered = (new AiOrderer($ai, 'acting-person'))->reorder(aiItems());

    expect(array_column($ordered, 'id'))->toBe(['private-c', 'private-a', 'private-b']);
});

it('rejects an answer with no usable numbers', function (): void {
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldReceive('ask')->once()
        ->andReturn(new AiAnswer('model', null, ['ordered_ids' => [0, 99]], 90, 13, null, 'request'));

    expect(fn () => (new AiOrderer($ai, 'acting-person'))->reorder(aiItems()))->toThrow(AiRefused::class);
});

it('leaves large queues to PHP when the answer would exceed the output token limit', function (): void {
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldNotReceive('ask');

    expect(fn () => (new AiOrderer($ai, 'acting-person'))->reorder(array_fill(0, 2500, aiItems()[0])))
        ->toThrow(AiRefused::class);
});
