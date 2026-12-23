<?php
/**
 * Finds the series an item belongs to by removing the US state from
 * its slug.
 *
 * @package krafty-sprouts/schedulely
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace KraftySprouts\Schedulely\Ordering;

use Illuminate\Support\Str;

/**
 * "best-pizza-in-texas" and "best-pizza-in-ohio" share the stem "best pizza in".
 * Teme tells a plugin an item's title, not its slug, so the slug is made from the
 * title, which is what WordPress does for a draft that has no slug yet.
 *
 * @since 0.1.0
 */
final class SeriesStem
{
    /**
     * The stem of a title (or of a slug, when one is given).
     *
     * @since 0.1.0
     */
    public static function of(string $title, string $slug = ''): string
    {
        $slug = $slug !== '' ? strtolower($slug) : self::slugify($title);
        $hay = ' '.trim((string) preg_replace('/[^a-z]+/', ' ', $slug)).' ';

        foreach (UsStates::longestFirst() as $state) {
            $hay = str_replace(' '.$state.' ', ' ', $hay);
        }

        $stem = trim((string) preg_replace('/\s+/', ' ', $hay));

        return $stem === '' ? $slug : $stem;
    }

    /**
     * A URL-style slug for a title: lower-case letters and digits joined by hyphens.
     * A title in a script with no Latin spelling keeps its own letters, so two such
     * titles are never taken for one series.
     *
     * @since 0.1.0
     */
    public static function slugify(string $title): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(Str::ascii($title))), '-');

        return preg_match('/[a-z]/', $slug) === 1
            ? $slug
            : trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($title)), '-');
    }
}
