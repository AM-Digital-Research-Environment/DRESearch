<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use DRESearch\Settings\SearchProfile;

/**
 * Maps one research item — its denormalised columns plus its grouped property
 * values — into a Typesense document, resolving the eight linked-resource
 * facets (including the three shared-property cases) via {@see AuthorityResolver}.
 *
 * Which Omeka property feeds each facet, and the authority IDs used to
 * disambiguate, all come from the {@see SearchProfile} (config-driven). The
 * resolution *logic* keys on the stable facet field names (type_s, subject_ss,
 * country_ss, …).
 *
 * The $values shape is term => list of:
 *   ['vrid' => ?int, 'value' => ?string, 'title' => ?string]
 * where vrid/title come from a value_resource link and value is the literal.
 */
final class ResearchItemMapper extends AbstractMapper implements PreparesBatch
{
    /**
     * Roles folded into creator_ss for search and the byline: the people
     * behind a record. AMIRA's research items record contributors
     * in MARC relator properties (template 10 has 54), not dcterms:creator.
     * Every role a person holds is here; the institutional ones are not
     * (his host institution, spn sponsor, rps repository, cph copyright
     * holder, own owner, fmo former owner, pbl publisher, prv provider).
     * Each term must also be in research_items' read_properties
     * (ResearchItemMapperTest checks it).
     */
    public const CREATOR_TERMS = [
        'dcterms:creator', 'dcterms:contributor', 'marcrel:aut', 'marcrel:edt', 'marcrel:ctb', 'marcrel:cre',
        'marcrel:pht', 'marcrel:col', 'marcrel:ive', 'marcrel:ivr', 'marcrel:pro', 'marcrel:drt',
        'marcrel:cmp', 'marcrel:mus', 'marcrel:sng', 'marcrel:trl', 'marcrel:art', 'marcrel:cur',
        'marcrel:act', 'marcrel:rcp', 'marcrel:arr', 'marcrel:ard', 'marcrel:asn', 'marcrel:cng',
        'marcrel:com', 'marcrel:dtc', 'marcrel:fmd', 'marcrel:fmk', 'marcrel:mod', 'marcrel:nrt',
        'marcrel:orm', 'marcrel:oth', 'marcrel:pan', 'marcrel:pat', 'marcrel:prn', 'marcrel:pbd',
        'marcrel:rcd', 'marcrel:rpt', 'marcrel:rth', 'marcrel:rtm', 'marcrel:res', 'marcrel:aus',
        'marcrel:sec', 'marcrel:sgn', 'marcrel:tld', 'marcrel:trc', 'marcrel:vdg', 'marcrel:voc',
    ];

    /** Date properties tried in order for the "origin date". */
    private const DATE_TERMS = ['dcterms:issued', 'dcterms:created', 'dcterms:date'];

    public function __construct(
        private readonly AuthorityResolver $auth,
        SearchProfile $profile,
    ) {
        parent::__construct($profile);
    }

    /** Resolve every authority this batch links to in one pass (no-op after a full load). */
    public function prepare(array $valuesById): void
    {
        $linked = [];
        foreach ($valuesById as $values) {
            foreach ($values as $rows) {
                foreach ($rows as $row) {
                    if (($row['vrid'] ?? null) !== null) {
                        $linked[(int) $row['vrid']] = true;
                    }
                }
            }
        }
        $this->auth->prime(array_keys($linked));
    }

    /**
     * @param array{id:int, title:string, is_public:bool} $item
     * @param array<string, list<array{vrid:?int, value:?string, uri:?string, title:?string}>> $values
     */
    public function map(array $item, array $values, ?string $thumbnailUrl): array
    {
        $bag = new ValueBag($values);

        // Facet → Omeka property (config-driven). '' if a facet is unmapped,
        // which simply yields no values from $values.
        $pType       = $this->profile->property('type_s') ?? '';
        $pProject    = $this->profile->property('project_s') ?? '';
        $pOrigin     = $this->profile->property('origin_ss') ?? '';
        $pCountry    = $this->profile->property('country_ss') ?? '';
        $pProvenance = $this->profile->property('provenance_ss') ?? '';
        $pLanguage   = $this->profile->property('language_ss') ?? '';
        $pSubject    = $this->profile->property('subject_ss') ?? ''; // shared with tag_ss
        $pAudience   = $this->profile->property('audience_ss') ?? '';
        $pFormat     = $this->profile->property('digitisation_ss') ?? '';

        $setProject  = $this->profile->itemSet('project');
        $setDigital  = $this->profile->itemSet('digital');
        $itemTag     = $this->profile->typeItem('tag');
        $itemCountry = $this->profile->typeItem('country');

        $doc = $this->skeleton($item, $bag, 'dcterms:abstract');
        if (($description = $bag->firstLiteral('dcterms:description')) !== null) {
            $doc['description'] = $description;
        }

        // type_s — single linked authority.
        foreach ($values[$pType] ?? [] as $v) {
            if ($v['vrid'] !== null && ($v['title'] ?? '') !== '') {
                $doc['type_s'] = $v['title'];
                break;
            }
        }

        // project_s — single dcterms:isPartOf target that is a project (set).
        // (isPartOf is reused for inter-item relations, so the set check matters.)
        // project_id_s keys the same project by item id, so a link survives a
        // title change and same-titled projects stay apart.
        foreach ($values[$pProject] ?? [] as $v) {
            if (
                $v['vrid'] !== null
                && $this->auth->inSet($v['vrid'], $setProject)
                && ($v['title'] ?? '') !== ''
            ) {
                $doc['project_s'] = $v['title'];
                $doc['project_id_s'] = (string) $v['vrid'];
                break;
            }
        }

        // language_ss, audience_ss — direct linked titles.
        $this->addLabels($doc, $bag, $pLanguage, 'language_ss');
        $this->addLabels($doc, $bag, $pAudience, 'audience_ss');

        // creator_ss — union across role properties.
        $creators = [];
        foreach (self::CREATOR_TERMS as $term) {
            array_push($creators, ...$bag->labels($term));
        }
        if ($creators) {
            $doc['creator_ss'] = array_values(array_unique($creators));
        }

        // subject_ss vs tag_ss — same property, split by the target's dcterms:type.
        $subjects = $tags = [];
        foreach ($values[$pSubject] ?? [] as $v) {
            if ($v['vrid'] === null || ($v['title'] ?? '') === '') {
                continue;
            }
            if ($itemTag !== null && $this->auth->typeItemId($v['vrid']) === $itemTag) {
                $tags[] = $v['title'];
            } else {
                $subjects[] = $v['title']; // default to subject (LCSH)
            }
        }
        if ($subjects) {
            $doc['subject_ss'] = array_values(array_unique($subjects));
        }
        if ($tags) {
            $doc['tag_ss'] = array_values(array_unique($tags));
        }

        // origin_ss — the place(s) exactly as recorded on dcterms:spatial (the
        // specific city / region / country, e.g. "Bayreuth"); the card's "Place of
        // origin" and its facet. country_ss below rolls the same value up to its
        // parent country for broad browsing.
        $this->addLabels($doc, $bag, $pOrigin, 'origin_ss');

        // country_ss — spatial that is a country directly, else the city/region's
        // parent country via dcterms:isPartOf.
        $countries = [];
        foreach ($values[$pCountry] ?? [] as $v) {
            if ($v['vrid'] === null) {
                if (($v['value'] ?? '') !== '') {
                    $countries[] = trim((string) $v['value']); // rare literal region
                }
                continue;
            }
            if ($itemCountry !== null && $this->auth->typeItemId($v['vrid']) === $itemCountry) {
                $countries[] = $v['title'] ?? $this->auth->title($v['vrid']);
            } else {
                $parentId = $this->auth->partOfId($v['vrid']);
                $country = $parentId !== null ? $this->auth->title($parentId) : null;
                if ($country !== null) {
                    $countries[] = $country;
                }
            }
        }
        $countries = array_values(array_unique(array_filter($countries, static fn($c) => $c !== null && $c !== '')));
        if ($countries) {
            $doc['country_ss'] = $countries;
        }

        // provenance_ss ("Current location") — where the item is held now: the
        // direct linked place OR repository institution. No country roll-up (unlike
        // country_ss), so a specific repository like "University of Bayreuth" is
        // filterable. The current-location counterpart to country_ss (origin).
        $this->addLabels($doc, $bag, $pProvenance, 'provenance_ss');

        // digitisation_ss — dcterms:format targets in the digital/technical set
        // only (genres, also on dcterms:format, are excluded).
        $digitisation = [];
        foreach ($values[$pFormat] ?? [] as $v) {
            if (
                $v['vrid'] !== null
                && $this->auth->inSet($v['vrid'], $setDigital)
                && ($v['title'] ?? '') !== ''
            ) {
                $digitisation[] = $v['title'];
            }
        }
        if ($digitisation) {
            $doc['digitisation_ss'] = array_values(array_unique($digitisation));
        }

        // Origin date.
        [$year, $epoch] = $this->resolveDate($values);
        if ($year !== null) {
            $doc['year'] = $year;
        }
        if ($epoch !== null) {
            $doc['date'] = $epoch;
        }

        // The citation target of a record held elsewhere (see the profile's
        // doi_s / url_s): the export cites it where DRE SEO's record page does.
        if (($doi = $bag->firstDoi()) !== null) {
            $doc['doi_s'] = $doi;
        }
        if (($url = $bag->firstUrl($this->displayProperty('url_s'))) !== null) {
            $doc['url_s'] = $url;
        }

        $this->addThumbnail($doc, $thumbnailUrl);
        return $doc;
    }

    /** A multi-valued field of a property's linked titles (literal fallback), when it has any. */
    private function addLabels(array &$doc, ValueBag $bag, string $term, string $field): void
    {
        $labels = $bag->labels($term);
        if ($labels !== []) {
            $doc[$field] = $labels;
        }
    }

    /**
     * @param array<string, list<array{vrid:?int, value:?string, uri:?string, title:?string}>> $values
     * @return array{0:?int, 1:?int} [year, epochSeconds]
     */
    private function resolveDate(array $values): array
    {
        foreach (self::DATE_TERMS as $term) {
            foreach ($values[$term] ?? [] as $v) {
                $raw = $v['value'] ?? '';
                // A plausible year, standing alone: not the first four digits of
                // a shelf mark or an identifier ("MS 12345", "abj-99-0000").
                if ($raw === '' || !preg_match('/(?<!\d)(1\d{3}|20\d{2})(?!\d)/', $raw, $m)) {
                    continue;
                }
                $year = (int) $m[1];
                // strtotime() reads a bare "1950" as 19:50 today and fills a
                // missing month or day from today's date. Trust it only for a
                // complete, valid date in the year the value names; anything
                // else (a year, a decade, a range, "ca. …") is 1 January.
                $parts = date_parse($raw);
                $complete = $parts['error_count'] === 0 && $parts['warning_count'] === 0
                    && $parts['year'] === $year && $parts['month'] !== false && $parts['day'] !== false;
                // Read in UTC, as the fallback is: strtotime() used the server's
                // zone, so the same record sorted differently on servers west
                // and east of Greenwich. An explicit offset in the value wins.
                $date = null;
                if ($complete) {
                    try {
                        $date = new \DateTimeImmutable($raw, new \DateTimeZone('UTC'));
                    } catch (\Exception) {
                        $date = null;
                    }
                }
                $epoch = $date !== null ? $date->getTimestamp() : gmmktime(0, 0, 0, 1, 1, $year);
                return [$year, $epoch !== false ? $epoch : null];
            }
        }
        return [null, null];
    }
}
