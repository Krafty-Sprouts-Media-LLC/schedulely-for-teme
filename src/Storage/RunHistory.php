<?php
/**
 * Persists completed Schedulely runs for the admin overview and log.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Storage;

use Illuminate\Database\ConnectionInterface;
use KraftySprouts\Schedulely\Engine\RunReport;
use KraftySprouts\Schedulely\Ordering\OrderResult;
use stdClass;

/**
 * Owns access to the plugin's run history table.
 *
 * @since next
 */
final readonly class RunHistory
{
    private const string TABLE = 'schedulely_runs';

    /** @since next */
    public function __construct(private ConnectionInterface $db) {}

    /** @since next */
    public function record(RunReport $report, int $startedAt, bool $manual, OrderResult $ordering): void
    {
        $this->db->table(self::TABLE)->insert([
            'started_at' => $startedAt,
            'manual' => $manual,
            'scheduled' => $report->scheduledCount,
            'queued' => $report->queueTotal,
            'failed' => $report->failedCount,
            'ordered_by' => $ordering->method,
            'ai_fallback' => $ordering->fallbackReason,
            'summary' => mb_substr($report->summary(), 0, 500),
        ]);
    }

    /**
     * Returns the latest completed run.
     *
     * @since next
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
     * @since next
     */
    public function page(int $page, int $perPage): array
    {
        return array_values($this->db->table(self::TABLE)->orderByDesc('id')->forPage($page, $perPage)->get()->all());
    }

    /**
     * Returns the number of completed runs.
     *
     * @since next
     */
    public function count(): int
    {
        return $this->db->table(self::TABLE)->count();
    }

    /**
     * Returns items scheduled by runs started in the interval, grouped by local day.
     *
     * @return array<string, int>
     *
     * @since next
     */
    public function totalsByDay(int $start, int $end, string $timezone): array
    {
        return $this->db->table(self::TABLE)
            ->where('started_at', '>=', $start)
            ->where('started_at', '<', $end)
            ->selectRaw('CAST(to_timestamp(started_at) AT TIME ZONE ? AS date) AS day, SUM(scheduled) AS total', [$timezone])
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Deletes selected history rows and returns whether anything was deleted.
     *
     * @param  list<int>  $ids
     *
     * @since next
     */
    public function delete(array $ids): bool
    {
        return $this->db->table(self::TABLE)->whereIn('id', $ids)->delete() > 0;
    }
}
