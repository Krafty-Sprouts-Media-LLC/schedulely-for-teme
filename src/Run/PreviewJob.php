<?php
/**
 * Shows possible publish times in Tools > Jobs without scheduling anything.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use KraftySprouts\Schedulely\Engine\ScheduledItem;
use KraftySprouts\Schedulely\Support\Words;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

/**
 * Assigns times in memory and reports the proposal only to the starter.
 *
 * @since 0.1.0
 */
final readonly class PreviewJob implements JobHandler
{
    /** @since 0.1.0 */
    public function __construct(private RunService $service, private SiteCalendar $calendar) {}

    /** @since 0.1.0 */
    public function handle(JobContext $context): void
    {
        $context->progress(0, 0, Words::say('Looking for available publish times.'));

        try {
            $preview = $this->service->preview($context->personId());
        } catch (ReadRefused $failure) {
            throw JobFailed::permanently($failure->getMessage());
        }

        if ($preview->queueTotal === 0) {
            $context->summary($preview->message);

            return;
        }

        $times = array_map(fn (ScheduledItem $item): string => $this->calendar->format('Y-m-d H:i', $item->at), $preview->scheduled);
        $context->summary($times === []
            ? Words::say('No publish times could be assigned in this preview.')
            : Words::say('Previewed publish times (:zone): :times. No slots were reserved.', [
                'zone' => $this->calendar->timezone()->getName(),
                'times' => implode('; ', $times),
            ]));
    }
}
