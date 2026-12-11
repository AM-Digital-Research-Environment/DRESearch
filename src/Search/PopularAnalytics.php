<?php

declare(strict_types=1);

namespace DRESearch\Search;

use DRESearch\Indexer\AnalyticsSync;

/**
 * Reads one corpus' popular-query and no-hit analytics ({@see AnalyticsSync})
 * for {@see PopularSearches}: the public list and the maintenance page's
 * moderation queue see the same candidates.
 *
 * Every recorded query is read, not just the top few: anyone can push queries
 * up the list, and an approved query must not drop out of sight because
 * others were repeated more often.
 */
final class PopularAnalytics
{
    /** Typesense's per_page ceiling. */
    private const PAGE = 250;

    /**
     * @param object $client a Typesense\Client (duck-typed for tests)
     * @return array{available:bool, popular:list<array{q:string,count:int}>, nohits:list<string>}
     *         `available` is false when the popular-query collection does not
     *         exist (analytics never provisioned)
     */
    public static function fetch(object $client, string $profile, int $minCount): array
    {
        return self::fetchMany($client, [$profile], $minCount)[$profile];
    }

    /**
     * Batched read for several profiles at once (the admin moderation queue):
     * one multi_search fetches page 1 of every profile's popular and no-hit
     * collections instead of one HTTP round trip per corpus.
     *
     * @param object $client a Typesense\Client (duck-typed for tests)
     * @param list<string> $profiles
     * @return array<string,array{available:bool, popular:list<array{q:string,count:int}>, nohits:list<string>}>
     */
    public static function fetchMany(object $client, array $profiles, int $minCount): array
    {
        if ($profiles === []) {
            return [];
        }
        $search = static fn(string $profile, string $suffix, int $page): array => [
            'collection' => AnalyticsSync::collectionName($profile, $suffix),
            'q' => '*',
            'query_by' => 'q',
            'sort_by' => 'count:desc',
            'per_page' => self::PAGE,
            'page' => $page,
            'highlight_fields' => 'none',
            'enable_analytics' => false,
        ] + ($suffix === 'popular' ? ['filter_by' => 'count:>=' . $minCount] : []);

        $firstSearches = [];
        foreach ($profiles as $profile) {
            $firstSearches[] = $search($profile, 'popular', 1);
            $firstSearches[] = $search($profile, 'nohits', 1);
        }
        $first = SearchExecutor::multi($client, ['searches' => $firstSearches]);

        /** @var array<int,array{popular:array<string,mixed>,nohits:array<string,mixed>}> $byProfile */
        $byProfile = [];
        $more = [];
        $maxPages = intdiv(AnalyticsSync::LIMIT + self::PAGE - 1, self::PAGE);
        foreach ($profiles as $pIdx => $profile) {
            $pop = is_array($first['results'][$pIdx * 2] ?? null) ? $first['results'][$pIdx * 2] : [];
            $no = is_array($first['results'][$pIdx * 2 + 1] ?? null) ? $first['results'][$pIdx * 2 + 1] : [];
            $byProfile[$pIdx] = ['popular' => $pop, 'nohits' => $no];
            foreach (['popular', 'nohits'] as $suffix) {
                $pages = min($maxPages, (int) ceil(((int) ($byProfile[$pIdx][$suffix]['found'] ?? 0)) / self::PAGE));
                for ($page = 2; $page <= $pages; $page++) {
                    $more[] = [$pIdx, $suffix, $search($profile, $suffix, $page)];
                }
            }
        }
        if ($more !== []) {
            $response = SearchExecutor::multi($client, ['searches' => array_column($more, 2)]);
            foreach ($more as $j => [$pIdx, $suffix]) {
                $byProfile[$pIdx][$suffix]['hits'] = array_merge(
                    $byProfile[$pIdx][$suffix]['hits'] ?? [],
                    $response['results'][$j]['hits'] ?? [],
                );
            }
        }

        $out = [];
        foreach ($profiles as $pIdx => $profile) {
            $popResult = $byProfile[$pIdx]['popular'] ?? [];
            $noResult = $byProfile[$pIdx]['nohits'] ?? [];
            $popular = [];
            foreach ($popResult['hits'] ?? [] as $hit) {
                $popular[] = ['q' => (string) ($hit['document']['q'] ?? ''), 'count' => (int) ($hit['document']['count'] ?? 0)];
            }
            $noHits = [];
            foreach ($noResult['hits'] ?? [] as $hit) {
                $noHits[] = (string) ($hit['document']['q'] ?? '');
            }
            $out[$profile] = ['available' => !isset($popResult['error']), 'popular' => $popular, 'nohits' => $noHits];
        }
        return $out;
    }
}
