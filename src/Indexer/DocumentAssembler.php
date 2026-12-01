<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use DRESearch\Settings\SearchProfile;

/** Shared batch mapping for full builds and incremental replay. */
final class DocumentAssembler
{
    public function __construct(
        private readonly OmekaSourceRepository $source,
        private readonly MapperInterface $mapper,
        private readonly SearchProfile $profile,
    ) {
    }

    public function documents(array $rows): array
    {
        $ids = array_values(array_map(static fn(array $row): int => (int) $row['id'], $rows));
        if ($ids === []) {
            return [];
        }
        $values = $this->source->loadValues($ids);
        if ($this->mapper instanceof PreparesBatch) {
            $this->mapper->prepare($values);
        }
        $thumbnails = $this->source->loadThumbnails($ids);
        $restricted = $this->source->loadRestrictedTexts($ids);
        $itemLink = $this->profile->itemLink();
        $reverseLinks = $this->profile->reverseLinks();
        $counts = $itemLink !== null ? $this->source->loadItemCounts($ids, $itemLink) : [];
        [$reverseCounts, $roles] = $reverseLinks !== null
            ? $this->source->loadReverseLinks($ids, $reverseLinks) : [[], []];
        $docs = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $item = ['id' => $id, 'title' => (string) ($row['title'] ?? ''), 'is_public' => true];
            // The source reads a record's class only for a profile that types
            // its records by class (`class_types`); the mapper needs it handed
            // on, or every such record is indexed without its type.
            if (isset($row['resource_class']) && is_string($row['resource_class'])) {
                $item['resource_class'] = $row['resource_class'];
            }
            if ($itemLink !== null) {
                $item['item_count'] = $counts[$id] ?? 0;
            }
            if ($reverseLinks !== null) {
                $item['counts'] = [];
                foreach ($reverseCounts as $field => $map) {
                    $item['counts'][$field] = $map[$id] ?? 0;
                }
                $item['roles'] = $roles[$id] ?? [];
            }
            $doc = $this->mapper->map($item, $values[$id] ?? [], $thumbnails[$id] ?? null);
            // Reconciled identifiers (ORCID, Wikidata, GND, LCSH…) mean the same
            // on every kind of record, so they are laid in here rather than by
            // each mapper: any profile that declares same_as_ss gets the URIs
            // of its property, and the card names the register from the host.
            $sameAs = $this->profile->displayFields()['same_as_ss'] ?? null;
            if ($sameAs !== null && !isset($doc['same_as_ss'])) {
                $uris = (new ValueBag($values[$id] ?? []))->uris($sameAs['property'] ?? null);
                if ($uris !== []) {
                    $doc['same_as_ss'] = $uris;
                }
            }
            // Name variants (dcterms:alternative) likewise: any profile that
            // declares alternative_ss gets them, whatever its kind.
            $alternative = $this->profile->displayFields()['alternative_ss'] ?? null;
            if ($alternative !== null && !isset($doc['alternative_ss'])) {
                $names = array_values(array_diff(
                    (new ValueBag($values[$id] ?? []))->labels($alternative['property'] ?? null),
                    [$doc['title'] ?? ''],
                ));
                if ($names !== []) {
                    $doc['alternative_ss'] = $names;
                }
            }
            // Restricted full text is laid in here, not by a mapper: it is read
            // outside the public values a mapper is handed, and the same policy
            // holds for every kind of record.
            if (isset($restricted[$id])) {
                $doc[SearchProfile::RESTRICTED_TEXT_FIELD] = $restricted[$id];
            }
            $doc['_profile'] = $this->profile->name();
            $doc['_kind'] = $this->profile->kind();
            $docs[] = $doc;
        }
        return $docs;
    }
}
