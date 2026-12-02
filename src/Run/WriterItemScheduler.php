<?php
/**
 * Filename: WriterItemScheduler.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Schedules an item through Teme's ContentWriter.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use DateTimeImmutable;
use KraftySprouts\Schedulely\Engine\ItemScheduler;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\WriteRefused;

/**
 * The scheduler's only way to write. A refused write is an answer, not a crash: it
 * comes back as a sentence and the item stays queued.
 *
 * @since 0.1.0
 */
final readonly class WriterItemScheduler implements ItemScheduler
{
    /** @since 0.1.0 */
    public function __construct(private ContentWriter $writer) {}

    /**
     * @since 0.1.0
     */
    public function schedule(ItemRef $item, int $at, string $actingPerson): ?string
    {
        try {
            $this->writer->schedule($item, new DateTimeImmutable('@'.$at), $actingPerson);
        } catch (WriteRefused $refused) {
            return $refused->getMessage();
        }

        return null;
    }
}
