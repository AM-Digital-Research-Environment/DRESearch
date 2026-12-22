<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Doctrine\DBAL\Connection;
use DRESearch\Settings\SearchProfile;

/**
 * The documents of a `value` corpus: one per distinct value of one property
 * across the public records of another corpus (`values_of`), with the number
 * of records that carry it. The ICDL bibliography's creators and subjects are
 * plain strings, not authority records, so its people and subject indexes are
 * built this way rather than as `person` / `term` corpora.
 *
 * A value is the label the source corpus's facet stores — the trimmed literal,
 * or a linked public record's public title ({@see ValueBag::labels()}) — so a
 * hit can filter the source corpus on exactly that string. Two spellings stay
 * two documents ("Haraway, Donna" / "Donna Haraway"): each opens the records
 * filed under it. Both carry the same `key_s`, the normalised form (case,
 * accents and spacing folded), which groups them in sorting and search.
 *
 * Read with the source corpus's scope (ProfileRegistry copies it onto the
 * value profile) and the same public-only rules as every other corpus: public
 * records, public values, public link targets. Always read whole, by a rebuild
 * and by the worker alike: a saved record queues work for the value corpus as
 * for its source, and the worker writes what changed
 * ({@see ChangeApplier::drain()}).
 */
final class ValueCorpusSource
{
    /** Records read per SQL page. */
    private const PAGE = 500;

    private readonly OmekaSourceRepository $records;

    public function __construct(
        Connection $connection,
        private readonly SearchProfile $profile,
        ?PropertyResolver $properties = null,
    ) {
        if (!$profile->isValueCorpus()) {
            throw new \InvalidArgumentException(sprintf('Profile "%s" is not a value corpus.', $profile->name()));
        }
        $this->records = new OmekaSourceRepository($connection, $profile, $properties ?? new PropertyResolver($connection));
    }

    /**
     * Every document, ordered by normalised key then value.
     *
     * @param (callable():void)|null $tick called between pages (a rebuild checks for cancellation)
     * @return list<array<string,mixed>>
     */
    public function documents(?callable $tick = null): array
    {
        /** @var array{profile:string,property:string,properties?:list<string>,facet:string} $source */
        $source = $this->profile->valuesOf();
        $properties = $this->profile->valuesOfProperties();
        $counts = [];
        $after = 0;
        while ($rows = $this->records->rows(after: $after, limit: self::PAGE)) {
            $ids = array_values(array_map(static fn(array $row): int => (int) $row['id'], $rows));
            $after = (int) end($ids);
            $values = $this->records->loadValues($ids);
            foreach ($ids as $id) {
                $bag = new ValueBag($values[$id] ?? []);
                $seen = [];
                foreach ($properties as $term) {
                    foreach ($bag->labels($term) as $label) {
                        $seen[$label] = true;
                    }
                }
                // Count each record once per distinct value across all source properties.
                foreach (array_keys($seen) as $label) {
                    $counts[$label] = ($counts[$label] ?? 0) + 1;
                }
            }
            if ($tick !== null) {
                $tick();
            }
        }

        $docs = [];
        foreach ($counts as $label => $count) {
            $label = (string) $label;
            $docs[] = [
                // A value has no Omeka id: its id is a digest of the string, so
                // the same value keeps its id from one rebuild to the next.
                'id'               => sha1($label),
                'is_public'        => true,
                'title'            => $label,
                'key_s'            => self::normalise($label),
                'record_count'     => $count,
                'filter_profile_s' => $source['profile'],
                'filter_field_s'   => $source['facet'],
                '_profile'         => $this->profile->name(),
                '_kind'            => $this->profile->kind(),
            ];
        }
        usort($docs, static fn(array $a, array $b): int => [$a['key_s'], $a['title']] <=> [$b['key_s'], $b['title']]);
        return $docs;
    }

    /**
     * The grouping key of a value: lower case, accents removed, punctuation
     * other than letters and digits dropped, spacing collapsed.
     */
    public static function normalise(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $value = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }
        $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
