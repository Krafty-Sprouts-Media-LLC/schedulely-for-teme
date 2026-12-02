<?php
/**
 * Filename: StatusChecks.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Configuration warnings Schedulely raises on Teme?s admin pages.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Status;

use Closure;
use KraftySprouts\Schedulely\Engine\Capacity;
use KraftySprouts\Schedulely\Engine\SchedulingMode;
use KraftySprouts\Schedulely\Ordering\AiOrderer;
use KraftySprouts\Schedulely\Ordering\OrderingMethod;
use KraftySprouts\Schedulely\Settings\Options;
use KraftySprouts\Schedulely\Support\Words;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Status\ChecksStatus;
use Teme\Contracts\Status\StatusNotice;

/**
 * Reports schedule and ordering configuration problems. Teme asks on every page.
 *
 * @since 0.1.0
 */
final readonly class StatusChecks implements ChecksStatus
{
    /**
     * @param  Closure(): int  $clock
     *
     * @since 0.1.0
     */
    public function __construct(
        private SettingsReader $settings,
        private SiteAi $ai,
        private Closure $clock,
        private string $timezone,
    ) {}

    /**
     * @return list<NoticeCheck>
     *
     * @since 0.1.0
     */
    public function statusChecks(): array
    {
        return [
            new NoticeCheck($this->capacity(...)),
            new NoticeCheck($this->timezoneMode(...)),
            new NoticeCheck($this->aiStanding(...)),
        ];
    }

    private function capacity(): ?StatusNotice
    {
        $options = Options::read($this->settings, $this->timezone);
        $calendar = SiteCalendar::fromName($options->timezone);
        $report = (new Capacity($calendar, $options->mode))->calculate(
            $options->start, $options->end, $options->minInterval, $options->quota, $calendar->today(($this->clock)()),
        );

        if (! $report->valid) {
            return new StatusNotice('warning', Words::say('Schedulely: check the publishing window. Enter both times, for example 5:00 PM or 17:00.'), true);
        }

        if ($report->meetsQuota) {
            return null;
        }

        $fix = $report->suggestions[0]->message ?? '';

        return new StatusNotice('warning', Words::say('Schedulely: the window holds about :capacity posts a day, but the quota is :quota. :fix', [
            'capacity' => $report->capacity, 'quota' => $report->desiredQuota, 'fix' => $fix,
        ]), true);
    }

    private function timezoneMode(): ?StatusNotice
    {
        $options = Options::read($this->settings, $this->timezone);

        if ($options->reorder && $options->timezoneOrdering && $options->mode !== SchedulingMode::Random) {
            return new StatusNotice('warning', Words::say('Schedulely: US timezone-aware ordering only works in Random mode.'), true);
        }

        return null;
    }

    private function aiStanding(): ?StatusNotice
    {
        $options = Options::read($this->settings, $this->timezone);

        if (! $options->reorder || $options->method !== OrderingMethod::Ai) {
            return null;
        }

        $standing = $this->ai->standing(AiOrderer::TASK);

        return $standing->available ? null : new StatusNotice('warning', $standing->sentence, true);
    }
}
