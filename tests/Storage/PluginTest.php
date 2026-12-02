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
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

it('enables Schedulely and runs its scheduling job on Teme 1.9.1', function (): void {
    $admin = $this->person('administrator');
    $plugin = $this->plugin(dirname(__DIR__, 2))->enable($admin);

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
});

it('accepts multiple content types from the site picker', function (): void {
    $plugin = $this->plugin(dirname(__DIR__, 2))->enable();

    $plugin->changeSettings(['post_types' => ['post', 'page']]);

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
});

it('schedules drafts created before Schedulely was enabled, up to the pool size', function (): void {
    $oldest = $this->draft('Already in the queue');
    $waiting = $this->draft('Still waiting');
    $plugin = $this->plugin(dirname(__DIR__, 2))->enable();
    $plugin->changeSettings(['pool_size' => 1, 'scheduling_mode' => 'sequential']);

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
    $this->assertDatabaseHas('contents', ['id' => $oldest->id, 'status' => 'scheduled']);
    $this->assertDatabaseHas('contents', ['id' => $waiting->id, 'status' => 'draft']);
});

it('switches the native schedule on and follows the selected interval', function (): void {
    $plugin = $this->plugin(dirname(__DIR__, 2))->enable();
    $moment = now()->toImmutable();

    expect($plugin->runSchedules($moment))->toBe(0);

    $plugin->changeSettings(['auto_schedule' => true, 'auto_interval' => 'hour']);
    expect($plugin->runSchedules($moment))->toBe(1)
        ->and($plugin->runSchedules($moment->addMinutes(59)))->toBe(0)
        ->and($plugin->runSchedules($moment->addHour()))->toBe(1);
});

it('schedules a draft when a manager clicks the Run now action', function (): void {
    $admin = $this->person('administrator');
    $this->plugin(dirname(__DIR__, 2))->enable($admin);
    $draft = $this->draft('Scheduled by an action');
    Auth::loginUsingId($admin->id);

    $this->post(route('plugins.actions.run', ['code' => 'schedulely', 'action' => 'run-now']))->assertRedirect();
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'scheduled']);
});
