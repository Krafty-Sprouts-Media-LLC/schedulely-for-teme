<?php
/**
 * Tests the plugin's request to Teme and its handling of numbered answers.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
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
            ->and($ask->timeoutSeconds)->toBe(600)
            ->and($ask->maxOutputTokens)->toBe(2036)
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

it('leaves room for a full answer to the largest pool, within what the manifest allows', function (): void {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/teme-plugin.json'), true);
    $ai = Mockery::mock(SiteAi::class);
    $ai->shouldReceive('ask')->once()
        ->withArgs(fn (AiAsk $ask): bool => $ask->maxOutputTokens === $manifest['contributes']['aiTasks'][0]['maxOutputTokens'])
        ->andReturn(new AiAnswer('model', null, ['ordered_ids' => range(1, 10000)], 90, 13, null, 'request'));

    expect((new AiOrderer($ai, 'acting-person'))->reorder(array_fill(0, 10000, aiItems()[0])))->toHaveCount(10000);
});
