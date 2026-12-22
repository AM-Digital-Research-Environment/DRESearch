<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Doctrine\DBAL\Connection;
use DRESearch\Settings\SearchProfile;
use DRESearch\Settings\SourcePredicate;
use Omeka\Entity\Item;

/**
 * Reads only metadata visible to an anonymous Omeka visitor, with one opt-in
 * exception: the restricted full text of {@see loadRestrictedTexts()}.
 */
final class OmekaSourceRepository
{
    private readonly array $valueTerms;
    private readonly PropertyResolver $properties;

    /** @param PropertyResolver|null $properties shared by everything one run builds; a new one otherwise */
    public function __construct(
        private readonly Connection $connection,
        private readonly SearchProfile $profile,
        ?PropertyResolver $properties = null,
    ) {
        $this->valueTerms = $profile->readProperties();
        $this->properties = $properties ?? new PropertyResolver($connection);
    }

    public function rows(?array $ids = null, int $after = 0, int $limit = 500): array
    {
        $scope = SourcePredicate::compile($this->profile, fn(string $term): ?int => $this->propertyId($term));
        $where = 'resource_type = :rt AND is_public = 1';
        $params = ['rt' => Item::class];
        if ($ids !== null) {
            if ($ids === []) {
                return [];
            }
            $where .= ' AND id IN (' . implode(',', array_map('intval', $ids)) . ')';
        } else {
            $where .= ' AND id > :after';
            $params['after'] = $after;
        }
        $rows = $this->connection->executeQuery(
            'SELECT id, title, is_public FROM resource WHERE ' . $where
            . ($scope !== '' ? ' AND ' . $scope : '') . ' ORDER BY id LIMIT ' . max(1, $limit),
            $params,
        )->fetchAllAssociative();
        $ids = array_map('intval', array_column($rows, 'id'));
        $titles = $this->publicTitles($ids);
        // Only a profile that types its records by class reads the class.
        $classes = $this->profile->classTypes() !== [] ? $this->resourceClasses($ids) : null;
        foreach ($rows as &$row) {
            $row['title'] = $titles[(int) $row['id']] ?? '';
            if ($classes !== null) {
                $row['resource_class'] = $classes[(int) $row['id']] ?? null;
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * Each resource's class as a vocabulary term (fabio:Essay), for the
     * profiles that take a record's type from its class (`class_types`). A
     * class is schema, not a value, so it carries no visibility of its own.
     *
     * @param list<int> $ids
     * @return array<int,string>
     */
    public function resourceClasses(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $idList = implode(',', array_map('intval', $ids));
        $rows = $this->connection->executeQuery(
            'SELECT r.id, vo.prefix, rc.local_name FROM resource r'
            . ' JOIN resource_class rc ON rc.id = r.resource_class_id'
            . ' JOIN vocabulary vo ON vo.id = rc.vocabulary_id'
            . " WHERE r.id IN ($idList)",
        )->fetchAllAssociative();
        $classes = [];
        foreach ($rows as $row) {
            $classes[(int) $row['id']] = $row['prefix'] . ':' . $row['local_name'];
        }
        return $classes;
    }

    /**
     * How many records the scan reads: public items in the profile's source
     * scope, by the same predicate as {@see rows()}, leaving out $excluding
     * (ids with a change still queued). One statement, so one consistent read.
     *
     * @param list<int> $excluding
     */
    public function count(array $excluding = []): int
    {
        $scope = SourcePredicate::compile($this->profile, fn(string $term): ?int => $this->propertyId($term));
        $excluding = array_values(array_unique(array_map('intval', $excluding)));
        return (int) $this->connection->executeQuery(
            'SELECT COUNT(*) FROM resource WHERE resource_type = :rt AND is_public = 1'
            . ($scope !== '' ? ' AND ' . $scope : '')
            . ($excluding !== [] ? ' AND id NOT IN (' . implode(',', $excluding) . ')' : ''),
            ['rt' => Item::class],
        )->fetchOne();
    }

    /**
     * Omeka's cached resource.title can be derived from a private title value:
     * 4.3.0 stopped caching one, but recomputes a title only on save, so every
     * title cached by an earlier version still can.
     */
    public function publicTitles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $idList = implode(',', array_map('intval', $ids));
        $titles = [];
        foreach (
            $this->connection->executeQuery(
                "SELECT id, title FROM resource WHERE id IN ($idList) AND is_public = 1",
            )->fetchAllAssociative() as $row
        ) {
            $titles[(int) $row['id']] = (string) ($row['title'] ?? '');
        }
        $default = $this->propertyId('dcterms:title') ?? 0;
        $seen = [];
        $public = [];
        foreach (
            $this->connection->executeQuery(
                'SELECT v.resource_id, v.value, v.is_public FROM value v'
                . ' JOIN resource r ON r.id = v.resource_id AND r.is_public = 1'
                . ' LEFT JOIN resource_template rt ON rt.id = r.resource_template_id'
                . " WHERE v.resource_id IN ($idList) AND v.property_id = COALESCE(rt.title_property_id, $default)"
                . ' AND v.value IS NOT NULL ORDER BY v.resource_id, v.id',
            )->fetchAllAssociative() as $row
        ) {
            $id = (int) $row['resource_id'];
            if (!isset($seen[$id])) {
                $titles[$id] = '';
                $seen[$id] = true;
            }
            if (!isset($public[$id]) && $row['is_public'] && trim((string) $row['value']) !== '') {
                $titles[$id] = trim((string) $row['value']);
                $public[$id] = true;
            }
        }
        // What is left on Omeka's cached title has no value for its CURRENT
        // title property. Omeka caches the first value of the title property
        // whatever its visibility and recomputes it only on save, so after a
        // template's title property changes (which re-titles no item) that
        // cache can still hold a private value of the former property. Keep it
        // only when no private value of the resource carries the same text.
        $fallback = array_keys(array_filter(
            $titles,
            static fn(string $title, int $id): bool => $title !== '' && !isset($seen[$id]),
            ARRAY_FILTER_USE_BOTH,
        ));
        if ($fallback !== []) {
            foreach (
                $this->connection->executeQuery(
                    'SELECT DISTINCT v.resource_id FROM value v JOIN resource r ON r.id = v.resource_id'
                    . ' WHERE v.resource_id IN (' . implode(',', $fallback) . ') AND v.is_public = 0'
                    . ' AND v.value IS NOT NULL AND TRIM(v.value) = TRIM(r.title)',
                )->fetchFirstColumn() as $id
            ) {
                $titles[(int) $id] = '';
            }
        }
        return $titles;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, list<array{vrid:?int, value:?string, uri:?string, title:?string}>>>
     */
    public function loadValues(array $ids): array
    {
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '' || $this->valueTerms === []) {
            return [];
        }
        // One lookup for every term the profile reads.
        $terms = array_flip($this->properties->ids($this->valueTerms));
        if ($terms === []) {
            return [];
        }
        $propertyList = implode(',', array_keys($terms));

        $sql = "SELECT v.resource_id AS rid, v.property_id AS pid,"
            . ' v.value_resource_id AS vrid, v.value AS val, v.uri AS turi'
            . ' FROM value v'
            . ' LEFT JOIN resource t ON v.value_resource_id = t.id'
            . " WHERE v.resource_id IN ($idList)"
            . " AND v.property_id IN ($propertyList) AND v.is_public = 1"
            . ' AND (v.value_resource_id IS NULL OR t.is_public = 1)'
            . ' ORDER BY v.resource_id ASC, v.property_id ASC, v.id ASC';

        $out = [];
        $rows = $this->connection->executeQuery($sql)->fetchAllAssociative();
        $titles = $this->publicTitles(array_values(array_unique(array_filter(array_column($rows, 'vrid')))));
        foreach ($rows as $row) {
            $rid = (int) $row['rid'];
            $out[$rid][$terms[(int) $row['pid']]][] = [
                'vrid'  => $row['vrid'] !== null ? (int) $row['vrid'] : null,
                'value' => $row['val'] !== null ? (string) $row['val'] : null,
                'uri'   => $row['turi'] !== null ? (string) $row['turi'] : null,
                'title' => $row['vrid'] !== null ? ($titles[(int) $row['vrid']] ?? '') : null,
            ];
        }
        return $out;
    }

    /**
     * The one exception to reading only public values: the restricted full text
     * a profile's `restricted_fulltext` policy makes eligible for discovery
     * ({@see SearchProfile::restrictedFulltext()}). Per record, the first
     * non-empty PRIVATE literal of the policy's property, read only for public
     * items in one of its item sets; nothing at all while no item set is
     * eligible. A public value is not read here: a text a visitor may already
     * see is not restricted, and the policy is not the place to index it.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function loadRestrictedTexts(array $ids): array
    {
        $policy = $this->profile->restrictedFulltext();
        if ($policy === null || $policy['item_sets'] === [] || $ids === []) {
            return [];
        }
        $propId = $this->propertyId($policy['property']);
        if ($propId === null) {
            return [];
        }
        $idList = implode(',', array_map('intval', $ids));
        $setList = implode(',', array_map('intval', $policy['item_sets']));
        $sql = 'SELECT v.resource_id AS rid, v.value AS val FROM value v'
            . ' JOIN resource r ON r.id = v.resource_id AND r.is_public = 1'
            . " WHERE v.resource_id IN ($idList) AND v.property_id = $propId"
            . ' AND v.is_public = 0 AND v.value_resource_id IS NULL AND v.uri IS NULL AND v.value IS NOT NULL'
            . " AND v.resource_id IN (SELECT item_id FROM item_item_set WHERE item_set_id IN ($setList))"
            . ' ORDER BY v.resource_id ASC, v.id ASC';

        $out = [];
        foreach ($this->connection->executeQuery($sql)->fetchAllAssociative() as $row) {
            $rid = (int) $row['rid'];
            $text = trim((string) $row['val']);
            if (!isset($out[$rid]) && $text !== '') {
                $out[$rid] = $text;
            }
        }
        return $out;
    }

    /**
     * Project item-count: how many research items belong to each project
     * (a single reverse-link rule). Thin wrapper over {@see reverseCount}.
     *
     * @param list<int> $ids
     * @param array{from_template:int,property:string} $itemLink
     * @return array<int, int>
     */
    public function loadItemCounts(array $ids, array $itemLink): array
    {
        return $this->reverseCount($ids, [
            'properties'    => [$itemLink['property']],
            'from_template' => $itemLink['from_template'],
        ]);
    }

    /**
     * Reverse-links (person & organisation corpora): compute (a) per-bucket counts
     * of the records that reference each indexed entity and (b) the set of role
     * labels it earns from the relationships configured in `reverse_links`. Each
     * fixed-label role rule (and each count bucket) is one {@see reverseCount}
     * query; a `per_property` role rule is one {@see reverseRolesPerProperty} query
     * that fans out into one label per relator property in use.
     *
     * @param list<int> $ids
     * @param array{counts?:array<string,array<string,mixed>>,roles?:list<array<string,mixed>>} $links
     * @return array{0:array<string,array<int,int>>, 1:array<int,list<string>>}
     *         [ field => [entityId => count], entityId => [role labels] ]
     */
    public function loadReverseLinks(array $ids, array $links): array
    {
        $counts = [];
        foreach (($links['counts'] ?? []) as $field => $rule) {
            $counts[(string) $field] = $this->reverseCount($ids, $rule);
        }

        $roleSets = [];
        foreach (($links['roles'] ?? []) as $rule) {
            // Per-property rule: one role per DISTINCT property referencing the
            // entity (e.g. every marcrel:* relator a person holds on research
            // items), labelled by the source template's alternate label — instead
            // of collapsing them into a single fixed-label bucket.
            if (!empty($rule['per_property'])) {
                foreach ($this->reverseRolesPerProperty($ids, $rule) as $pid => $labels) {
                    foreach ($labels as $label) {
                        $roleSets[$pid][$label] = true; // set semantics — dedupe shared labels
                    }
                }
                continue;
            }
            $label = (string) ($rule['label'] ?? '');
            if ($label === '') {
                continue;
            }
            foreach ($this->reverseCount($ids, $rule) as $pid => $cnt) {
                if ($cnt > 0) {
                    $roleSets[$pid][$label] = true; // set semantics — dedupe shared labels
                }
            }
        }
        $roles = [];
        foreach ($roleSets as $pid => $labelSet) {
            $roles[$pid] = array_keys($labelSet);
        }

        return [$counts, $roles];
    }

    /**
     * Count, per referenced target id, the DISTINCT source resources that point
     * at it — optionally narrowed to specific properties and/or a source template
     * or item set. Only public sources count, always (an anonymous visitor's
     * view; there is no option to count private ones). The reverse-link primitive behind
     * both the project item-count and the person counts/roles. One query per rule.
     *
     * @param list<int> $ids
     * @param array{vocabulary?:string, properties?:?list<string>, from_template?:?int, from_item_set?:?int} $rule
     * @return array<int, int>
     */
    public function reverseCount(array $ids, array $rule): array
    {
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '') {
            return [];
        }

        $where = ["v.value_resource_id IN ($idList)", "v.is_public = 1", "r.is_public = 1"];
        $params = [];
        $join = '';

        // Narrow to a whole vocabulary (every marcrel:* role), as the
        // per-property roles do: a count of "items crediting" an entity must
        // not take its subject or current-location links for credits.
        if (!empty($rule['vocabulary'])) {
            $join = ' JOIN property p ON p.id = v.property_id JOIN vocabulary vo ON vo.id = p.vocabulary_id';
            $where[] = 'vo.prefix = :vocab';
            $params['vocab'] = (string) $rule['vocabulary'];
        }

        $props = $rule['properties'] ?? null;
        if (is_array($props) && $props !== []) {
            $propIds = array_values($this->properties->ids(array_values(array_map('strval', $props))));
            if ($propIds === []) {
                return []; // none of the rule's properties exist on this instance
            }
            $where[] = 'v.property_id IN (' . implode(',', $propIds) . ')';
        }
        if (!empty($rule['from_template'])) {
            $where[] = 'r.resource_template_id = :tpl';
            $params['tpl'] = (int) $rule['from_template'];
        }
        if (!empty($rule['from_item_set'])) {
            $where[] = 'r.id IN (SELECT item_id FROM item_item_set WHERE item_set_id = :setId)';
            $params['setId'] = (int) $rule['from_item_set'];
        }

        $sql = 'SELECT v.value_resource_id AS pid, COUNT(DISTINCT v.resource_id) AS cnt'
            . ' FROM value v'
            . ' JOIN resource r ON v.resource_id = r.id'
            . $join
            . ' WHERE ' . implode(' AND ', $where)
            . ' GROUP BY v.value_resource_id';

        $out = [];
        foreach ($this->connection->executeQuery($sql, $params)->fetchAllAssociative() as $row) {
            $out[(int) $row['pid']] = (int) $row['cnt'];
        }
        return $out;
    }

    /**
     * Per-property reverse roles. Like {@see reverseCount}, but instead of one
     * fixed label for the whole rule it emits one role label PER distinct property
     * that references the entity — so a person credited on research items surfaces
     * every marcrel relator they actually hold (Author, Photographer, Interviewee,
     * Translator, …), not a single "contributor" bucket. Only properties in use
     * yield a label (an empty relator simply produces no row), so the role facet
     * lists exactly the roles present in the data.
     *
     * Each role label is the source template's alternate label for the property
     * (the curator-facing role name), falling back to the property's own label,
     * then its local name. The rule narrows the same way {@see reverseCount} does —
     * by `vocabulary` (prefix, e.g. all marcrel:* roles) and/or an explicit
     * `properties` allowlist and an optional `from_template` / `from_item_set`;
     * only public sources count. One query for the whole page.
     *
     * @param list<int> $ids
     * @param array{vocabulary?:string, properties?:?list<string>, from_template?:?int, from_item_set?:?int} $rule
     * @return array<int, list<string>> entityId => role labels (alphabetical)
     */
    public function reverseRolesPerProperty(array $ids, array $rule): array
    {
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '') {
            return [];
        }

        $where = ["v.value_resource_id IN ($idList)", "v.is_public = 1", "r.is_public = 1"];
        $params = [];

        // Narrow to a whole vocabulary (e.g. the marcrel contributor-role family) …
        if (!empty($rule['vocabulary'])) {
            $where[] = 'vo.prefix = :vocab';
            $params['vocab'] = (string) $rule['vocabulary'];
        }
        // … and/or to an explicit property allowlist.
        $props = $rule['properties'] ?? null;
        if (is_array($props) && $props !== []) {
            $propIds = array_values($this->properties->ids(array_values(array_map('strval', $props))));
            if ($propIds === []) {
                return []; // none of the rule's properties exist on this instance
            }
            $where[] = 'v.property_id IN (' . implode(',', $propIds) . ')';
        }
        // from_template is a validated int, inlined (so it can also drive the
        // alternate-label join without colliding on a reused named parameter).
        $tpl = !empty($rule['from_template']) ? (int) $rule['from_template'] : null;
        if ($tpl !== null) {
            $where[] = 'r.resource_template_id = ' . $tpl;
        }
        if (!empty($rule['from_item_set'])) {
            $where[] = 'r.id IN (SELECT item_id FROM item_item_set WHERE item_set_id = :setId)';
            $params['setId'] = (int) $rule['from_item_set'];
        }

        // Curator-facing role label: the source template's alternate label for the
        // property, else the property's own label, else its local name.
        $altJoin = $tpl !== null
            ? ' LEFT JOIN resource_template_property rtp'
                . ' ON rtp.resource_template_id = ' . $tpl . ' AND rtp.property_id = v.property_id'
            : '';
        $labelExpr = 'COALESCE('
            . ($tpl !== null ? "NULLIF(rtp.alternate_label, ''), " : '')
            . "NULLIF(p.label, ''), p.local_name)";

        $sql = "SELECT DISTINCT v.value_resource_id AS pid, $labelExpr AS lbl"
            . ' FROM value v'
            . ' JOIN resource r ON v.resource_id = r.id'
            . ' JOIN property p ON v.property_id = p.id'
            . ' JOIN vocabulary vo ON p.vocabulary_id = vo.id'
            . $altJoin
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY lbl';

        $out = [];
        foreach ($this->connection->executeQuery($sql, $params)->fetchAllAssociative() as $row) {
            $label = trim((string) ($row['lbl'] ?? ''));
            if ($label !== '') {
                $out[(int) $row['pid']][] = $label;
            }
        }
        return $out;
    }

    /** A property id from its "prefix:local" term ({@see PropertyResolver}). */
    public function propertyId(string $term): ?int
    {
        return $this->properties->id($term);
    }

    /**
     * Thumbnail derivative URL per source item. By default the item's own first
     * thumbnailed media; when the profile sets `thumbnail_property`, the thumbnail
     * is taken from the resource that property links to instead (podcasts hop
     * dcterms:isPartOf → the series item, whose image is the episode's logo, since
     * the episode's own media is the audio file).
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function loadThumbnails(array $ids): array
    {
        $via = $this->profile->thumbnailFromProperty();
        if ($via !== null) {
            return $this->loadThumbnailsVia($ids, $via);
        }
        return $this->mediaThumbnails($ids);
    }

    /**
     * The item's thumbnailed media — its primary one (Omeka's own choice for a
     * thumbnail, set on the item's Media tab), else the first — → a relative derivative URL, for the given
     * item ids. The shared primitive behind both the direct and the linked-resource
     * thumbnail paths.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function mediaThumbnails(array $ids): array
    {
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '') {
            return [];
        }
        $sql = 'SELECT m.item_id AS iid, m.storage_id AS sid FROM media m'
            . ' JOIN resource mr ON mr.id = m.id AND mr.is_public = 1'
            . ' JOIN resource parent ON parent.id = m.item_id AND parent.is_public = 1'
            . ' LEFT JOIN item i ON i.id = m.item_id'
            . " WHERE m.item_id IN ($idList) AND m.has_thumbnails = 1"
            // NULL (no primary media) sorts with the media that are not it.
            . ' ORDER BY m.item_id ASC, COALESCE(m.id = i.primary_media_id, 0) DESC, m.position ASC, m.id ASC';

        $out = [];
        foreach ($this->connection->executeQuery($sql)->fetchAllAssociative() as $row) {
            $iid = (int) $row['iid'];
            if (isset($out[$iid])) {
                continue; // keep the first only
            }
            $sid = (string) ($row['sid'] ?? '');
            if ($sid !== '') {
                $out[$iid] = '/files/medium/' . $sid . '.jpg';
            }
        }
        return $out;
    }

    /**
     * Resolve each source item's thumbnail from the resource its `$term` property
     * links to (its first linked target), using that target's own first thumbnailed
     * media. Used by the podcasts corpus to show the series logo on every episode.
     * The property id is a validated int, inlined like the other source predicates.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function loadThumbnailsVia(array $ids, string $term): array
    {
        $propId = $this->propertyId($term);
        if ($propId === null) {
            return [];
        }
        $idList = implode(',', array_map('intval', $ids));
        if ($idList === '') {
            return [];
        }

        // Each source item → its first linked target (lowest value id).
        $sql = 'SELECT resource_id AS rid, value_resource_id AS vrid FROM value'
            . " WHERE resource_id IN ($idList) AND property_id = $propId"
            . ' AND is_public = 1 AND value_resource_id IN (SELECT id FROM resource WHERE is_public = 1)'
            . ' ORDER BY resource_id ASC, id ASC';

        $targetByItem = [];
        foreach ($this->connection->executeQuery($sql)->fetchAllAssociative() as $row) {
            $rid = (int) $row['rid'];
            if (isset($targetByItem[$rid])) {
                continue; // keep the first linked target only
            }
            $targetByItem[$rid] = (int) $row['vrid'];
        }
        if ($targetByItem === []) {
            return [];
        }

        $targetThumbs = $this->mediaThumbnails(array_values(array_unique($targetByItem)));

        $out = [];
        foreach ($targetByItem as $rid => $tid) {
            if (isset($targetThumbs[$tid])) {
                $out[$rid] = $targetThumbs[$tid];
            }
        }
        return $out;
    }
}
