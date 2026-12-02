<?php
/**
 * Filename: RunJob.php
 * Author: Krafty Sprouts Media, LLC
 * Description: The "run" job: a manual or scheduled run, with progress on the Jobs screen.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use KraftySprouts\Schedulely\Support\Words;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Contracts\Notices\Notices;

/**
 * Replaces WordPress's batched "Schedule Now" AJAX loop: one background job, reporting
 * progress as it goes, that stops when the person cancels it.
 *
 * @since 0.1.0
 */
final readonly class RunJob implements JobHandler
{
    /** @since 0.1.0 */
    public function __construct(private RunService $service, private Notices $notices) {}

    /**
     * @since 0.1.0
     */
    public function handle(JobContext $context): void
    {
        $manual = ($context->payload()['action'] ?? null) === 'run-now';

        try {
            $report = $this->service->run(
                manual: $manual,
                personId: $context->personId(),
                progress: static function (int $done, int $total) use ($context): void {
                    $context->progress($done, $total, Words::say('Processed :done of :total items.', ['done' => $done, 'total' => $total]));
                },
            );
        } catch (JobFailed|ReadRefused $failure) {
            if (! $manual) {
                $this->notify('run_failed', Words::say('Schedulely could not run'), $failure->getMessage());
            }

            throw JobFailed::permanently($failure->getMessage());
        }

        $context->summary($report->summary());

        if (! $manual) {
            $this->notify('run_finished', Words::say('Schedulely finished'), $report->summary());
        }
    }

    private function notify(string $kind, string $subject, string $message): void
    {
        $this->notices->sendToAudience($kind, new NoticeMessage($subject, [mb_substr($message, 0, 500)]));
    }
}
