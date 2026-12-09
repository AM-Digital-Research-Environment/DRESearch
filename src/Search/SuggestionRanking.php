<?php

declare(strict_types=1);

namespace DRESearch\Search;

/**
 * Orders the groups of the federated autocomplete by how well their best hit
 * matches, and drops partial matches when some corpus matched every word.
 *
 * Each corpus is searched on its own, so the scores never meet: the dropdown
 * used to list the corpora in their configured order whatever they found. And
 * Typesense drops query words from a search that matches nothing in full
 * (`drop_tokens_threshold`, default 1), so a corpus with no exact match still
 * fills its group with hits on one word. A pasted title that only Publications
 * held came fourth, under three groups of one-word matches.
 *
 * The signal is the hit's `text_match_info`: `tokens_matched` (how many query
 * words matched) ranks the groups, and `num_tokens_dropped` of 0 marks a hit
 * that matched them all. Both are counted by Typesense's own tokenizer, so the
 * same query compares across collections. Groups whose best hits match equally
 * keep their configured order, which is what a short query (every corpus
 * matching its one word) keeps seeing. A result without `text_match_info`
 * leaves the whole response as it was: no signal is better than a guess.
 */
final class SuggestionRanking
{
    /**
     * @param array<int,array<string,mixed>> $results Typesense results, keyed by the
     *        position of their profile; results without hits are already left out
     * @return array<int,array<string,mixed>> the same keys, best match first, each
     *         result's `hits` cut to the full matches when any corpus has one
     */
    public static function rank(array $results): array
    {
        $best = [];
        $anyFull = false;
        foreach ($results as $i => $result) {
            $best[$i] = 0;
            foreach (self::hits($result) as $hit) {
                $info = $hit['text_match_info'] ?? null;
                if (!is_array($info) || !isset($info['tokens_matched'], $info['num_tokens_dropped'])) {
                    return $results;
                }
                $best[$i] = max($best[$i], (int) $info['tokens_matched']);
                $anyFull = $anyFull || self::isFull($hit);
            }
        }

        if ($anyFull) {
            foreach ($results as $i => $result) {
                $full = array_values(array_filter(self::hits($result), self::isFull(...)));
                if ($full === []) {
                    unset($results[$i], $best[$i]);
                    continue;
                }
                $results[$i]['hits'] = $full;
            }
        }

        // A stable sort on the best hit alone: equal groups keep their order.
        $order = array_keys($results);
        usort($order, static fn(int $a, int $b): int => [$best[$b], $a] <=> [$best[$a], $b]);
        $ranked = [];
        foreach ($order as $i) {
            $ranked[$i] = $results[$i];
        }
        return $ranked;
    }

    /**
     * @param array<string,mixed> $result
     * @return list<array<string,mixed>>
     */
    private static function hits(array $result): array
    {
        $hits = is_array($result['hits'] ?? null) ? $result['hits'] : [];
        return array_values(array_filter($hits, 'is_array'));
    }

    /** @param array<string,mixed> $hit */
    private static function isFull(array $hit): bool
    {
        $info = $hit['text_match_info'] ?? null;
        return is_array($info) && isset($info['num_tokens_dropped']) && (int) $info['num_tokens_dropped'] === 0;
    }
}
