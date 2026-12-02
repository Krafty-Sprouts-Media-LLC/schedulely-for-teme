<?php
/**
 * Filename: QueueOrderer.php
 * Author: Krafty Sprouts Media, LLC
 * Description: Decides how the queue is ordered before times are given out.
 *
 * @package KraftySprouts\Schedulely
 *
 * @since   0.1.0
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Ordering;

use Random\Randomizer;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Content\ItemRef;

/**
 * Reorders with PHP or AI when asked to and allowed to (a person's manual run, never an
 * automatic one), falls back to PHP when AI fails, and otherwise shuffles or leaves the
 * oldest-first order alone.
 *
 * @since 0.1.0
 */
final readonly class QueueOrderer
{
    /**
     * @param  bool  $enabled  the "reorder the queue" setting
     * @param  bool  $shuffle  the "shuffle" setting, used when no reordering happens
     *
     * @since 0.1.0
     */
    public function __construct(
        private bool $enabled,
        private OrderingMethod $method,
        private bool $shuffle,
        private PhpOrderer $php,
        private AiOrderer $ai,
        private Randomizer $random,
    ) {}

    /**
     * @param  list<ItemRef>  $items  oldest first
     * @param  bool  $allowReorder  true for a manual run
     *
     * @since 0.1.0
     */
    public function order(array $items, bool $allowReorder): OrderResult
    {
        $items = array_values($items);

        if (count($items) < 2) {
            return new OrderResult($items, false);
        }

        if ($allowReorder && $this->enabled) {
            return $this->method === OrderingMethod::Ai ? $this->viaAi($items) : new OrderResult($this->php->order($items), true, 'php');
        }

        return new OrderResult($this->shuffle ? $this->random->shuffleArray($items) : $items, false);
    }

    /**
     * @param  list<ItemRef>  $items
     */
    private function viaAi(array $items): OrderResult
    {
        try {
            return new OrderResult($this->ai->reorder($items), true, 'ai');
        } catch (AiRefused $refusal) {
            return new OrderResult($this->php->order($items), true, 'php', $refusal->reason);
        }
    }
}
