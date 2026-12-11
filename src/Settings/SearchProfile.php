<?php

declare(strict_types=1);

namespace DRESearch\Settings;

use DRESearch\Indexer\MapperRegistry;
use DRESearch\Settings\Definition\DateDefinition;
use DRESearch\Settings\Definition\FieldDefinition;
use DRESearch\Settings\Definition\SortDefinition;
use DRESearch\Settings\Definition\SourceScope;

/**
 * One search corpus ("profile") — e.g. research items or research projects —
 * built from a `dre_search.profiles.<name>` config block (overridable via
 * config/local.config.php). A {@see ProfileRegistry} holds one per corpus.
 *
 * Nothing instance-specific is hardcoded: the Typesense collection alias, the
 * source resource template / item set, which Omeka properties feed which
 * Typesense fields, the authority IDs, the date handling, and the read term
 * list all come from config. The Typesense field names (type_s, institution_ss,
 * year_start, …) are the stable interface; their Omeka-side backing is what's
 * configurable.
 *
 * `kind` selects the indexer mapper ({@see MapperRegistry}, which also decides
 * which kinds are valid) and the result card:
 *   - 'item'         : research items (shared-property facets via AuthorityResolver)
 *   - 'project'      : research projects (linked-title facets, a date range, and a
 *                      reverse count of associated research items)
 *   - 'publication'  : bibliographic references (linked authors + literal venue/
 *                      publisher, a single year, and a formatted reference card)
 *   - 'podcast'      : podcast episodes (series + host/guest people, an episode
 *                      number, the series logo as the thumbnail, a "Listen" link)
 *   - 'video'        : YouTube videos (playlist + speaker people, the video's own
 *                      poster thumbnail, a transcript, a "Watch" link)
 *   - 'chronicle'    : Cluster Chronicles works (the type from the resource
 *                      class via `class_types`, people by role, a full text)
 *   - 'person'       : people (affiliation + reverse-link roles & association counts)
 *   - 'section'      : research sections (leaders, derived phase, project count)
 *   - 'organisation' : institutions & groups (Type facet + reverse-link roles & counts)
 *   - 'term'         : authority terms (genres, languages, locations, subjects & tags)
 *                      — a name + optional Type facet + reverse-link association counts
 *   - 'value'        : the distinct values of one property across another corpus
 *                      (`values_of`; ICDL authors and subjects, which are plain
 *                      strings) — a name, a record count, a link to the filtered source
 */
final class SearchProfile
{
    /** Subtitle token for a range corpus's years: `year_start`, or `year_start–year_end`. */
    public const SUBTITLE_YEAR_RANGE = 'year_range';

    /**
     * The Typesense field holding a record's restricted full text
     * ({@see restrictedFulltext()}). A fixed name rather than a configured one:
     * the query builder drops it from every payload and the response normaliser
     * caps its snippet by this name, whatever a profile says, so a stale
     * document can never ship it after the policy is changed or removed.
     */
    public const RESTRICTED_TEXT_FIELD = 'restricted_text';

    /** The kind of a corpus built from another corpus's values ({@see valuesOf()}). */
    public const VALUE_KIND = 'value';

    /**
     * The line under an autocomplete suggestion's title, by kind, unless the
     * profile sets `suggest_subtitle`: a list of parts, each the first of its
     * fields that has a value ("·"-joined; see
     * {@see \DRESearch\Search\ResponseNormalizer::subtitle()}). A kind missing
     * here falls back to `item`'s.
     */
    private const SUBTITLE_DEFAULTS = [
        'item'         => [['type_s'], ['year']],
        'project'      => [['section_ss'], [self::SUBTITLE_YEAR_RANGE]],
        // Edited volumes have no author: the first editor, then the type.
        'publication'  => [['author_ss', 'editor_ss', 'type_s'], ['year']],
        // Episodes and videos have no type_s; the series / playlist gives context.
        'podcast'      => [['series_s'], ['year']],
        'video'        => [['playlist_s'], ['year']],
        // Essay / Poem / …, from the resource class.
        'chronicle'    => [['type_s'], ['year']],
        'person'       => [['affiliation_ss'], ['roles_ss']],
        'section'      => [['phase_s'], ['pi_ss', 'spokesperson_ss']],
        // Institution / Group, and the first role it plays.
        'organisation' => [['type_s'], ['roles_ss']],
        // The sub-type, if the corpus has one (Country / Tag / …).
        'term'         => [['type_s']],
        // A name or term; the line under it is left empty.
        'value'        => [],
    ];

    /**
     * @param array<string,array{property:?string,label:string,array:bool,derived:bool}> $facets
     * @param array<string,array{property:?string,type:string,facet:bool,sort:bool,index:bool,search_only:bool}> $displayFields
     * @param array<string,int> $itemSets
     * @param array<string,int> $typeItems
     * @param array{mode:string,property:?string,label:string,facet:bool,fallback:?string} $date
     * @param list<string> $readProperties
     * @param array{from_template:int,property:string}|null $itemLink
     * @param array{counts?:array<string,array<string,mixed>>,roles?:list<array<string,mixed>>}|null $reverseLinks
     * @param array{properties:list<string>,url_prefix:string}|null $fulltextSource
     * @param list<list<string>>|null $subtitle suggestion subtitle parts; null = the kind's
     * @param array{property:string,item_sets:list<int>}|null $restrictedFulltext
     * @param array<string,string> $classTypes resource class term => type label
     * @param list<string> $sites site slugs whose federated surfaces show the corpus; [] = unscoped
     * @param array{profile:string,property:string,properties?:list<string>,facet:string}|null $valuesOf a value corpus's source
     * @param list<string> $abstractProperties where a publication's abstract is read, first that has one
     * @param ?int $siteId optional Omeka site id filter (item_site.site_id) for SQL indexing
     */
    public function __construct(
        private readonly string $name,
        private readonly string $label,
        private readonly string $placeholder,
        private readonly string $collection,
        private readonly string $kind,
        private readonly ?int $templateId,
        private readonly ?int $itemSetId,
        private readonly string $queryBy,
        private readonly array $facets,
        private readonly array $displayFields,
        private readonly array $itemSets,
        private readonly array $typeItems,
        private readonly array $date,
        private readonly array $readProperties,
        private readonly ?array $itemLink,
        private readonly ?array $reverseLinks,
        private readonly string $defaultSort,
        private readonly ?array $sortCount,
        private readonly array $extraSources,
        private readonly array $sortFields,
        private readonly ?string $thumbnailProperty,
        private readonly ?array $fulltextSource = null,
        private readonly ?array $subtitle = null,
        private readonly ?array $restrictedFulltext = null,
        private readonly array $classTypes = [],
        private readonly array $sites = [],
        private readonly ?array $valuesOf = null,
        private readonly array $abstractProperties = ['bibo:abstract'],
        private readonly ?int $siteId = null,
    ) {
        $this->assertValid();
    }

    public static function fromArray(string $name, array $c): self
    {
        foreach (['facets', 'display_fields', 'authority_item_sets', 'type_items', 'read_properties', 'sort_fields', 'suggest_subtitle', 'class_types', 'sites'] as $key) {
            if (isset($c[$key]) && !is_array($c[$key])) {
                throw new \InvalidArgumentException(sprintf('Profile "%s" key "%s" must be an array.', $name, $key));
            }
        }
        foreach (['date', 'item_link', 'reverse_links', 'person_links', 'sort_count', 'fulltext_source', 'restricted_fulltext', 'values_of'] as $key) {
            if (isset($c[$key]) && !is_array($c[$key])) {
                throw new \InvalidArgumentException(sprintf('Profile "%s" key "%s" must be an object.', $name, $key));
            }
        }
        // An `optional` profile may wait for its ids (the ICDL corpora before
        // the import), and a value corpus takes its source's scope: the
        // registry leaves out a profile still without one ({@see isDormant()}).
        $sourceScope = SourceScope::fromArray(
            $c,
            !empty($c['optional']) || ($c['kind'] ?? null) === self::VALUE_KIND,
        );
        // Normalise facet defs (fill array/derived defaults).
        $facets = [];
        foreach (($c['facets'] ?? []) as $field => $def) {
            if (!is_array($def)) {
                throw new \InvalidArgumentException(sprintf('Facet "%s" in profile "%s" must be an object.', $field, $name));
            }
            $facets[$field] = [
                'property' => $def['property'] ?? null,
                'label'    => (string) ($def['label'] ?? $field),
                'array'    => (bool) ($def['array'] ?? true),
                'derived'  => (bool) ($def['derived'] ?? false),
            ];
        }

        $displayFields = [];
        foreach (($c['display_fields'] ?? []) as $field => $def) {
            if (!is_array($def)) {
                throw new \InvalidArgumentException(sprintf('Display field "%s" in profile "%s" must be an object.', $field, $name));
            }
            $displayFields[$field] = FieldDefinition::fromArray($def)->toArray();
        }

        // mode 'none' = the corpus has no date at all (e.g. people); 'single' is
        // the back-compat default when a date block is present but unspecified.
        $date = DateDefinition::fromArray($c['date'] ?? ['mode' => 'none'])->toArray();

        // Extra source resources folded into the corpus beyond the primary
        // template/item-set (e.g. the Locations corpus also indexes geocoded
        // institutions). Each entry widens the reindex source query.
        $extraSources = $sourceScope->extraSources();

        $readProperties = array_values($c['read_properties'] ?? []);
        foreach ($readProperties as $term) {
            if (!is_string($term)) {
                throw new \InvalidArgumentException(sprintf('Profile "%s" read_properties must contain only strings.', $name));
            }
        }

        // Extra numeric sorts: sort key => { field, dir, label }. Each exposes a
        // sortable int field as its own sort option (e.g. podcasts by episode
        // number) — the generalisation of the single-field `sort_count`.
        $sortFields = [];
        foreach (($c['sort_fields'] ?? []) as $key => $def) {
            if (!is_array($def)) {
                throw new \InvalidArgumentException(sprintf('Sort "%s" in profile "%s" must be an object.', $key, $name));
            }
            $sortFields[(string) $key] = SortDefinition::fromArray((string) $key, $def)->toArray();
        }

        return new self(
            $name,
            (string) ($c['label'] ?? $name),
            (string) ($c['placeholder'] ?? ''),
            (string) ($c['collection'] ?? ($name . '_current')),
            (string) ($c['kind'] ?? 'item'),
            // null = no template filter (e.g. publications span several
            // templates but share one item set); scoping then relies on item_set_id.
            $sourceScope->templateId(),
            $sourceScope->itemSetId(),
            (string) ($c['query_by'] ?? 'title'),
            $facets,
            $displayFields,
            $c['authority_item_sets'] ?? [],
            $c['type_items'] ?? [],
            $date,
            $readProperties,
            $c['item_link'] ?? null,
            // `reverse_links` is the current key; `person_links` is accepted as a
            // back-compat alias (the mechanism was first built for the people corpus).
            $c['reverse_links'] ?? $c['person_links'] ?? null,
            (string) ($c['default_sort'] ?? 'relevance'),
            // sort_count: {field, label} exposes a "most <X>" sort over a sortable
            // int32 display field (e.g. item_count) — the term corpora sort by how
            // many records reference each term.
            isset($c['sort_count']) && is_array($c['sort_count']) ? $c['sort_count'] : null,
            $extraSources,
            $sortFields,
            // Resolve the episode thumbnail from a linked resource (e.g. the podcast
            // series item's image) instead of the item's own media. '' / unset → own.
            isset($c['thumbnail_property']) && $c['thumbnail_property'] !== '' ? (string) $c['thumbnail_property'] : null,
            // Where a record's open-access full text lives: the first URL under
            // `url_prefix` in `property` — one term, or a list tried in order
            // (e.g. an EPub permalink on dcterms:identifier, else bibo:uri).
            // Unset → the publication mapper flags extracted text instead.
            isset($c['fulltext_source']) ? [
                'properties' => array_values(array_filter(
                    array_map('strval', (array) ($c['fulltext_source']['property'] ?? [])),
                    static fn (string $term): bool => $term !== '',
                )),
                'url_prefix' => (string) ($c['fulltext_source']['url_prefix'] ?? ''),
            ] : null,
            // The suggestion subtitle: one entry per part, each a field or
            // "a|b" alternatives (the first with a value wins), e.g.
            // ['author_ss|editor_ss', 'year']. Unset → the kind's default.
            isset($c['suggest_subtitle']) ? array_values(array_map(
                static fn (mixed $part): array => array_values(array_filter(
                    array_map('trim', is_array($part) ? array_map('strval', $part) : explode('|', (string) $part)),
                    static fn (string $field): bool => $field !== '',
                )),
                $c['suggest_subtitle'],
            )) : null,
            // Private full text approved for discovery: the property, and the
            // item sets whose records may be found through it. No item sets
            // (the default) = off.
            isset($c['restricted_fulltext']) ? [
                'property'  => (string) ($c['restricted_fulltext']['property'] ?? 'bibo:content'),
                'item_sets' => array_values(array_unique(array_map(
                    'intval',
                    (array) ($c['restricted_fulltext']['item_sets'] ?? []),
                ))),
            ] : null,
            // The type of a record from its resource class: class term =>
            // label (fabio:Essay => Essay). Unset → no class is read.
            array_map('strval', $c['class_types'] ?? []),
            // The sites whose federated surfaces (header bar, results page,
            // merged stream) show this corpus. Unset → the sites no profile
            // names; see ProfileRegistry::forSite().
            array_values(array_unique(array_map('strval', $c['sites'] ?? []))),
            // A `value` corpus: the distinct values of one or more properties
            // across another corpus's records, and the facet of that corpus a
            // hit filters on.
            isset($c['values_of']) ? array_filter([
                'profile'    => (string) ($c['values_of']['profile'] ?? ''),
                'property'   => (string) ($c['values_of']['property'] ?? ''),
                'properties' => isset($c['values_of']['properties']) ? array_values(array_filter(
                    array_map('strval', (array) $c['values_of']['properties']),
                    static fn (string $term): bool => $term !== '',
                )) : null,
                'facet'      => (string) ($c['values_of']['facet'] ?? ''),
            ], static fn (mixed $v): bool => $v !== null) : null,
            // Where a publication's abstract is read: the first property that
            // has one. AMIRA's publications use bibo:abstract (the default);
            // the ICDL records dcterms:abstract, and the GDO recordings only a
            // dcterms:description.
            isset($c['abstract_properties']) ? array_values(array_filter(
                array_map('strval', (array) $c['abstract_properties']),
                static fn (string $term): bool => $term !== '',
            )) : ['bibo:abstract'],
            // Optional Omeka site id filter (item_site.site_id) so a corpus
            // never indexes records belonging only to another site.
            isset($c['site_id']) && $c['site_id'] !== '' ? (int) $c['site_id'] : null,
        );
    }

    private function assertValid(): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $this->name)) {
            throw new \InvalidArgumentException(sprintf('Invalid profile name "%s".', $this->name));
        }
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $this->collection)) {
            throw new \InvalidArgumentException(sprintf('Invalid collection alias "%s" in profile "%s".', $this->collection, $this->name));
        }
        // The kinds the indexer can map, from the same registry that builds the
        // mapper, so config can never accept a kind the reindex cannot honour.
        $kinds = MapperRegistry::default();
        if (!$kinds->has($this->kind)) {
            throw new \InvalidArgumentException(sprintf(
                'Unsupported mapper kind "%s" in profile "%s" (known: %s).',
                $this->kind,
                $this->name,
                implode(', ', $kinds->kinds()),
            ));
        }
        if ($this->label === '' || $this->queryBy === '') {
            throw new \InvalidArgumentException(sprintf('Profile "%s" must define a label and query_by.', $this->name));
        }

        $available = [
            'id' => true,
            'is_public' => true,
            'title' => true,
            'abstract' => true,
            'description' => true,
            'date' => true,
            'year' => true,
            'year_start' => true,
            'year_end' => true,
        ];
        foreach ($this->facets as $field => $definition) {
            $this->assertFieldName((string) $field);
            $available[$field] = true;
            if (($definition['property'] ?? null) === null && empty($definition['derived'])) {
                throw new \InvalidArgumentException(sprintf(
                    'Facet "%s" in profile "%s" needs a property or derived=true.',
                    $field,
                    $this->name,
                ));
            }
        }
        foreach ($this->displayFields as $field => $definition) {
            $this->assertFieldName((string) $field);
            if (!empty($definition['index'])) {
                $available[$field] = true;
            }
        }
        foreach (array_map('trim', explode(',', $this->queryBy)) as $field) {
            if ($field === self::RESTRICTED_TEXT_FIELD) {
                throw new \InvalidArgumentException(sprintf(
                    'query_by in profile "%s" may not name %s: restricted_fulltext adds it while item sets are eligible.',
                    $this->name,
                    $field,
                ));
            }
            if ($field === '' || !isset($available[$field])) {
                throw new \InvalidArgumentException(sprintf(
                    'query_by field "%s" is not indexed in profile "%s".',
                    $field,
                    $this->name,
                ));
            }
        }
        foreach ($this->readProperties() as $term) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/', $term)) {
                throw new \InvalidArgumentException(sprintf('Invalid Omeka property term "%s" in profile "%s".', $term, $this->name));
            }
        }
        foreach ($this->classTypes as $term => $label) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/', (string) $term) || $label === '') {
                throw new \InvalidArgumentException(sprintf(
                    'class_types in profile "%s" must map class terms to labels ("%s").',
                    $this->name,
                    $term,
                ));
            }
        }
        foreach ($this->sites as $site) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $site)) {
                throw new \InvalidArgumentException(sprintf('Invalid site slug "%s" in profile "%s".', $site, $this->name));
            }
        }
        if ($this->siteId !== null && $this->siteId <= 0) {
            throw new \InvalidArgumentException(sprintf('Invalid site_id in profile "%s".', $this->name));
        }
        $values = $this->valuesOf;
        if (($this->kind === self::VALUE_KIND) !== ($values !== null)) {
            throw new \InvalidArgumentException(sprintf(
                'Profile "%s": values_of is required by the value kind, and only by it.',
                $this->name,
            ));
        }
        $malformed = $values !== null && (
            !preg_match('/^[a-z][a-z0-9_]*$/', $values['profile'])
            || $values['profile'] === $this->name
            || !preg_match('/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/', $values['property'])
            || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $values['facet'])
        );
        if (!$malformed && $values !== null) {
            foreach ($this->valuesOfProperties() as $term) {
                if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/', $term)) {
                    $malformed = true;
                    break;
                }
            }
        }
        if ($malformed) {
            throw new \InvalidArgumentException(sprintf(
                'values_of in profile "%s" needs another profile, a property term and a facet field.',
                $this->name,
            ));
        }
        $restricted = $this->restrictedFulltext;
        if ($restricted !== null) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/', $restricted['property'])) {
                throw new \InvalidArgumentException(sprintf(
                    'Invalid restricted_fulltext property "%s" in profile "%s".',
                    $restricted['property'],
                    $this->name,
                ));
            }
            foreach ($restricted['item_sets'] as $set) {
                if ($set <= 0) {
                    throw new \InvalidArgumentException(sprintf(
                        'restricted_fulltext item_sets in profile "%s" must be item set ids.',
                        $this->name,
                    ));
                }
            }
            if (isset($this->facets[self::RESTRICTED_TEXT_FIELD]) || isset($this->displayFields[self::RESTRICTED_TEXT_FIELD])) {
                throw new \InvalidArgumentException(sprintf(
                    'Profile "%s" may not declare %s as a field: restricted_fulltext owns it.',
                    $this->name,
                    self::RESTRICTED_TEXT_FIELD,
                ));
            }
        }
        $source = $this->fulltextSource;
        if ($source !== null && ($source['properties'] === [] || !preg_match('~^https?://[^/\s]+/~i', $source['url_prefix']))) {
            throw new \InvalidArgumentException(sprintf(
                'fulltext_source in profile "%s" needs a property and an http(s) url_prefix with a path.',
                $this->name,
            ));
        }
        if (!in_array($this->defaultSort, $this->sortOptionValues(), true)) {
            throw new \InvalidArgumentException(sprintf('Invalid default sort "%s" in profile "%s".', $this->defaultSort, $this->name));
        }
        $sortFields = $this->sortFields;
        if ($this->sortCountField() !== null) {
            $sortFields['count'] = ['field' => $this->sortCountField()];
        }
        foreach ($sortFields as $key => $definition) {
            $field = (string) ($definition['field'] ?? '');
            if (!isset($this->displayFields[$field]) || empty($this->displayFields[$field]['sort'])) {
                throw new \InvalidArgumentException(sprintf(
                    'Sort "%s" in profile "%s" must reference a sortable display field.',
                    $key,
                    $this->name,
                ));
            }
        }
        // A configured subtitle may name only fields this corpus stores.
        $stored = array_merge($this->facets, $this->displayFields, $available);
        unset($stored['is_public']);
        foreach ($this->subtitle ?? [] as $part) {
            if ($part === []) {
                throw new \InvalidArgumentException(sprintf('suggest_subtitle in profile "%s" has an empty part.', $this->name));
            }
            foreach ($part as $field) {
                if ($field !== self::SUBTITLE_YEAR_RANGE && !isset($stored[$field])) {
                    throw new \InvalidArgumentException(sprintf(
                        'suggest_subtitle field "%s" is not a field of profile "%s".',
                        $field,
                        $this->name,
                    ));
                }
            }
        }
    }

    private function assertFieldName(string $field): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $field)) {
            throw new \InvalidArgumentException(sprintf('Invalid field name "%s" in profile "%s".', $field, $this->name));
        }
    }

    // ── Identity ────────────────────────────────────────────────────────────
    public function name(): string
    {
        return $this->name;
    }
    public function label(): string
    {
        return $this->label;
    }

    /**
     * Optional search-box placeholder ('' = none). Lets corpora that share a card
     * `kind` (e.g. the authority-term corpora) still show a corpus-specific hint;
     * the client falls back to a kind-derived default when this is empty.
     */
    public function placeholder(): string
    {
        return $this->placeholder;
    }
    public function collection(): string
    {
        return $this->collection;
    }
    public function kind(): string
    {
        return $this->kind;
    }
    public function templateId(): ?int
    {
        return $this->templateId;
    }
    public function itemSetId(): ?int
    {
        return $this->itemSetId;
    }
    /** Optional Omeka site id scoping the SQL source (`item_site.site_id`). */
    public function siteId(): ?int
    {
        return $this->siteId;
    }
    /**
     * The fields a query searches, in priority order: the configured
     * `query_by`, then the restricted full text while item sets are eligible
     * for it ({@see restrictedFulltextEnabled()}), last, so a metadata match
     * still outranks a match found only in the text.
     */
    public function queryBy(): string
    {
        return $this->restrictedFulltextEnabled()
            ? $this->queryBy . ',' . self::RESTRICTED_TEXT_FIELD
            : $this->queryBy;
    }

    // ── Facets ────────────────────────────────────────────────────────────────
    /** @return list<string> Facet field names, in display order. */
    public function fieldNames(): array
    {
        return array_keys($this->facets);
    }

    /** @return array<string,array{property:?string,label:string,array:bool,derived:bool}> */
    public function all(): array
    {
        return $this->facets;
    }

    public function hasFacet(string $field): bool
    {
        return isset($this->facets[$field]);
    }

    /**
     * Fields the client is allowed to filter on: every sidebar facet, plus any
     * faceted display field (e.g. creator_ss) so a card can make a non-sidebar
     * value like an author name clickable-to-filter. index:false display fields
     * are excluded (they aren't queryable in Typesense).
     *
     * @return list<string>
     */
    public function filterableFields(): array
    {
        $fields = $this->fieldNames();
        foreach ($this->displayFields as $name => $def) {
            if ($def['facet'] && $def['index']) {
                $fields[] = $name;
            }
        }
        return array_values(array_unique($fields));
    }

    public function facetLabel(string $field): string
    {
        return $this->facets[$field]['label'] ?? $field;
    }

    public function isMultivalued(string $field): bool
    {
        return (bool) ($this->facets[$field]['array'] ?? true);
    }

    public function property(string $field): ?string
    {
        return $this->facets[$field]['property'] ?? null;
    }

    /** @return list<string> Distinct Omeka property terms across all facets. */
    public function properties(): array
    {
        $terms = [];
        foreach ($this->facets as $def) {
            if (!empty($def['property'])) {
                $terms[$def['property']] = true;
            }
        }
        return array_keys($terms);
    }

    // ── Authority disambiguation (item kind) ──────────────────────────────────
    public function itemSet(string $key): ?int
    {
        return isset($this->itemSets[$key]) ? (int) $this->itemSets[$key] : null;
    }

    /** @return list<int> All configured authority item-set IDs. */
    public function allItemSets(): array
    {
        return array_values(array_map('intval', $this->itemSets));
    }

    public function typeItem(string $key): ?int
    {
        return isset($this->typeItems[$key]) ? (int) $this->typeItems[$key] : null;
    }

    // ── Display (non-facet) fields ────────────────────────────────────────────
    /** @return array<string,array{property:?string,type:string,facet:bool,sort:bool,index:bool,search_only:bool}> */
    public function displayFields(): array
    {
        return $this->displayFields;
    }

    /**
     * Whether the corpus indexes coordinates: the `geo` point and the
     * `has_coords` flag the map query filters on. The map endpoint
     * ({@see \DRESearch\Search\SearchProxy::map()}) and the client's Map button
     * ({@see views()}) both read this, so a renamed or added geo corpus gets
     * both or neither.
     */
    public function supportsMap(): bool
    {
        return isset($this->displayFields['geo'], $this->displayFields['has_coords']);
    }

    /**
     * The result views the client offers, in toggle order; `list` always first.
     * The gallery suits the item cards, whose records are mostly pictures; the
     * map needs coordinates ({@see supportsMap()}). Sent in every surface's
     * bootstrap so the client never decides from a profile's name.
     *
     * @return list<'list'|'gallery'|'map'>
     */
    public function views(): array
    {
        $views = ['list'];
        if ($this->kind === 'item') {
            $views[] = 'gallery';
        }
        if ($this->supportsMap()) {
            $views[] = 'map';
        }
        return $views;
    }

    /**
     * Fields indexed for search (query_by) but excluded from result payloads — the
     * `search_only` display fields (e.g. a podcast transcript). The reindexer still
     * stores them so Typesense can match + snippet-highlight them; the query
     * (see {@see \DRESearch\Search\QueryBuilder}) drops them from the returned
     * documents so a large value never bloats every hit.
     *
     * @return list<string>
     */
    public function searchOnlyFields(): array
    {
        $out = [];
        foreach ($this->displayFields as $name => $def) {
            if (!empty($def['search_only'])) {
                $out[] = $name;
            }
        }
        if ($this->restrictedFulltext !== null) {
            $out[] = self::RESTRICTED_TEXT_FIELD;
        }
        return $out;
    }

    /**
     * The parts of an autocomplete suggestion's subtitle, each a list of
     * alternative fields (the first with a value wins; a list field gives its
     * first value; {@see SUBTITLE_YEAR_RANGE} gives the corpus's years). From
     * `suggest_subtitle`, else this kind's default ({@see SUBTITLE_DEFAULTS}).
     *
     * @return list<list<string>>
     */
    public function subtitleFields(): array
    {
        return $this->subtitle ?? self::SUBTITLE_DEFAULTS[$this->kind] ?? self::SUBTITLE_DEFAULTS['item'];
    }

    /**
     * The document fields {@see subtitleFields()} reads, for a suggestion
     * request's include_fields.
     *
     * @return list<string>
     */
    public function subtitleDocumentFields(): array
    {
        $fields = [];
        foreach ($this->subtitleFields() as $part) {
            foreach ($part as $field) {
                foreach ($field === self::SUBTITLE_YEAR_RANGE ? ['year_start', 'year_end'] : [$field] as $documentField) {
                    $fields[$documentField] = true;
                }
            }
        }
        return array_keys($fields);
    }

    // ── Dates ─────────────────────────────────────────────────────────────────
    public function dateMode(): string
    {
        return $this->date['mode'];
    }
    public function dateProperty(): ?string
    {
        return $this->date['property'];
    }

    /** The property read when the date property gives no date, or null. */
    public function dateFallbackProperty(): ?string
    {
        return $this->date['fallback'] ?? null;
    }

    /** @return list<string> */
    public function abstractProperties(): array
    {
        return $this->abstractProperties;
    }
    public function dateLabel(): string
    {
        return $this->date['label'];
    }
    public function isRangeDate(): bool
    {
        return $this->date['mode'] === 'range';
    }

    /** Whether this corpus has any date at all (single or range). */
    public function hasDate(): bool
    {
        return $this->date['mode'] === 'single' || $this->date['mode'] === 'range';
    }

    /** Whether this profile exposes a year range slider (config: date.facet). */
    public function hasYearFacet(): bool
    {
        return (bool) $this->date['facet'];
    }

    /** Typesense field used for newest/oldest sort. */
    public function sortYearField(): string
    {
        return $this->isRangeDate() ? 'year_start' : 'year';
    }

    /**
     * Typesense int field(s) whose facet stats give the slider bounds: a single
     * `year`, or the `year_start`/`year_end` pair for a range.
     *
     * @return list<string>
     */
    public function yearStatFields(): array
    {
        return $this->isRangeDate() ? ['year_start', 'year_end'] : ['year'];
    }

    // ── Sorting ─────────────────────────────────────────────────────────────
    /** Default sort key for blocks of this corpus that don't override it. */
    public function defaultSort(): string
    {
        return $this->defaultSort;
    }

    /** Typesense int field for the "most <X>" sort, or null if not offered. */
    public function sortCountField(): ?string
    {
        $field = $this->sortCount['field'] ?? null;
        return is_string($field) && $field !== '' ? $field : null;
    }

    /** Label for the count sort option (e.g. "Most research items"). */
    public function sortCountLabel(): string
    {
        return (string) ($this->sortCount['label'] ?? 'Most results'); // @translate
    }

    /**
     * Ordered sort keys this corpus offers: always relevance + title; a count
     * sort when configured; newest/oldest only when the corpus has a date (so a
     * date-less corpus never shows the meaningless year sorts).
     *
     * @return list<string>
     */
    public function sortOptionValues(): array
    {
        $values = ['relevance'];
        // Config-defined numeric sorts (e.g. podcasts by episode number).
        foreach (array_keys($this->sortFields) as $key) {
            $values[] = $key;
        }
        if ($this->sortCountField() !== null) {
            $values[] = 'count';
        }
        if ($this->hasDate()) {
            $values[] = 'newest';
            $values[] = 'oldest';
        }
        $values[] = 'title';
        return $values;
    }

    /**
     * Config-defined extra numeric sorts: sort key => { field, dir, label }. Each
     * sorts by a sortable int field (with a title tiebreak) under its own option;
     * the generic form of {@see sortCountField()}. Empty for most corpora.
     *
     * @return array<string,array{field:string,dir:string,label:string}>
     */
    public function sortFields(): array
    {
        return $this->sortFields;
    }

    /**
     * The {field,dir} spec for a custom sort key, or null if it isn't one (so
     * {@see \DRESearch\Search\QueryBuilder} can build its sort_by) .
     *
     * @return array{field:string,dir:string,label:string}|null
     */
    public function sortFieldSpec(string $key): ?array
    {
        return $this->sortFields[$key] ?? null;
    }

    /** Label for a custom sort key (e.g. "Episode number"), or null if not one. */
    public function sortFieldLabel(string $key): ?string
    {
        return $this->sortFields[$key]['label'] ?? null;
    }

    /**
     * Property term to resolve the thumbnail FROM a linked resource instead of the
     * item's own media (e.g. podcasts use the series item's logo via
     * dcterms:isPartOf), or null to use the item's own first thumbnailed media.
     */
    public function thumbnailFromProperty(): ?string
    {
        return $this->thumbnailProperty;
    }

    /**
     * Where a publication's open-access full text lives: its first URL that
     * starts with `url_prefix`, in `properties` tried in order (the AMIRA
     * instance reads the EPub Bayreuth permalink off dcterms:identifier, and off
     * bibo:uri on records synced before that). Null when the profile names no
     * source.
     *
     * @return array{properties:list<string>,url_prefix:string}|null
     */
    public function fulltextSource(): ?array
    {
        return $this->fulltextSource;
    }

    /**
     * Private full text approved for public discovery and limited quotation
     * (`restricted_fulltext`): the property it lives on and the item sets
     * whose public records may be found through it. The indexer reads the
     * first private literal of that property on a public record in one of
     * those sets ({@see \DRESearch\Indexer\OmekaSourceRepository::loadRestrictedTexts()})
     * into {@see RESTRICTED_TEXT_FIELD}; it is never returned whole, only as a
     * capped excerpt around a match. Null when the profile has no such block;
     * an empty item-set list leaves it off (the default).
     *
     * @return array{property:string,item_sets:list<int>}|null
     */
    public function restrictedFulltext(): ?array
    {
        return $this->restrictedFulltext;
    }

    /**
     * The type label of each resource class this corpus holds, by class term
     * (`class_types`), e.g. fabio:Essay => Essay. Empty when the profile does
     * not type its records by class, and then the reindexer reads no class.
     *
     * @return array<string,string>
     */
    public function classTypes(): array
    {
        return $this->classTypes;
    }

    /**
     * The site slugs whose federated surfaces show this corpus; empty for a
     * corpus of the sites no profile names (AMIRA's own).
     *
     * @return list<string>
     */
    public function sites(): array
    {
        return $this->sites;
    }

    /**
     * Neither a template nor an item set: an `optional` profile whose ids are
     * not configured yet. The registry leaves it out, so it never indexes the
     * whole instance and never shows as a tab.
     */
    public function isDormant(): bool
    {
        return $this->templateId === null && $this->itemSetId === null;
    }

    /** Whether this is a `value` corpus, built from another corpus's values. */
    public function isValueCorpus(): bool
    {
        return $this->kind === self::VALUE_KIND;
    }

    /**
     * A value corpus's source: the profile whose records it reads, the
     * property (or properties) whose distinct values it indexes, and the facet
     * of that profile a hit filters on. Null for every other kind.
     *
     * @return array{profile:string,property:string,properties?:list<string>,facet:string}|null
     */
    public function valuesOf(): ?array
    {
        return $this->valuesOf;
    }

    /**
     * All Omeka properties a value corpus collects distinct labels from.
     *
     * @return list<string>
     */
    public function valuesOfProperties(): array
    {
        if ($this->valuesOf === null) {
            return [];
        }
        $props = $this->valuesOf['properties'] ?? [$this->valuesOf['property']];
        return array_values(array_unique(array_filter($props, static fn (string $t): bool => $t !== '')));
    }

    /** Whether any records are eligible for discovery through their restricted full text. */
    public function restrictedFulltextEnabled(): bool
    {
        return $this->restrictedFulltext !== null && $this->restrictedFulltext['item_sets'] !== [];
    }

    // ── Reindex ─────────────────────────────────────────────────────────────
    /**
     * Every Omeka property term the reindexer must SELECT: facet properties,
     * display-field properties, the date property, plus the explicit
     * read_properties list (terms a mapper folds that aren't otherwise declared,
     * e.g. the creator-role union or date fallbacks).
     *
     * @return list<string>
     */
    public function readProperties(): array
    {
        $terms = [];
        foreach ($this->properties() as $t) {
            $terms[$t] = true;
        }
        foreach ($this->displayFields as $def) {
            if (!empty($def['property'])) {
                $terms[$def['property']] = true;
            }
        }
        if ($this->date['property']) {
            $terms[$this->date['property']] = true;
        }
        if (!empty($this->date['fallback'])) {
            $terms[$this->date['fallback']] = true;
        }
        if ($this->kind === 'publication') {
            foreach ($this->abstractProperties as $t) {
                $terms[$t] = true;
            }
        }
        foreach ($this->fulltextSource['properties'] ?? [] as $t) {
            $terms[$t] = true;
        }
        foreach ($this->readProperties as $t) {
            if ($t !== '') {
                $terms[$t] = true;
            }
        }
        // A value corpus reads the property (or properties) whose values it indexes.
        foreach ($this->valuesOfProperties() as $t) {
            $terms[$t] = true;
        }
        return array_keys($terms);
    }

    /**
     * Extra source resources folded into this corpus beyond the primary
     * template/item-set. Each entry widens the reindex source query with an
     * OR-group: resources of `template_id` (and/or in `item_set_id`) that carry a
     * value for `require_property`. The Locations corpus uses this to index
     * geocoded institutions (template 2 with geo:lat) alongside the place
     * authority — they surface as a new Type ("Institution"), and the existing
     * dcterms:provenance reverse-link gives each its held-items count and
     * "Current location" relationship. The Subjects & tags corpus folds in the
     * people, organisations and places that research items or publications
     * name as a subject (`require_linked_by`). Every other corpus omits the key → [].
     *
     * @return list<array{template_id:?int,item_set_id:?int,require_property:?string,require_linked_by:list<array{properties:list<string>,from_template:?int,from_item_set:?int}>,corpus_count:bool}>
     */
    public function extraSources(): array
    {
        return array_values($this->extraSources);
    }

    /**
     * Whether an item's membership depends on links held by OTHER items (an
     * extra source with `require_linked_by`): saving the linking record can
     * move the linked one in or out of this corpus, so the write listeners
     * capture the linked items' membership before such a save.
     */
    public function hasLinkGatedSources(): bool
    {
        foreach ($this->extraSources as $source) {
            if (($source['require_linked_by'] ?? []) !== []) {
                return true;
            }
        }
        return false;
    }

    /**
     * Reverse item-count config (project kind): count resources of
     * `from_template` whose `property` links to each indexed item.
     *
     * @return array{from_template:int,property:string}|null
     */
    public function itemLink(): ?array
    {
        return $this->itemLink;
    }

    /**
     * Reverse-link config (person & organisation kinds): how to count the records
     * that reference each indexed entity, and which relationships to surface as
     * roles. The mechanism is corpus-agnostic — people count the items/publications
     * referencing them; organisations count the projects they fund, items crediting
     * them, and people affiliated with them.
     *
     *   counts: field => { properties?:?list<string>, from_template?:int,
     *                      from_item_set?:int }
     *   roles:  list of { label:string, properties?:?list<string>, from_template?:int,
     *                     from_item_set?:int }
     *           OR        { per_property:true, vocabulary?:string,
     *                     properties?:?list<string>, from_template?:int,
     *                     from_item_set?:int }
     *
     * A fixed-label rule's `properties` null = any reference (e.g. "contributed to
     * a research item"); otherwise only references via those properties (e.g.
     * dcterms:creator on a project = "Principal investigator"). A `per_property`
     * rule instead derives one label per distinct property the entity is referenced
     * by — narrowed to a `vocabulary` (prefix) and/or `properties` list — taking the
     * label from the property's `from_template` alternate label (so each marcrel:*
     * relator a person holds surfaces as its own role).
     *
     * @return array{counts?:array<string,array<string,mixed>>,roles?:list<array<string,mixed>>}|null
     */
    public function reverseLinks(): ?array
    {
        return $this->reverseLinks;
    }
}
