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
    public function record(RunReport $report, int $startedAt, bool $manual, string $method): void
    {
        $this->db->table(self::TABLE)->insert([
            'started_at' => $startedAt,
            'manual' => $manual,
            'scheduled' => $report->scheduledCount,
            'queued' => $report->queueTotal,
            'failed' => $report->failedCount,
            'ordered_by' => $method,
            'summary' => mb_substr($report->summary(), 0, 500),
        ]);
    }
}
