<?php
/**
 * Orders related drafts through Teme's structured AI task.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since 0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Ordering;

use KraftySprouts\Schedulely\Support\Words;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteAi;
use Teme\Contracts\Content\ItemRef;

/**
 * Sends numbered slugs derived from titles, and turns the result back into the same item references.
 *
 * @since 0.1.0
 */
final readonly class AiOrderer
{
    public const string TASK = 'order-queue';

    /** What the manifest lets one answer hold, and the most Teme takes. */
    private const int MAX_OUTPUT_TOKENS = 64_000;

    /** Room for the JSON around the numbers, whatever the queue's size. */
    private const int BASE_OUTPUT_TOKENS = 2_000;

    /** Several times what a number and its separator take, so a valid answer is never cut short. */
    private const int TOKENS_PER_ITEM = 12;

    private const array SCHEMA = [
        'type' => 'object',
        'properties' => ['ordered_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
        'required' => ['ordered_ids'],
        'additionalProperties' => false,
    ];

    /** The system prompt: English only, not translated, for the model's sake. */
    private const string SYSTEM = 'You reorder posts for publication. Each line is: number TAB slug. '
        .'The slug is the URL keyword; posts in the same series share an almost identical slug with only a word or two differing. '
        .'Detect posts that belong to the same series or template. Your goal is to maximize variety in the sequence. '
        .'Do not place similar or same-series posts close together. Maintain a minimum spacing of at least 3 to 5 other posts '
        .'between similar slugs whenever the mix allows. If perfect spacing is not possible, distribute similar posts as evenly as you can across the entire list. '
        .'Prioritize diversity of topics over original order. Return a JSON object with a single key "ordered_ids" whose value is an array of integers. '
        .'It MUST list every input number exactly once: same length as the input list, no duplicates, no made-up numbers, no omissions. '
        .'Never repeat a number you have already emitted. As soon as every number has appeared once, close the array and stop. '
        .'Example: for the 4 input lines "1 cats-in-texas", "2 dogs-in-ohio", "3 cats-in-ohio", "4 dogs-in-texas", a complete valid response is exactly {"ordered_ids":[1,2,3,4]}. '
        .'Output only valid JSON, no markdown fences, no commentary.';

    /** @since 0.1.0 */
    public function __construct(private SiteAi $ai, private string $personId) {}

    /**
     * Returns the same items in the model's order, appending any it omitted.
     *
     * @param  list<ItemRef>  $items
     *
     * @return list<ItemRef>
     *
     * @throws AiRefused when the task can't produce a usable answer
     *
     * @since 0.1.0
     */
    public function reorder(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $numbered = [];
        $lines = [];
        foreach ($items as $index => $item) {
            $number = $index + 1;
            $numbered[$number] = $item;
            $lines[] = $number."\t".SeriesStem::slugify($item->title);
        }

        $answer = $this->ai->ask(new AiAsk(
            self::TASK,
            self::SYSTEM,
            ['items' => implode("\n", $lines)],
            self::SCHEMA,
            min(self::MAX_OUTPUT_TOKENS, self::BASE_OUTPUT_TOKENS + count($items) * self::TOKENS_PER_ITEM),
            timeoutSeconds: AiAsk::MOST_LONG_SECONDS,
        ), $this->personId);

        $numbers = $answer->data['ordered_ids'] ?? [];
        $ordered = [];
        foreach (is_array($numbers) ? $numbers : [] as $number) {
            if (is_int($number) && isset($numbered[$number])) {
                $ordered[] = $numbered[$number];
                unset($numbered[$number]);
            }
        }

        if ($ordered === []) {
            throw new AiRefused('invalid-output', Words::say('The AI order contained no usable item numbers.'));
        }

        return array_merge($ordered, array_values($numbered));
    }
}
