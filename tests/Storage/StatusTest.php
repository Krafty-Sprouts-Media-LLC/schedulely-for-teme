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
use Teme\Contracts\Ai\AiStanding;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Status\StatusNotice;

const STATUS_NOW = 1_794_988_800;

/**
 * @param  array<string, mixed>  $settings
 *
 * @return list<StatusNotice>
 */
function notices(array $settings = [], ?AiStanding $standing = null): array
{
    $good = ['posts_per_day' => 3, 'scheduling_mode' => 'sequential', 'start_time' => '9:00 AM', 'end_time' => '5:00 PM'];
    $ai = Mockery::mock(SiteAi::class);
    if ($standing !== null) {
        $ai->shouldReceive('standing')->once()->with('order-queue')->andReturn($standing);
    }
    $checks = new StatusChecks(new ArraySettings(['plugin.schedulely' => $settings + $good]), $ai, static fn (): int => STATUS_NOW, 'UTC');

    $found = [];
    foreach ($checks->statusChecks() as $check) {
        $notice = $check->notice();

        if ($notice !== null) {
            $found[] = $notice;
        }
    }

    return $found;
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
    $found = notices(['reorder_queue' => true, 'timezone_ordering' => true, 'scheduling_mode' => 'hybrid']);

    expect($found)->toHaveCount(1)->and($found[0]->level)->toBe('warning')->and($found[0]->message)->toContain('Random');
});

it('uses the AI standing sentence when the ordering task is unavailable', function (): void {
    $settings = ['reorder_queue' => true, 'ordering_method' => 'ai'];
    $refused = new AiStanding(false, 'no-model', 'Choose a model in Settings.', 0, 0, null);
    $ready = new AiStanding(true, 'ready', '', 0, 0, null);

    $notices = notices($settings, $refused);
    expect($notices)->toHaveCount(1)
        ->and($notices[0]->level)->toBe('warning')
        ->and($notices[0]->message)->toBe($refused->sentence)
        ->and(notices($settings, $ready))->toBe([]);
});

it('does not check AI when that ordering method will not run', function (): void {
    expect(notices(['reorder_queue' => false, 'ordering_method' => 'ai']))->toBe([])
        ->and(notices(['reorder_queue' => true, 'ordering_method' => 'php']))->toBe([]);
});
