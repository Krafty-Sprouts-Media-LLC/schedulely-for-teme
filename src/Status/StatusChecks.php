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
use KraftySprouts\Schedulely\Ordering\OrderingMethod;
use KraftySprouts\Schedulely\Settings\Defaults;
use KraftySprouts\Schedulely\Settings\Options;
use KraftySprouts\Schedulely\Support\Words;
use KraftySprouts\Schedulely\Time\SiteCalendar;
use Teme\Contracts\Settings\SecretReader;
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
        private SecretReader $secrets,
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
            new NoticeCheck($this->aiKey(...)),
        ];
    }

    private function capacity(): ?StatusNotice
    {
        $options = Options::read($this->settings, $this->timezone);
        $calendar = SiteCalendar::fromName($options->timezone);
        $report = (new Capacity($calendar, $options->mode))->calculate(
            $options->start, $options->end, $options->minInterval, $options->quota, $calendar->today(($this->clock)()),
        );

        if (! $report->valid || $report->meetsQuota) {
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

        if ($options->timezoneOrdering && $options->mode !== SchedulingMode::Random) {
            return new StatusNotice('info', Words::say('Schedulely: US timezone-aware ordering only works in Random mode.'), true);
        }

        return null;
    }

    private function aiKey(): ?StatusNotice
    {
        $options = Options::read($this->settings, $this->timezone);

        if (! $options->reorder || $options->method !== OrderingMethod::Ai) {
            return null;
        }

        $key = $this->secrets->secret(Defaults::GROUP, 'ai_api_key');

        if ($key !== null && trim($key) !== '') {
            return null;
        }

        return new StatusNotice('warning', Words::say('Schedulely: AI ordering is chosen but no AI service key is saved, so PHP ordering is used.'), true);
    }
}
