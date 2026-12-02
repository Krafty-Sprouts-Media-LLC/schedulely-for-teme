<?php
/**
 * Filename: AutomationTest.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Test coverage for the legacy Run now toggle.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

use KraftySprouts\Schedulely\Run\RunNowTrigger;
use KraftySprouts\Schedulely\Tests\Support\ArraySettings;
use KraftySprouts\Schedulely\Tests\Support\FakeJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Settings\SettingsChanged;

it('queues a run when the Run now setting is saved on, for the person who saved it', function (): void {
    $settings = new ArraySettings(['plugin.schedulely' => ['run_now' => true]]);
    $jobs = new FakeJobs;
    $id = (new RunNowTrigger($settings, $jobs))->settingsChanged(new SettingsChanged('plugin.schedulely', ['run_now', 'posts_per_day'], 'person-1'));

    expect($id)->toBe('job-1')
        ->and($jobs->queued)->toHaveCount(1)
        ->and($jobs->queued[0]['key'])->toBe('run')
        ->and($jobs->queued[0]['payload'])->toBe([]);
});

it('does not queue a run when Run now was saved off', function (): void {
    $settings = new ArraySettings(['plugin.schedulely' => ['run_now' => false]]);
    $jobs = new FakeJobs;

    expect((new RunNowTrigger($settings, $jobs))->settingsChanged(new SettingsChanged('plugin.schedulely', ['run_now'], 'p')))->toBeNull()
        ->and($jobs->queued)->toBe([]);
});

it('does not queue a run for another setting, or another plugin\'s group', function (): void {
    $settings = new ArraySettings(['plugin.schedulely' => ['run_now' => true]]);
    $jobs = new FakeJobs;
    $trigger = new RunNowTrigger($settings, $jobs);

    expect($trigger->settingsChanged(new SettingsChanged('plugin.schedulely', ['posts_per_day'], 'p')))->toBeNull()
        ->and($trigger->settingsChanged(new SettingsChanged('plugin.other', ['run_now'], 'p')))->toBeNull()
        ->and($trigger->settingsChanged(new SettingsChanged('general', ['run_now'], 'p')))->toBeNull()
        ->and($jobs->queued)->toBe([]);
});

it('does not blow up when Teme refuses to queue the job', function (): void {
    $settings = new ArraySettings(['plugin.schedulely' => ['run_now' => true]]);
    $jobs = new class extends FakeJobs
    {
        public function queue(string $key, array $payload = [], ?string $label = null, ?QueueOptions $options = null): string
        {
            throw new InvalidArgumentException('Only a person or the operator queues a plugin job.');
        }
    };

    expect((new RunNowTrigger($settings, $jobs))->settingsChanged(new SettingsChanged('plugin.schedulely', ['run_now'], null)))->toBeNull();
});

it('never takes an acting person from the settings event', function (): void {
    $settings = new ArraySettings(['plugin.schedulely' => ['run_now' => true]]);
    $jobs = new FakeJobs;
    (new RunNowTrigger($settings, $jobs))->settingsChanged(new SettingsChanged('plugin.schedulely', ['run_now'], null));

    expect($jobs->queued[0]['payload'])->toBe([]);
});
