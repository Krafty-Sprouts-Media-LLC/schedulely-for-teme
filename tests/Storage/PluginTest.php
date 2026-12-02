<?php
/**
 * Exercises Schedulely's real install and job entry point on Teme.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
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

it('opens the Schedulely area for an editor and displays the live queue and upcoming rows', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['pool_size' => 1, 'shuffle_queue' => false]);
    $scheduled = $this->draft('Scheduled item');
    $waiting = $this->draft('Waiting item');
    expect($plugin->runJob('run', ['action' => 'run-now'])->state)->toBe(JobRun::FINISHED);

    Auth::loginUsingId($this->person('editor')->id);

    $this->get(route('plugins.area.show', ['code' => 'schedulely', 'page' => 'queue']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parent.title', 'Tools')
            ->loadDeferredProps(['block_waiting', 'block_upcoming'], fn (AssertableInertia $reload) => $reload
                ->where('block_waiting.rows.0.id', $waiting->id)
                ->where('block_upcoming.rows.0.id', $scheduled->id)));
});

it('does not open the Schedulely area for an author', function (): void {
    enableSchedulely($this);
    Auth::loginUsingId($this->person('author')->id);

    $this->get(route('plugins.area.show', ['code' => 'schedulely']))->assertForbidden();
});

it('lets an editor run Schedulely from Overview and manage the completed-run log', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['scheduling_mode' => 'sequential', 'posts_per_day' => 1]);
    $draft = $this->draft('Waiting for the editor');
    $editor = $this->person('editor');
    $author = $this->person('author');
    Auth::loginUsingId($editor->id);

    $overview = route('plugins.area.show', ['code' => 'schedulely']);
    $this->from($overview)->post(route('plugins.area.action', ['code' => 'schedulely', 'action' => 'run-now']))
        ->assertRedirect($overview);
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'scheduled']);

    $this->get($overview)->assertInertia(fn (AssertableInertia $page) => $page
        ->loadDeferredProps(['block_summary', 'block_activity', 'counts'], fn (AssertableInertia $reload) => $reload
            ->where('block_summary.items.0.value', 0)
            ->where('block_summary.items.1.value', 1)
            ->where('block_summary.items.5.value', 1)
            ->where('block_activity.failed', null)
            ->where('counts.log', 1)));

    $runId = (string) DB::table('schedulely_runs')->value('id');
    $this->get(route('plugins.area.show', ['code' => 'schedulely', 'page' => 'log']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps('block_runs', fn (AssertableInertia $reload) => $reload
                ->where('block_runs.rows.0.id', $runId)
                ->where('block_runs.rows.0.cells.trigger.value', 'Run now')));

    $delete = route('plugins.area.act', ['code' => 'schedulely', 'record' => 'run']);
    $input = ['action' => 'delete', 'ids' => [$runId], 'confirmed' => true];
    Auth::loginUsingId($author->id);
    $this->post($delete, $input)->assertForbidden();
    $this->assertDatabaseHas('schedulely_runs', ['id' => $runId]);

    Auth::loginUsingId($editor->id);
    $this->post($delete, $input)->assertRedirect();
    $this->assertDatabaseMissing('schedulely_runs', ['id' => $runId]);
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'scheduled']);
});

it('keeps ordering settings hidden and unvalidated when the reorder switch is off', function (): void {
    $plugin = enableSchedulely($this);

    $plugin->changeSettings(['reorder_queue' => false, 'php_spread' => 'invalid-while-hidden']);
    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
});

it('previews publish times without scheduling items or recording a run', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['scheduling_mode' => 'sequential']);
    $draft = $this->draft('Still a draft after preview');

    $job = $plugin->runJob('preview', ['action' => 'preview']);

    expect($job->state)->toBe(JobRun::FINISHED)
        ->and($job->message)->toMatch('/Previewed publish times.*\d{4}-\d{2}-\d{2} \d{2}:\d{2}/');
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'draft', 'scheduled_for' => null]);
    $this->assertDatabaseCount('schedulely_runs', 0);
});
