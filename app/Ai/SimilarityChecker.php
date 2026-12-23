<?php

namespace App\Ai;

/**
 * Plagiarism check inside the LMS (no AI, no outside service): how much of a text also appears,
 * word for word, in other students' answers to the same assignment or question.
 *
 * Uses overlapping 5-word sequences: the share of this answer's sequences found in another answer.
 * Short answers (under 15 words) aren't checked: there's too little text to judge.
 */
class SimilarityChecker
{
    private const N = 5;
    private const MIN_WORDS = 15;

    /** Normalised word list. */
    public static function words(?string $text): array
    {
        $text = mb_strtolower(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5));
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);

        return preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function shingles(array $words): array
    {
        $out = [];
        for ($i = 0, $n = count($words) - self::N; $i <= $n; $i++) {
            $out[implode(' ', array_slice($words, $i, self::N))] = true;
        }

        return $out;
    }

    public static function checkable(?string $text): bool
    {
        return count(self::words($text)) >= self::MIN_WORDS;
    }

    /**
     * Closest match among other answers.
     *
     * @param  iterable<array{text: ?string, label: string, url?: ?string}>  $others
     * @return array{percent: int, label: ?string, url: ?string, compared: int}|null  null when the text is too short
     */
    public static function bestMatch(?string $text, iterable $others): ?array
    {
        $mine = self::shingles(self::words($text));
        if (count(self::words($text)) < self::MIN_WORDS || ! $mine) {
            return null;
        }

        $best = ['percent' => 0, 'label' => null, 'url' => null, 'compared' => 0];
        foreach ($others as $other) {
            $theirs = self::shingles(self::words($other['text'] ?? ''));
            if (! $theirs) {
                continue;
            }
            $best['compared']++;
            $percent = (int) round(count(array_intersect_key($mine, $theirs)) / count($mine) * 100);
            if ($percent > $best['percent']) {
                $best = ['percent' => $percent, 'label' => $other['label'], 'url' => $other['url'] ?? null, 'compared' => $best['compared']];
            }
        }

        return $best;
    }
}
