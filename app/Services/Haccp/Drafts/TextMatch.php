<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Services\ProductCatalog;

/**
 * Compares product, stage and hazard names the way the portal search folds Arabic (hamza forms, ة/ه, ى/ي,
 * harakat), word by word with a light stem (a leading «ال», a plural «ات», a final «ه»): "التبريد السريع" and
 * "تبريد سريع" are the same stage.
 */
final class TextMatch
{
    /** Words that say nothing about a product or a stage. */
    private const array STOP_WORDS = ['و', 'في', 'من', 'مع', 'او', 'على', 'الى', 'عن', 'ذلك', 'and', 'or', 'of', 'the', 'with', 'for', 'in'];

    public static function fold(string $text): string
    {
        $folded = (new ProductCatalog)->normalize($text);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded));
    }

    /**
     * The stemmed words of a text.
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        $tokens = [];

        foreach (explode(' ', self::fold($text)) as $word) {
            if (mb_strlen($word) < 2 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            $tokens[] = self::stem($word);
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Shared words over all words (0 = nothing in common, 1 = the same words).
     */
    public static function similarity(string $first, string $second): float
    {
        $a = self::tokens($first);
        $b = self::tokens($second);

        if ($a === [] || $b === []) {
            return 0.0;
        }

        $shared = count(array_intersect($a, $b));

        return $shared / count(array_unique([...$a, ...$b]));
    }

    private static function stem(string $word): string
    {
        foreach (['وال', 'بال', 'لل', 'ال'] as $prefix) {
            if (mb_strlen($word) > mb_strlen($prefix) + 2 && str_starts_with($word, $prefix)) {
                $word = mb_substr($word, mb_strlen($prefix));

                break;
            }
        }

        if (mb_strlen($word) > 4 && str_ends_with($word, 'ات')) {
            return mb_substr($word, 0, -2);
        }

        if (mb_strlen($word) > 3 && str_ends_with($word, 'ه')) {
            return mb_substr($word, 0, -1);
        }

        return $word;
    }
}
