<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/**
 * The page-block layouts this module registers: each searches one profile
 * ({@see \DRESearch\Site\BlockLayout\SearchBlock}). The single source for the
 * block factory, the block picker's labels and the scope resolver, which
 * checks that a saved block's layout belongs to the profile a request names.
 *
 * The names are stored in `site_page_block.layout` by every block an editor
 * placed, so they never change; `dreSearch` predates the other corpora. A new
 * corpus adds a row here and the same name under `block_layouts.factories` in
 * config/module.config.php (Omeka lists only configured names in the picker;
 * a test keeps the two in step).
 */
final class BlockProfiles
{
    /** @var array<string,array{profile:string,label:string}> */
    public const LAYOUTS = [
        'dreSearch' => [
            'profile' => 'research_items',
            'label' => 'Research items search', // @translate
        ],
        'dreSearchProjects' => [
            'profile' => 'research_projects',
            'label' => 'Research projects search', // @translate
        ],
        'dreSearchPublications' => [
            'profile' => 'research_publications',
            'label' => 'Publications search', // @translate
        ],
        'dreSearchPodcasts' => [
            'profile' => 'research_podcasts',
            'label' => 'Podcasts search', // @translate
        ],
        'dreSearchVideos' => [
            'profile' => 'research_videos',
            'label' => 'YouTube videos search', // @translate
        ],
        'dreSearchChronicles' => [
            'profile' => 'research_chronicles',
            'label' => 'Cluster Chronicles search', // @translate
        ],
        'dreSearchPeople' => [
            'profile' => 'research_people',
            'label' => 'People search', // @translate
        ],
        'dreSearchSections' => [
            'profile' => 'research_sections',
            'label' => 'Research sections search', // @translate
        ],
        'dreSearchOrganisations' => [
            'profile' => 'research_organisations',
            'label' => 'Organisations search', // @translate
        ],
        'dreSearchGenres' => [
            'profile' => 'research_genres',
            'label' => 'Genres search', // @translate
        ],
        'dreSearchLanguages' => [
            'profile' => 'research_languages',
            'label' => 'Languages search', // @translate
        ],
        'dreSearchLocations' => [
            'profile' => 'research_locations',
            'label' => 'Locations search', // @translate
        ],
        'dreSearchSubjects' => [
            'profile' => 'research_subjects',
            'label' => 'Subjects & tags search', // @translate
        ],
        // The ICDL site's corpora. A block renders nothing while its corpus is
        // dormant (no item set configured yet).
        'dreSearchIcdlBibliography' => [
            'profile' => 'icdl_bibliography',
            'label' => 'ICDL bibliography search', // @translate
        ],
        'dreSearchIcdlGdoEvents' => [
            'profile' => 'icdl_gdo_events',
            'label' => 'GDO roundtables and symposia search', // @translate
        ],
        'dreSearchIcdlPeople' => [
            'profile' => 'icdl_people',
            'label' => 'ICDL creators and authors search', // @translate
        ],
        'dreSearchIcdlSubjects' => [
            'profile' => 'icdl_subjects',
            'label' => 'ICDL subject terms search', // @translate
        ],
        // The research items of the site the page belongs to: its generated
        // corpus (docs/site-corpora.md), so one layout serves every sub-site.
        // Renders nothing on a site without one.
        'dreSearchSiteItems' => [
            'profile' => self::SITE_CORPUS,
            'label' => 'This site’s research items search', // @translate
        ],
    ];

    /** The profile of a layout that searches the corpus of its page's site. */
    public const SITE_CORPUS = '@site';

    /**
     * The profile a stored block layout searches, or null for a layout that is
     * not ours. The site-corpus layout searches the corpus of the block's
     * site, so it needs the site id; without one it answers null.
     */
    public static function profileFor(string $layout, ?int $siteId = null): ?string
    {
        $profile = self::LAYOUTS[$layout]['profile'] ?? null;
        if ($profile === self::SITE_CORPUS) {
            return $siteId !== null && $siteId > 0 ? SiteSelection::corpusName($siteId) : null;
        }
        return $profile;
    }

    /** Whether a layout searches the corpus of its page's site rather than one named profile. */
    public static function isSiteCorpusLayout(string $layout): bool
    {
        return (self::LAYOUTS[$layout]['profile'] ?? null) === self::SITE_CORPUS;
    }

    /** The block picker's (untranslated) label for a layout, or null for one that is not ours. */
    public static function labelFor(string $layout): ?string
    {
        return self::LAYOUTS[$layout]['label'] ?? null;
    }

    /** @return list<string> every registered layout name */
    public static function names(): array
    {
        return array_keys(self::LAYOUTS);
    }
}
