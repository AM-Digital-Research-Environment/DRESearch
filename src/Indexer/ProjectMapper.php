<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Closure;
use DRESearch\Settings\SearchProfile;

/**
 * Maps one research project (resource template 5, item set 20) into a Typesense
 * document.
 *
 * Unlike research items, a project's links are unambiguous — frapo:isFundedBy is
 * always an institution, dcterms:isPartOf always a research section, dcterms:creator
 * always a PI — so the facets resolve straight from the linked resource title
 * (or a literal fallback for unreconciled names). No AuthorityResolver needed.
 *
 * Which property feeds which field comes from {@see SearchProfile} (config-driven);
 * the stable Typesense field names (institution_ss, section_ss, year_start, …) are
 * the interface.
 *
 * Two project-specific shapes:
 *   - date range : dcterms:temporal is a numeric:interval whose @value is
 *                  "2020-01-01/2023-12-31" (or just a start) → year_start / year_end.
 *   - item_count : the number of research items linking back to this project,
 *                  computed by the reindexer and passed in via $item['item_count'];
 *                  surfaced as the has_items facet ("Yes"/"No") and a card figure.
 *   - phase_ss   : the cluster phase of the project's research sections
 *                  ({@see SectionPhase}), read for the whole batch in
 *                  {@see prepare()}. A list, because a project carried from AM 1.0
 *                  into AM 2.0 could sit in a section of each.
 */
final class ProjectMapper extends AbstractMapper implements PreparesBatch
{
    /** @var array<int,string> section id => phase label, for the current batch */
    private array $sectionPhases = [];

    /**
     * @param (Closure(list<int>): array<int,string>)|null $phaseLookup the phase
     *        of each section id ({@see SectionPhase::load()}); none, no phase facet
     */
    public function __construct(SearchProfile $profile, private readonly ?Closure $phaseLookup = null)
    {
        parent::__construct($profile);
    }

    public function prepare(array $valuesById): void
    {
        $this->sectionPhases = [];
        $sectionTerm = $this->sectionProperty();
        if ($this->phaseLookup === null || $sectionTerm === null || !$this->profile->hasFacet('phase_ss')) {
            return;
        }
        $ids = [];
        foreach ($valuesById as $values) {
            foreach ($values[$sectionTerm] ?? [] as $value) {
                if ($value['vrid'] !== null) {
                    $ids[$value['vrid']] = true;
                }
            }
        }
        if ($ids !== []) {
            $this->sectionPhases = ($this->phaseLookup)(array_keys($ids));
        }
    }

    public function map(array $item, array $values, ?string $thumbnailUrl): array
    {
        $bag = new ValueBag($values);
        $doc = $this->skeleton($item, $bag, 'dcterms:abstract');

        // Facet fields — linked-resource titles (or literal fallback).
        $this->addFacetLabels($doc, $bag);

        // PIs (dcterms:creator) keep their person item ids so the card can link
        // each one; members (foaf:member) are names only. The associated-people
        // facet is their union.
        $pis = $this->addPeople($doc, $bag, $this->displayProperty('pi_ss'), 'pi_ss', 'pi_ids');
        $members = $this->addPeople($doc, $bag, $this->displayProperty('member_ss'), 'member_ss');
        $this->addPeopleFacet($doc, $pis, $members);

        // Year range from dcterms:temporal.
        [$start, $end] = $bag->firstYearRange($this->profile->dateProperty());
        if ($start !== null) {
            $doc['year_start'] = $start;
        }
        if ($end !== null) {
            $doc['year_end'] = $end;
        }

        // Associated research-item count + the derived has_items facet.
        $count = (int) ($item['item_count'] ?? 0);
        $doc['item_count'] = $count;
        if ($this->profile->hasFacet('has_items')) {
            $doc['has_items'] = $count > 0 ? 'Yes' : 'No';
        }

        // Phase facet — from the sections the project links to, in order.
        $sectionTerm = $this->sectionProperty();
        if ($sectionTerm !== null && $this->profile->hasFacet('phase_ss')) {
            $phases = [];
            foreach ($values[$sectionTerm] ?? [] as $value) {
                $phase = $value['vrid'] !== null ? ($this->sectionPhases[$value['vrid']] ?? null) : null;
                if ($phase !== null) {
                    $phases[$phase] = true;
                }
            }
            if ($phases !== []) {
                $doc['phase_ss'] = array_keys($phases);
            }
        }

        $this->addThumbnail($doc, $thumbnailUrl);
        return $doc;
    }

    /** The property the research-section facet reads (dcterms:isPartOf). */
    private function sectionProperty(): ?string
    {
        return $this->profile->all()['section_ss']['property'] ?? null;
    }
}
