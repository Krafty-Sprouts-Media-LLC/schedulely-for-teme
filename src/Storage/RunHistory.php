<?php
/**
 * Persists completed Schedulely runs for the admin overview and log.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Storage;

use Illuminate\Database\ConnectionInterface;
use KraftySprouts\Schedulely\Engine\RunReport;
use KraftySprouts\Schedulely\Ordering\OrderResult;
use stdClass;
use Teme\Contracts\Admin\AreaPeriod;

/**
 * Owns access to the plugin's run history table.
 *
 * @since 0.1.0
 */
final readonly class RunHistory
{
    private const string TABLE = 'schedulely_runs';

    /** @since 0.1.0 */
    public function __construct(private ConnectionInterface $db) {}

    /** @since 0.1.0 */
    public function record(RunReport $report, int $startedAt, bool $manual, OrderResult $ordering): void
    {
        $this->db->table(self::TABLE)->insert([
            'started_at' => $startedAt,
            'manual' => $manual,
            'scheduled' => $report->scheduledCount,
            'failed' => $report->failedCount,
            'ordered_by' => $ordering->method,
            'ai_fallback' => $ordering->fallbackReason,
            'summary' => mb_substr($report->summary(), 0, 500),
        ]);
    }

    /**
     * Returns the latest completed run.
     *
     * @since 0.1.0
     */
    public function latest(): ?stdClass
    {
        return $this->db->table(self::TABLE)->orderByDesc('id')->first();
    }

    /**
     * Returns a page of completed runs, most recently recorded first.
     *
     * @return list<stdClass>
     *
     * @since 0.1.0
     */
    public function page(int $page, int $perPage): array
    {
        return array_values($this->db->table(self::TABLE)->orderByDesc('id')->forPage($page, $perPage)->get()->all());
    }

    /**
     * Returns the number of completed runs.
     *
     * @since 0.1.0
     */
    public function count(): int
    {
        return $this->db->table(self::TABLE)->count();
    }

    /**
     * Returns items scheduled by runs started in the interval, grouped by local hour, day,
     * week or month and keyed as Teme's chart labels are: a week by its Monday.
     *
     * @param  string  $unit  one of AreaPeriod's UNIT_ constants
     *
     * @return array<string, int>
     *
     * @since 0.1.0
     */
    public function totals(int $start, int $end, string $timezone, string $unit): array
    {
        [$part, $format] = match ($unit) {
            AreaPeriod::UNIT_HOUR => ['hour', 'YYYY-MM-DD HH24:00'],
            AreaPeriod::UNIT_WEEK => ['week', 'YYYY-MM-DD'],
            AreaPeriod::UNIT_MONTH => ['month', 'YYYY-MM'],
            default => ['day', 'YYYY-MM-DD'],
        };

        return $this->db->table(self::TABLE)
            ->where('started_at', '>=', $start)
            ->where('started_at', '<', $end)
            ->selectRaw('to_char(date_trunc(?, to_timestamp(started_at) AT TIME ZONE ?), ?) AS label, SUM(scheduled) AS total', [$part, $timezone, $format])
            ->groupBy('label')
            ->pluck('total', 'label')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Deletes selected history rows and returns whether anything was deleted.
     *
     * @param  list<int>  $ids
     *
     * @since 0.1.0
     */
    public function delete(array $ids): bool
    {
        return $this->db->table(self::TABLE)->whereIn('id', $ids)->delete() > 0;
    }
}
