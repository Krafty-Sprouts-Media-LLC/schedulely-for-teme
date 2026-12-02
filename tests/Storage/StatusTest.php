<?php
/**
 * Filename: StatusTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The notices Schedulely raises on every admin page, standing in for the
 *              capacity pill, the stat cards and the notification email Teme gives a
 *              plugin no screen or mail door for.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Status\StatusChecks;
use KraftySprouts\Schedulely\Tests\Support\ArraySettings;
use KraftySprouts\Schedulely\Tests\Support\FixedSecret;
use Teme\Contracts\Status\StatusNotice;

const STATUS_NOW = 1_794_988_800;

/**
 * @param  array<string, mixed>  $settings
 *
 * @return list<StatusNotice>
 */
function notices(array $settings = [], ?string $key = null): array
{
    $good = ['posts_per_day' => 3, 'scheduling_mode' => 'sequential', 'start_time' => '9:00 AM', 'end_time' => '5:00 PM'];
    $checks = new StatusChecks(new ArraySettings(['plugin.schedulely' => $settings + $good]), new FixedSecret($key), static fn (): int => STATUS_NOW, 'UTC');

    $found = [];
    foreach ($checks->statusChecks() as $check) {
        $notice = $check->notice();

        if ($notice !== null) {
            $found[] = $notice;
        }
    }

    return $found;
}

function messages(array $notices): array
{
    return array_map(static fn (StatusNotice $n): string => $n->message, $notices);
}

it('is quiet when everything is set up and nothing needs saying', function (): void {
    $found = notices();

    expect($found)->toBe([]);
});

it('warns when the window cannot hold the daily quota, and says what would fix it', function (): void {
    $found = notices(['posts_per_day' => 8, 'scheduling_mode' => 'random', 'start_time' => '5:00 PM', 'end_time' => '11:00 PM', 'min_interval' => 40]);

    expect($found)->toHaveCount(1)
        ->and($found[0]->level)->toBe('warning')
        ->and($found[0]->opensSettings)->toBeTrue()
        ->and($found[0]->message)->toContain('about 5')->and($found[0]->message)->toContain('8');
});

it('says timezone ordering needs Random mode', function (): void {
    $found = notices(['timezone_ordering' => true, 'scheduling_mode' => 'hybrid']);

    expect($found)->toHaveCount(1)->and($found[0]->level)->toBe('info')->and($found[0]->message)->toContain('Random');
});

it('warns when AI ordering is chosen without a key', function (): void {
    $found = notices(['reorder_queue' => true, 'ordering_method' => 'ai'], key: null);

    expect($found)->toHaveCount(1)->and($found[0]->level)->toBe('warning')->and($found[0]->message)->toContain('key');
    expect(notices(['reorder_queue' => true, 'ordering_method' => 'ai'], key: 'dummy-key-not-real'))->toBe([]);
});

it('does not worry about a missing key when AI ordering is off', function (): void {
    expect(notices(['reorder_queue' => false, 'ordering_method' => 'ai']))->toBe([])
        ->and(notices(['reorder_queue' => true, 'ordering_method' => 'php']))->toBe([]);
});
