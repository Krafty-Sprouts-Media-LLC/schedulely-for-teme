<?php
/**
 * Runs Schedulely once: reads the settings, loads and orders the queue,
 * drives the engine and records what happened.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use Closure;
use KraftySprouts\Schedulely\Engine\ItemScheduler;
use KraftySprouts\Schedulely\Engine\RunReport;
use KraftySprouts\Schedulely\Engine\RunSettings;
use KraftySprouts\Schedulely\Engine\Scheduler;
use KraftySprouts\Schedulely\Engine\SlotPlanner;
use KraftySprouts\Schedulely\Ordering\AiOrderer;
use KraftySprouts\Schedulely\Ordering\OrderResult;
use KraftySprouts\Schedulely\Ordering\PhpOrderer;
use KraftySprouts\Schedulely\Ordering\QueueOrderer;
use KraftySprouts\Schedulely\Ordering\UsTimezones;
use KraftySprouts\Schedulely\Settings\Options;
use KraftySprouts\Schedulely\Storage\RunHistory;
use KraftySprouts\Schedulely\Support\Words;
use KraftySprouts\Schedulely\Time\PublishingWindow;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use Random\Randomizer;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Settings\SettingsReader;

/**
 * One run, start to finish. Everything it touches is passed in, so the whole path is
 * testable in isolation. Settings are read here, at the start of every run,
 * never in a constructor.
 *
 * @since 0.1.0
 */
final readonly class RunService
{
    private const int PREVIEW_LIMIT = 5;

    /**
     * @param  Closure(): int  $clock  Unix time
     *
     * @since 0.1.0
     */
    public function __construct(
        private SettingsReader $settings,
        private ContentWriter $writer,
        private ContentReader $reader,
        private SiteAi $ai,
        private RunHistory $history,
        private Closure $clock,
        private Randomizer $random,
        private string $timezone,
    ) {}

    /**
     * @param  bool  $manual  true when a person started it; only a manual run may reorder the queue
     * @param  string  $personId  the account Teme runs the job for
     * @param  (callable(int, int): void)|null  $progress  items done and total
     *
     * @since 0.1.0
     */
    public function run(bool $manual, string $personId, ?callable $progress = null): RunReport
    {
        return $this->schedule($manual, $personId, $progress, preview: false);
    }

    /**
     * Returns up to five proposed assignments in queue order, without writing anything.
     *
     * @since next
     */
    public function preview(string $personId): RunReport
    {
        return $this->schedule(false, $personId, null, preview: true);
    }

    /** @param  (callable(int, int): void)|null  $progress */
    private function schedule(bool $manual, string $personId, ?callable $progress, bool $preview): RunReport
    {
        $options = Options::read($this->settings, $this->timezone);
        $now = ($this->clock)();

        if ($options->start === null || $options->end === null) {
            throw JobFailed::permanently(Words::say('Check the publishing window: enter both times, for example 5:00 PM or 17:00.'));
        }

        $queue = new ContentQueue($this->reader);
        $items = [];
        $limit = $preview ? min(self::PREVIEW_LIMIT, $options->poolSize) : $options->poolSize;
        foreach ($queue->items($options->status, $options->types, $personId, $limit) as $queued) {
            $items[] = $queued->item;
        }

        $times = [];
        if ($items !== []) {
            foreach ($queue->items('scheduled', $options->types, $personId) as $scheduled) {
                if ($scheduled->scheduledFor !== null) {
                    $times[] = $scheduled->scheduledFor->getTimestamp();
                }
            }
        }

        $calendar = SiteCalendar::fromName($options->timezone);
        $window = new PublishingWindow($calendar, $options->start, $options->end);
        $planner = new SlotPlanner($window, $this->random, $options->safetyBufferSeconds, $options->minInterval * 60);
        $scheduler = new Scheduler(
            $window, $calendar, $planner,
            new RunSettings($options->quota, $options->mode, $options->activeDays, $options->safetyBufferSeconds),
            new ScheduledSlots($times),
            $preview ? $this->previewWriter() : new WriterItemScheduler($this->writer),
            $personId,
        );

        $ordered = $preview ? new OrderResult($items, false) : $this->orderer($options, $personId)->order($items, $manual);
        $groups = $options->timezoneOrdering && $ordered->reordered ? $this->groups($ordered->items) : null;

        $report = $scheduler->run($ordered->items, $now, $progress, $options->batchSize, $groups);

        if (! $preview) {
            $this->history->record($report, $now, $manual, $ordered);
        }

        return $report;
    }

    private function previewWriter(): ItemScheduler
    {
        return new class implements ItemScheduler
        {
            public function schedule(ItemRef $item, int $at, string $actingPerson): ?string
            {
                return null;
            }
        };
    }

    private function orderer(Options $options, string $personId): QueueOrderer
    {
        return new QueueOrderer(
            $options->reorder, $options->method, $options->shuffle, new PhpOrderer($options->spread),
            new AiOrderer($this->ai, $personId), $this->random,
        );
    }

    /**
     * @param  list<ItemRef>  $items
     *
     * @return array<string, string>
     */
    private function groups(array $items): array
    {
        $groups = [];

        foreach ($items as $item) {
            $groups[$item->id] = UsTimezones::classify($item->title);
        }

        return $groups;
    }
}
