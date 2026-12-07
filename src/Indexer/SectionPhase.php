<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Doctrine\DBAL\Connection;

/**
 * The cluster phase of a research section, and so of the projects in it.
 *
 * Omeka stores no phase: it is implicit in who leads a section. An AM 1.0
 * section (2019–2025) lists principal investigators (dcterms:creator), an AM 2.0
 * section (2026–2032) a spokesperson (marcrel:spk); the synthetic "External"
 * section has neither, and no phase. {@see SectionMapper} applies the rule to a
 * section it indexes; {@see ProjectMapper} asks {@see load()} for the sections
 * its projects link to, so the two corpora always give a section the same phase.
 *
 * The two terms mirror the `pi_ss` / `spokesperson_ss` display fields of the
 * research_sections profile (ProjectMapperTest holds them equal): a project
 * profile cannot read another profile's configuration.
 */
final class SectionPhase
{
    public const PHASE_1 = 'Phase 1';
    public const PHASE_2 = 'Phase 2';

    public const PI_TERM = 'dcterms:creator';
    public const SPOKESPERSON_TERM = 'marcrel:spk';

    /** PIs win: a section that somehow carries both is an AM 1.0 section. */
    public static function of(bool $hasPi, bool $hasSpokesperson): ?string
    {
        if ($hasPi) {
            return self::PHASE_1;
        }
        return $hasSpokesperson ? self::PHASE_2 : null;
    }

    /**
     * The phase of each section that has one, in one query. Only what an
     * anonymous visitor may see counts, as in {@see OmekaSourceRepository::loadValues()}:
     * a public value on a public section, linking to a public record if it links.
     *
     * @param list<int> $sectionIds
     * @return array<int,string> section id => phase label
     */
    public static function load(Connection $connection, PropertyResolver $properties, array $sectionIds): array
    {
        $terms = $properties->ids([self::PI_TERM, self::SPOKESPERSON_TERM]);
        if ($sectionIds === [] || $terms === []) {
            return [];
        }
        $idList = implode(',', array_map('intval', $sectionIds));
        $propertyList = implode(',', array_map('intval', $terms));
        $rows = $connection->executeQuery(
            'SELECT DISTINCT v.resource_id AS rid, v.property_id AS pid FROM value v'
            . ' JOIN resource r ON r.id = v.resource_id AND r.is_public = 1'
            . ' LEFT JOIN resource t ON v.value_resource_id = t.id'
            . " WHERE v.resource_id IN ($idList) AND v.property_id IN ($propertyList) AND v.is_public = 1"
            . ' AND (v.value_resource_id IS NULL OR t.is_public = 1)',
        )->fetchAllAssociative();

        $leaders = [];
        foreach ($rows as $row) {
            $leaders[(int) $row['rid']][(int) $row['pid']] = true;
        }
        $piId = $terms[self::PI_TERM] ?? null;
        $spkId = $terms[self::SPOKESPERSON_TERM] ?? null;
        $out = [];
        foreach ($leaders as $sectionId => $pids) {
            $phase = self::of(
                $piId !== null && isset($pids[$piId]),
                $spkId !== null && isset($pids[$spkId]),
            );
            if ($phase !== null) {
                $out[$sectionId] = $phase;
            }
        }
        return $out;
    }
}
