<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Search\SuggestionRanking;
use PHPUnit\Framework\TestCase;

final class SuggestionRankingTest extends TestCase
{
    /**
     * The case that prompted it: "Sonic selves, ancestral archives" matched in
     * full only in Publications (third), while the corpora before it showed
     * hits on one word that Typesense kept after dropping the rest.
     */
    public function testAFullMatchComesFirstAndPartialMatchesGo(): void
    {
        $ranked = SuggestionRanking::rank([
            0 => self::corpus([['items-1', 1, 3], ['items-2', 1, 3]]),
            1 => self::corpus([['projects-1', 1, 3]]),
            2 => self::corpus([['publications-1', 4, 0]]),
            3 => self::corpus([['subjects-1', 1, 3], ['subjects-2', 4, 0]]),
        ]);

        self::assertSame([2, 3], array_keys($ranked));
        self::assertSame(['publications-1'], self::ids($ranked[2]));
        self::assertSame(['subjects-2'], self::ids($ranked[3]), 'A group keeps only its full matches.');
    }

    public function testWithoutAFullMatchGroupsAreRankedButKept(): void
    {
        $ranked = SuggestionRanking::rank([
            0 => self::corpus([['a', 1, 2]]),
            1 => self::corpus([['b', 2, 1], ['c', 1, 2]]),
            2 => self::corpus([['d', 1, 2]]),
        ]);

        self::assertSame([1, 0, 2], array_keys($ranked));
        self::assertSame(['b', 'c'], self::ids($ranked[1]), 'Nothing is pruned when no corpus matched every word.');
    }

    /** A short query matches its one word everywhere: the configured order stands. */
    public function testEqualGroupsKeepTheirConfiguredOrder(): void
    {
        $results = [
            0 => self::corpus([['a', 1, 0]]),
            3 => self::corpus([['b', 1, 0]]),
            5 => self::corpus([['c', 1, 0]]),
        ];

        self::assertSame($results, SuggestionRanking::rank($results));
    }

    public function testAResultWithoutMatchInfoLeavesTheResponseAlone(): void
    {
        $results = [
            0 => self::corpus([['a', 1, 3]]),
            1 => ['hits' => [['document' => ['id' => 'b']]]],
            2 => self::corpus([['c', 4, 0]]),
        ];

        self::assertSame($results, SuggestionRanking::rank($results));
        self::assertSame([], SuggestionRanking::rank([]));
    }

    /**
     * @param list<array{string,int,int}> $hits id, tokens_matched, num_tokens_dropped
     * @return array<string,mixed>
     */
    private static function corpus(array $hits): array
    {
        return ['hits' => array_map(static fn(array $hit): array => [
            'document' => ['id' => $hit[0], 'title' => $hit[0]],
            'text_match_info' => ['tokens_matched' => $hit[1], 'num_tokens_dropped' => $hit[2], 'fields_matched' => 1],
        ], $hits)];
    }

    /**
     * @param array<string,mixed> $result
     * @return list<string>
     */
    private static function ids(array $result): array
    {
        return array_values(array_map(static fn(array $hit): string => $hit['document']['id'], $result['hits']));
    }
}
