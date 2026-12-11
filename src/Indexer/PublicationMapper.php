<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use DRESearch\Settings\SearchProfile;

/**
 * Maps one publication (a bibliographic reference: journal article, book,
 * chapter, thesis, …) into a Typesense document.
 *
 * Publications come from the MongoDB2OmekaS pipeline and live in a single item
 * set, spread across ~10 type-specific resource templates (so the profile filters
 * by item set, not template). Their links are unambiguous — bibo:authorList is
 * always authors, dcterms:isPartOf the journal / book title, dcterms:publisher
 * the publisher — so facets resolve straight from the linked title or the literal
 * value (no AuthorityResolver). Authors and editors are emitted as separate
 * display bylines (author_ss / editor_ss) and merged into one creator_ss facet —
 * the "Author / Editor" filter — so a single filter matches either role.
 *
 * Which property feeds which field comes from {@see SearchProfile} (config-driven);
 * the stable Typesense field names (creator_ss, container_ss, year, …) are the
 * interface. Beyond the facets, the mapper emits the bits a bibliographic
 * reference needs — the author/editor bylines, volume/issue, a normalised page
 * range, a DOI link — as display-only fields.
 *
 * Publication-specific shapes:
 *   - abstract : on bibo:abstract, or the profile's `abstract_properties` (the
 *                first that has a literal: the ICDL records use dcterms:abstract,
 *                the GDO recordings only dcterms:description).
 *   - year     : dcterms:date is a numeric:timestamp whose @value is the year
 *                string ("2026") → the first 4-digit run; the date's
 *                `fallback_property` when it gives none. A profile that
 *                declares the `date_s` display field also gets the full date,
 *                ISO "YYYY-MM-DD", for the card to show instead of the year.
 *   - pages    : the pipeline splits pages across bibo:pages / bibo:pageStart /
 *                bibo:pageEnd / bibo:numPages by publication kind; recombined
 *                here into one display string.
 *   - doi      : a URI value — prefer its @id (the full https://doi.org/… link).
 */
final class PublicationMapper extends AbstractMapper
{
    public function map(array $item, array $values, ?string $thumbnailUrl): array
    {
        $bag = new ValueBag($values);
        $doc = $this->skeleton($item, $bag, null);
        // A bilingual publication has one abstract per language
        // (@language-tagged). All of them are searchable; the first leads, as
        // the card shows the start or the window around a match. The first
        // property of the profile's list that has one supplies them.
        foreach ($this->profile->abstractProperties() as $term) {
            $abstracts = [];
            foreach ($bag->rows($term) as $row) {
                // Literal text only: a link or URI value is not an abstract.
                if ($row['vrid'] !== null || ($row['uri'] ?? null) !== null) {
                    continue;
                }
                $text = trim((string) ($row['value'] ?? ''));
                if ($text !== '' && !in_array($text, $abstracts, true)) {
                    $abstracts[] = $text;
                }
            }
            if ($abstracts !== []) {
                $doc['abstract'] = implode("\n\n", $abstracts);
                break;
            }
        }

        // Extracted publication full text is a search-only payload.
        $fulltext = $bag->firstLiteral($this->displayProperty('fulltext'));
        if ($fulltext !== null) {
            $doc['fulltext'] = $fulltext;
        }

        // "Full text available" means the open-access repository holds the
        // record (on AMIRA, an EPub Bayreuth permalink), not that text has been
        // extracted yet; the permalink becomes the card's "Full text" link. A
        // profile without a fulltext_source falls back to the extracted text.
        // has_fulltext is the one stable token behind the client's quick toggle.
        $source = $this->profile->fulltextSource();
        if ($source !== null) {
            $fulltextUrl = null;
            foreach ($source['properties'] as $term) {
                $fulltextUrl ??= $bag->firstUrlUnder($term, $source['url_prefix']);
            }
            if ($fulltextUrl !== null) {
                $doc['fulltext_url_s'] = $fulltextUrl;
                $doc['has_fulltext'] = 'Yes';
            }
        } elseif ($fulltext !== null) {
            $doc['has_fulltext'] = 'Yes';
        }

        // Facet fields. creator_ss (the Author / Editor facet) has no property of
        // its own; it is the author ∪ editor union built below.
        $this->addFacetLabels($doc, $bag);
        // Profiles such as icdl_bibliography keep venue and publisher as
        // searchable display fields rather than sidebar facets: read them here
        // when addFacetLabels() did not already populate them.
        foreach (['container_ss', 'publisher_ss'] as $field) {
            if (!isset($doc[$field]) && ($term = $this->displayProperty($field)) !== null) {
                $labels = $bag->labels($term);
                if ($labels !== []) {
                    $doc[$field] = $labels;
                }
            }
        }
        // A corpus whose records carry no type property types them by class
        // (`class_types`: the ICDL bibliography); an unlisted class gives none.
        $classType = $this->profile->classTypes()[$item['resource_class'] ?? ''] ?? null;
        if ($classType !== null && $this->profile->hasFacet('type_s')) {
            $doc['type_s'] = $classType;
        }

        // People. Authors and editors are kept apart for the byline (author_ss /
        // editor_ss, display-only — the card marks editors "(eds.)"), then merged
        // into the creator_ss facet so one sidebar filter finds everything a person
        // authored OR edited. Names are linked persons (literal fallback); the card
        // filters creator_ss by the clicked name.
        $authors = $bag->labels($this->displayProperty('author_ss'));
        if ($authors !== []) {
            $doc['author_ss'] = $authors;
        }
        $editors = $bag->labels($this->displayProperty('editor_ss'));
        if ($editors !== []) {
            $doc['editor_ss'] = $editors;
        }
        $creators = array_values(array_unique(array_merge($authors, $editors)));
        if ($creators !== []) {
            $doc['creator_ss'] = $creators;
        }

        // Bibliographic-reference bits.
        if (($vol = $bag->firstLiteral($this->displayProperty('volume_s'))) !== null) {
            $doc['volume_s'] = $vol;
        }
        if (($issue = $bag->firstLiteral($this->displayProperty('issue_s'))) !== null) {
            $doc['issue_s'] = $issue;
        }
        if (($pages = $this->resolvePages($bag)) !== null) {
            $doc['pages_s'] = $pages;
        }
        if (($doi = $bag->firstDoi()) !== null) {
            $doc['doi_s'] = $doi;
        }

        // Year — single point (dcterms:date numeric:timestamp), else the
        // profile's fallback date property.
        $dateTerm = $this->profile->dateProperty();
        $year = $bag->firstYear($dateTerm);
        if ($year === null && ($fallback = $this->profile->dateFallbackProperty()) !== null) {
            $dateTerm = $fallback;
            $year = $bag->firstYear($fallback);
        }
        if ($year !== null) {
            $doc['year'] = $year;
            if (isset($this->profile->displayFields()['date_s']) && ($day = self::firstDay($bag, $dateTerm)) !== null) {
                $doc['date_s'] = $day;
            }
        }

        $this->addThumbnail($doc, $thumbnailUrl);
        return $doc;
    }

    /**
     * The first full calendar day under a property, ISO "YYYY-MM-DD": the start
     * of an interval ("2021-07-17T11/2021-07-17T13:00"), the day of a timestamp
     * ("2021-05-14T09:30"). null when the value has only a year or month.
     */
    private static function firstDay(ValueBag $bag, ?string $term): ?string
    {
        foreach ($bag->rows($term) as $row) {
            if (
                preg_match('/^\s*(-?\d{4})-(\d{2})-(\d{2})/', (string) ($row['value'] ?? ''), $m)
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ) {
                return $m[1] . '-' . $m[2] . '-' . $m[3];
            }
        }
        return null;
    }

    /**
     * Recombine the pipeline's split page fields into one display string:
     * an explicit pages literal, else "start–end", else a lone start, else
     * "N pp." for a monograph's total page count.
     *
     */
    private function resolvePages(ValueBag $bag): ?string
    {
        if (($pages = $bag->firstLiteral('bibo:pages')) !== null) {
            return $pages;
        }
        $start = $bag->firstLiteral('bibo:pageStart');
        $end = $bag->firstLiteral('bibo:pageEnd');
        if ($start !== null && $end !== null && $end !== $start) {
            return $start . '–' . $end; // en dash
        }
        if ($start !== null) {
            return $start; // alone, or a one-page item ("42", not "42–42")
        }
        if (($num = $bag->firstLiteral('bibo:numPages')) !== null) {
            // Some records already say "250 pp." or "xii, 250 p.".
            return preg_match('/\bpp?\.?$/i', $num) === 1 ? $num : $num . ' pp.';
        }
        return null;
    }
}
