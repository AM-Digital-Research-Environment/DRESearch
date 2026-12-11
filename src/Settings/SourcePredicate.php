<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/** Shared SQL membership rules for indexing and public corpus counts. */
final class SourcePredicate
{
    /**
     * @param callable(string):?int $propertyId
     * @param bool $corpusCount true for the public corpus count, which leaves
     *                          out the extra sources marked `corpus_count: false`
     */
    public static function compile(SearchProfile $profile, callable $propertyId, bool $corpusCount = false): string
    {
        $groups = [];

        $base = self::scopeClause($profile->templateId(), $profile->itemSetId(), null);
        if ($base !== '') {
            $groups[] = $base;
        }

        foreach ($profile->extraSources() as $src) {
            if ($corpusCount && !($src['corpus_count'] ?? true)) {
                continue;
            }
            $propId = null;
            if (($src['require_property'] ?? null) !== null) {
                $propId = $propertyId((string) $src['require_property']);
                if ($propId === null) {
                    continue; // property absent here — don't fold this source in
                }
            }
            $linked = null;
            if (($src['require_linked_by'] ?? []) !== []) {
                $linked = self::linkedClause($src['require_linked_by'], $propertyId);
                if ($linked === null) {
                    continue; // none of the linking properties exist here
                }
            }
            $clause = self::scopeClause($src['template_id'] ?? null, $src['item_set_id'] ?? null, $propId, $linked);
            if ($clause !== '') {
                $groups[] = $clause;
            }
        }

        if ($groups === []) {
            $baseSql = '';
        } else {
            $baseSql = count($groups) === 1 ? $groups[0] : '(' . implode(' OR ', $groups) . ')';
        }
        if ($profile->siteId() !== null) {
            $siteSql = 'id IN (SELECT item_id FROM item_site WHERE site_id = ' . $profile->siteId() . ')';
            return $baseSql === '' ? $siteSql : '(' . $baseSql . ' AND ' . $siteSql . ')';
        }
        return $baseSql;
    }

    /**
     * "Some public record of a rule's source links here through one of its
     * properties", as one IN-subquery over value: the same public-source,
     * public-value test as the reverse counts (OmekaSourceRepository::reverseCount),
     * so an item is admitted exactly when one of those counts is non-zero.
     * Null when no rule's property exists on this instance.
     *
     * @param list<array{properties:list<string>,from_template:?int,from_item_set:?int}> $rules
     * @param callable(string):?int $propertyId
     */
    private static function linkedClause(array $rules, callable $propertyId): ?string
    {
        $ors = [];
        foreach ($rules as $rule) {
            $ids = [];
            foreach ($rule['properties'] as $term) {
                $id = $propertyId($term);
                if ($id !== null) {
                    $ids[] = (int) $id;
                }
            }
            if ($ids === []) {
                continue;
            }
            $ids = array_values(array_unique($ids));
            sort($ids);
            $parts = ['lv.property_id IN (' . implode(',', $ids) . ')'];
            if ($rule['from_template'] !== null) {
                $parts[] = 'lr.resource_template_id = ' . (int) $rule['from_template'];
            }
            if ($rule['from_item_set'] !== null) {
                $parts[] = 'lr.id IN (SELECT item_id FROM item_item_set WHERE item_set_id = '
                    . (int) $rule['from_item_set'] . ')';
            }
            $ors[] = '(' . implode(' AND ', $parts) . ')';
        }
        if ($ors === []) {
            return null;
        }
        return 'id IN (SELECT lv.value_resource_id FROM value lv JOIN resource lr ON lr.id = lv.resource_id'
            . ' WHERE lv.value_resource_id IS NOT NULL AND lv.is_public = 1 AND lr.is_public = 1 AND '
            . (count($ors) === 1 ? $ors[0] : '(' . implode(' OR ', $ors) . ')') . ')';
    }

    /**
     * One source group as an AND-combined SQL fragment with every integer inlined:
     * an optional resource_template_id, an optional item-set membership, an
     * optional "has a value for property P" requirement and an optional
     * "is linked by" clause ({@see linkedClause()}). Returns '' if nothing is
     * constrained; parenthesised when it has >1 part so it composes safely under OR.
     */
    private static function scopeClause(?int $templateId, ?int $itemSetId, ?int $requirePropId, ?string $linked = null): string
    {
        $parts = [];
        if ($templateId !== null) {
            $parts[] = 'resource_template_id = ' . $templateId;
        }
        if ($itemSetId !== null) {
            $parts[] = 'id IN (SELECT item_id FROM item_item_set WHERE item_set_id = ' . $itemSetId . ')';
        }
        if ($requirePropId !== null) {
            $parts[] = 'id IN (SELECT resource_id FROM value WHERE property_id = ' . $requirePropId . ' AND is_public = 1)';
        }
        if ($linked !== null) {
            $parts[] = $linked;
        }
        if ($parts === []) {
            return '';
        }
        return count($parts) === 1 ? $parts[0] : '(' . implode(' AND ', $parts) . ')';
    }
}
