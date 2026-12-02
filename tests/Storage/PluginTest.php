<?php
/**
 * Filename: PluginTest.php
 * Description: Exercises Schedulely's real install and job entry point on Teme.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since next
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Teme\Testing\JobRun;
use Teme\Testing\Person;
use Teme\Testing\PluginUnderTest;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

function enableSchedulely(TemeTestCase $site, ?Person $admin = null): PluginUnderTest
{
    $plugin = $site->plugin(dirname(__DIR__, 2))->enable($admin);

    // The kit enables the plugin and runs jobs in one app scope. Notices
    // normally see a fresh registry on the next request or worker lifecycle.
    app()->forgetScopedInstances();

    return $plugin;
}

it('enables Schedulely and runs its scheduling job on Teme 1.9.1', function (): void {
    $admin = $this->person('administrator');
    $plugin = enableSchedulely($this, $admin);

    $job = $plugin->runJob('run');
    expect($job->state)->toBe(JobRun::FINISHED)
        ->and($job->message)->toBe('No items are waiting to be scheduled.');
});

it('accepts multiple content types from the site picker', function (): void {
    $plugin = enableSchedulely($this);

    $plugin->changeSettings(['post_types' => ['post', 'page']]);

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
});

it('schedules drafts created before Schedulely was enabled, up to the pool size', function (): void {
    $oldest = $this->draft('Already in the queue');
    $waiting = $this->draft('Still waiting');
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['pool_size' => 1, 'scheduling_mode' => 'sequential']);

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
    $this->assertDatabaseHas('contents', ['id' => $oldest->id, 'status' => 'scheduled']);
    $this->assertDatabaseHas('contents', ['id' => $waiting->id, 'status' => 'draft']);
});

it('switches the native schedule on and follows the selected interval', function (): void {
    $admin = $this->person('administrator');
    $plugin = enableSchedulely($this, $admin);
    $moment = now()->toImmutable();

    expect($plugin->runSchedules($moment))->toBe(0);

    $plugin->changeSettings(['auto_schedule' => true, 'auto_interval' => 'hour']);
    expect($plugin->runSchedules($moment))->toBe(1)
        ->and($plugin->runSchedules($moment->addMinutes(59)))->toBe(0)
        ->and($plugin->runSchedules($moment->addHour()))->toBe(1);

    $this->assertDatabaseHas('inbox_items', ['kind' => 'plugin-schedulely.run-finished', 'user_id' => $admin->id]);
});

it('fails permanently when the publishing time cannot be read', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['start_time' => 'dinner']);
    $draft = $this->draft('Waiting for a valid time');

    $job = $plugin->runJob('run', ['action' => 'run-now']);

    expect($job->state)->toBe(JobRun::FAILED)
        ->and($job->message)->toContain('publishing window');
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'draft']);
});

it('schedules a draft when a manager clicks the Run now action', function (): void {
    $admin = $this->person('administrator');
    enableSchedulely($this, $admin);
    $draft = $this->draft('Scheduled by an action');
    Auth::loginUsingId($admin->id);

    $this->post(route('plugins.actions.run', ['code' => 'schedulely', 'action' => 'run-now']))->assertRedirect();
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'scheduled']);
});

it('finishes with PHP ordering when the site AI task is unavailable', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['reorder_queue' => true, 'ordering_method' => 'ai', 'posts_per_day' => 1]);
    $this->draft('Best pizza in Texas');
    $this->draft('Best pizza in Ohio');

    $job = $plugin->runJob('run', ['action' => 'run-now']);

    expect($job->state)->toBe(JobRun::FINISHED)
        ->and($job->message)->toContain('Scheduled 2 of 2');
    $this->assertDatabaseHas('schedulely_runs', ['scheduled' => 2, 'ordered_by' => 'php']);
});
