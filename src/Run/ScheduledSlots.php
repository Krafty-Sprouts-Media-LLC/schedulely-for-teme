<?php
/**
 * The publish times already booked when a scheduling run starts.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since next
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Run;

use KraftySprouts\Schedulely\Engine\SlotLedger;

/**
 * Answers the engine's slot queries from one in-memory snapshot of Teme's queue.
 *
 * @since next
 */
final readonly class ScheduledSlots implements SlotLedger
{
    /**
     * @param  list<int>  $times  Unix timestamps
     *
     * @since next
     */
    public function __construct(private array $times) {}

    /** @since next */
    public function latest(): ?int
    {
        return $this->times === [] ? null : max($this->times);
    }

    /** @return list<int> */
    public function between(int $from, int $to): array
    {
        return array_values(array_filter($this->times, static fn (int $time): bool => $time >= $from && $time <= $to));
    }
}
