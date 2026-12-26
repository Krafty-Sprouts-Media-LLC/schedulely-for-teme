<?php
/**
 * Exercises Schedulely's real install and job entry point on Teme.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Contracts\Settings\SettingsReader;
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

/** @param  array<string, mixed>  $values  put in the database as an older version left them */
function storeSchedulelySettings(array $values): void
{
    DB::table('settings')->updateOrInsert(['group_key' => 'plugin.schedulely'], ['overrides' => json_encode($values)]);
    Cache::flush();
    app()->forgetScopedInstances();
}

it('enables Schedulely and runs its scheduling job on Teme', function (): void {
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

it('fails permanently when a stored publishing time cannot be read', function (): void {
    $plugin = enableSchedulely($this);
    storeSchedulelySettings(['start_time' => 'dinner']);
    $draft = $this->draft('Waiting for a valid time');

    $job = $plugin->runJob('run', ['action' => 'run-now']);

    expect($job->state)->toBe(JobRun::FAILED)
        ->and($job->message)->toContain('publishing window');
    $this->assertDatabaseHas('contents', ['id' => $draft->id, 'status' => 'draft']);
});

it('still reads a window saved as text before the time picker', function (): void {
    $plugin = enableSchedulely($this);
    storeSchedulelySettings(['start_time' => '1:00 AM', 'end_time' => '2:00 AM', 'scheduling_mode' => 'sequential']);
    $draft = $this->draft('Placed in the saved window');

    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
    $at = new DateTimeImmutable((string) DB::table('contents')->where('id', $draft->id)->value('scheduled_for'));
    $zone = new DateTimeZone(app(SettingsReader::class)->string('general', 'timezone'));
    expect($at->setTimezone($zone)->format('H'))->toBe('01');
});

it('takes times from the picker and refuses anything else', function (): void {
    $plugin = enableSchedulely($this);
    $plugin->changeSettings(['start_time' => '09:00', 'end_time' => '17:30', 'auto_interval' => 'twelve-hours']);

    expect(fn () => $plugin->changeSettings(['start_time' => 'dinner']))->toThrow(AssertionFailedError::class)
        ->and(fn () => $plugin->changeSettings(['start_time' => '']))->toThrow(AssertionFailedError::class);
});

it('never schedules what a visitor sent in', function (): void {
    $admin = $this->person('administrator');
    $plugin = enableSchedulely($this, $admin);
    $plugin->changeSettings(['post_status' => 'review']);
    $sent = $this->draft('Sent by a visitor');
    $ours = $this->draft('Written by the team');
    DB::table('contents')->whereIn('id', [$sent->id, $ours->id])->update(['status' => 'review']);
    DB::table('contents')->where('id', $sent->id)->update(['submitted_via' => 'some-form']);

    Auth::loginUsingId($admin->id);
    expect($plugin->area()->figures('overview', 'summary')['queued']['value'])->toBe(1);
    Auth::logout();

    expect($plugin->runJob('run', ['action' => 'run-now'])->message)->toContain('Scheduled 1 of 1');
    $this->assertDatabaseHas('contents', ['id' => $sent->id, 'status' => 'review']);
    $this->assertDatabaseHas('contents', ['id' => $ours->id, 'status' => 'scheduled']);
});

it('counts the whole schedule and lists the next to publish first', function (): void {
    $admin = $this->person('administrator');
    $plugin = enableSchedulely($this, $admin);
    Auth::loginUsingId($admin->id);
    $soonLast = [];
    foreach (range(1, 60) as $i) {
        $soonLast[] = $this->draft("Item {$i}")->id;
    }
    // The oldest item publishes last, so the order can't be the queue's own.
    foreach ($soonLast as $i => $id) {
        DB::table('contents')->where('id', $id)->update(['status' => 'scheduled', 'scheduled_for' => now()->addDays(60 - $i)]);
    }
    $this->draft('Waiting');

    $figures = $plugin->area()->figures('overview', 'summary');
    expect($figures['scheduled-ahead']['value'])->toBe(60)
        ->and($figures['queued']['value'])->toBe(1)
        ->and($figures['furthest']['value'])->toBe(now()->addDays(60)->setTimezone(app(SettingsReader::class)->string('general', 'timezone'))->format('Y-m-d'));

    $first = $plugin->area()->rows('upcoming');
    $last = $plugin->area()->rows('upcoming', page: 3);
    expect(json_encode($first))->toContain($soonLast[59])->not->toContain($soonLast[0])
        ->and(json_encode($last))->toContain($soonLast[0])->not->toContain($soonLast[59]);
});

it('labels the chart by the unit of the chosen period', function (string $period, string $label, int $bars): void {
    $admin = $this->person('administrator');
    $plugin = enableSchedulely($this, $admin);
    $this->draft('Counted');
    expect($plugin->runJob('run')->state)->toBe(JobRun::FINISHED);
    Auth::loginUsingId($admin->id);

    $this->get(route('plugins.area.show', ['code' => 'schedulely', 'period' => $period]))
        ->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps(['block_activity'], fn (AssertableInertia $reload) => $reload
            ->where('block_activity.labels', fn ($labels): bool => count($labels) >= $bars && preg_match($label, (string) $labels[0]) === 1)
            ->where('block_activity.series', fn ($series): bool => str_contains(json_encode($series), '1'))));
})->with([
    ['today', '/^\d{4}-\d\d-\d\d \d\d:00$/', 23],
    ['last_30_days', '/^\d{4}-\d\d-\d\d$/', 30],
    ['last_12_months', '/^\d{4}-\d\d$/', 12],
]);

it('offers no Add button where nothing can be added', function (): void {
    $admin = $this->person('administrator');
    enableSchedulely($this, $admin);
    Auth::loginUsingId($admin->id);

    foreach (['waiting', 'upcoming', 'run'] as $record) {
        $this->get(route('plugins.area.new', ['code' => 'schedulely', 'record' => $record]))->assertNotFound();
    }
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
    Exceptions::fake();

    $this->get(route('plugins.area.show', ['code' => 'schedulely', 'page' => 'queue']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(['block_waiting', 'block_upcoming'], fn (AssertableInertia $reload) => $reload
                ->where('block_waiting.rows.0.id', $waiting->id)
                ->where('block_upcoming.rows.0.id', $scheduled->id)));

    // Teme reports an answer it had to correct, such as a cell for a column not declared.
    Exceptions::assertNothingReported();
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
