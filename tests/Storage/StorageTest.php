<?php
/**
 * Filename: StorageTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The plugin's run state and ordering stores,
 *              run against in-memory SQLite through the real migration file.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use KraftySprouts\Schedulely\Ordering\ReorderLogEntry;
use KraftySprouts\Schedulely\Storage\ReorderLogStore;
use KraftySprouts\Schedulely\Storage\StateStore;
use KraftySprouts\Schedulely\Tests\Support\TestDatabase;

function freshDatabase(): ConnectionInterface
{
    return TestDatabase::fresh();
}

it('keeps small values by name', function (): void {
    $state = new StateStore(freshDatabase());

    expect($state->get('last_run'))->toBeNull()->and($state->get('last_run', 0))->toBe(0);

    $state->put('last_run', 1_700_000_000);
    $state->put('last_report', ['count' => 4, 'errors' => ['x']]);
    $state->put('last_run', 1_700_000_100);

    expect($state->get('last_run'))->toBe(1_700_000_100)
        ->and($state->get('last_report'))->toBe(['count' => 4, 'errors' => ['x']]);

    $state->forget('last_run');

    expect($state->get('last_run'))->toBeNull();
});

it('logs ordering attempts newest first and keeps only the newest few', function (): void {
    $log = new ReorderLogStore(freshDatabase(), 3);

    foreach (['one', 'two', 'three', 'four'] as $i => $note) {
        $log->append(new ReorderLogEntry('success', 'php', 10 + $i, note: $note));
    }

    $recent = $log->recent();

    expect($recent)->toHaveCount(3)
        ->and(array_map(static fn (ReorderLogEntry $e): string => $e->note, $recent))->toBe(['four', 'three', 'two'])
        ->and($recent[0]->itemCount)->toBe(13);
});

it('stores an error row with its code and excerpts', function (): void {
    $log = new ReorderLogStore(freshDatabase(), 25);
    $log->append(new ReorderLogEntry('error', 'deepseek-v4-flash', 50, 401, 12, 'ai_http', 'bad key', '', 'raw body', 'The AI request failed'));
    $row = $log->recent()[0];

    expect($row->outcome)->toBe('error')
        ->and($row->httpCode)->toBe(401)
        ->and($row->usageTokens)->toBe(12)
        ->and($row->errorCode)->toBe('ai_http')
        ->and($row->rawExcerpt)->toBe('raw body');
});

it('clears the log', function (): void {
    $log = new ReorderLogStore(freshDatabase(), 25);
    $log->append(new ReorderLogEntry('success', 'php', 1));
    $log->clear();

    expect($log->recent())->toBe([]);
});
