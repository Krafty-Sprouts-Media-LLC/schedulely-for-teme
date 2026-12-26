<?php
/**
 * Schedulely's entry point: the class teme-plugin.json names, which Teme
 * builds with the doors the plugin was granted.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely;

use Illuminate\Support\Facades\DB;
use KraftySprouts\Schedulely\Admin\SchedulelyArea;
use KraftySprouts\Schedulely\Run\ContentQueue;
use KraftySprouts\Schedulely\Run\PreviewJob;
use KraftySprouts\Schedulely\Run\RunJob;
use KraftySprouts\Schedulely\Run\RunService;
use KraftySprouts\Schedulely\Status\StatusChecks;
use KraftySprouts\Schedulely\Storage\RunHistory;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use Random\Randomizer;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Status\ChecksStatus;

/**
 * Runs the scheduling engine as background jobs and raises status notices. Settings are read when a run starts,
 * never here, so a saved change counts on the next run.
 *
 * @since 0.1.0
 */
final class SchedulelyPlugin implements ChecksStatus, HasPluginArea, Plugin, PluginHasJobs
{
    /** @since 0.1.0 */
    public function __construct(
        private readonly SettingsReader $settings,
        private readonly ContentWriter $writer,
        private readonly ContentReader $reader,
        private readonly QueueCounter $counter,
        private readonly SiteAi $ai,
        private readonly SiteInfo $site,
        private readonly Notices $notices,
    ) {}

    /** @since 0.1.0 */
    public function register(Hooks $hooks): void {}

    /**
     * Returns the handlers for scheduling and previewing publish times.
     *
     * @return array{run: RunJob, preview: PreviewJob}
     *
     * @since 0.1.0
     */
    public function jobs(): array
    {
        $service = $this->service();

        return [
            'run' => new RunJob($service, $this->notices),
            'preview' => new PreviewJob($service, SiteCalendar::fromName($this->site->timeZone())),
        ];
    }

    /**
     * The notices Teme shows on every admin page.
     *
     * @since 0.1.0
     */
    public function statusChecks(): array
    {
        return (new StatusChecks($this->settings, $this->ai, static fn (): int => time(), $this->site->timeZone()))->statusChecks();
    }

    /**
     * Returns the Tools area for Schedulely.
     *
     * @since 0.1.0
     */
    public function pluginArea(): SchedulelyArea
    {
        return new SchedulelyArea(
            $this->queue(),
            new RunHistory(DB::connection()),
            $this->settings,
            SiteCalendar::fromName($this->site->timeZone()),
        );
    }

    private function queue(): ContentQueue
    {
        return new ContentQueue($this->reader, $this->counter);
    }

    private function service(): RunService
    {
        return new RunService($this->settings, $this->writer, $this->queue(), $this->ai, new RunHistory(DB::connection()), static fn (): int => time(), new Randomizer, $this->site->timeZone());
    }
}
