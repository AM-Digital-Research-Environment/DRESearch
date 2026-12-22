<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/**
 * The set of search profiles (corpora) the module exposes, built from
 * `dre_search.profiles` config and the sites' saved selections. The first
 * profile is the default — used when a request or block omits an explicit
 * profile name (back-compat with the single-corpus era, where everything was
 * "research items").
 *
 * Three things are settled here, before any profile is built:
 *
 *   - **Dormant profiles.** A profile marked `optional` with neither a
 *     `template_id` nor an `item_set_id` is left out, as if it were not
 *     configured: the ICDL corpora ship that way, because their item sets exist
 *     only once the import has created them, and an operator names the ids in
 *     local.config.php. The sites it names still count as claimed
 *     ({@see forSite()}), so a site whose corpora are dormant searches nothing
 *     rather than another site's corpora.
 *   - **Value corpora** (`kind: value`) read the records of the profile their
 *     `values_of` names, so they take that profile's source scope (template,
 *     item set, extra sources) unless they set their own, and go dormant with it.
 *   - **A site's own corpus.** A site whose saved selection asks for one gets a
 *     generated profile, `site_items_<site id>`: the `site_corpus.base`
 *     profile's mapping and source scope narrowed to the site's items
 *     (`item_site`), on an alias of its own (docs/site-corpora.md).
 */
final class ProfileRegistry
{
    /** The generated corpus's defaults ({@see siteCorpusConfig()}). */
    public const SITE_CORPUS_DEFAULTS = [
        'base'       => 'research_items',
        'label'      => 'Research items',
        'label_beside_base' => 'This site’s research items',
        'collection' => 'dre_site_{site}_items_current',
    ];

    /** @var array<string,SearchProfile> */
    private readonly array $profiles;

    /** @var array<string,true> site slugs some configured profile names, dormant or not, or that saved a selection */
    private readonly array $claimedSites;

    /** @var array<string,SiteSelection> the saved selections, by site slug */
    private readonly array $selections;

    /** @var array<string,true> the generated corpora's names */
    private readonly array $siteCorpora;

    /**
     * @param array<string,SearchProfile> $profiles
     * @param list<string> $claimedSites site slugs named by profiles, including dormant ones
     * @param list<SiteSelection> $selections the sites' saved selections
     * @param array<string,list<string>> $languageGroups the sites translated into each other ({@see LanguageGroups})
     */
    public function __construct(
        array $profiles,
        array $claimedSites = [],
        array $selections = [],
        private readonly array $languageGroups = [],
        /** The profile the sites' own corpora are narrowed from (`site_corpus.base`). */
        private readonly ?string $siteCorpusBase = null,
    ) {
        $this->profiles = $profiles;
        $claimed = [];
        foreach ($claimedSites as $site) {
            $claimed[(string) $site] = true;
        }
        $siteCorpora = [];
        foreach ($profiles as $name => $profile) {
            if (SiteSelection::siteOfCorpus((string) $name) !== null && $profile->siteId() !== null) {
                $siteCorpora[(string) $name] = true;
                continue;
            }
            foreach ($profile->sites() as $site) {
                $claimed[$site] = true;
            }
        }
        $bySlug = [];
        foreach ($selections as $selection) {
            $bySlug[$selection->slug] = $selection;
            $claimed[$selection->slug] = true;
        }
        $this->claimedSites = $claimed;
        $this->selections = $bySlug;
        $this->siteCorpora = $siteCorpora;
    }

    /**
     * @param array<string,mixed> $profilesConfig `dre_search.profiles`
     * @param list<SiteSelection> $selections the sites' saved selections ({@see SiteSelectionStore})
     * @param array<string,mixed>|null $siteCorpus `dre_search.site_corpus`; null turns sites' own corpora off
     * @param array<string,list<string>> $languageGroups the sites translated into each other ({@see LanguageGroups})
     */
    public static function fromArray(
        array $profilesConfig,
        array $selections = [],
        ?array $siteCorpus = null,
        array $languageGroups = [],
    ): self {
        $configs = [];
        foreach ($profilesConfig as $name => $config) {
            if (!is_array($config)) {
                throw new \InvalidArgumentException(sprintf('Search profile "%s" must be an object.', (string) $name));
            }
            if (SiteSelection::siteOfCorpus((string) $name) !== null) {
                throw new \InvalidArgumentException(sprintf(
                    'Search profile "%s": names of the form site_items_<id> are reserved for sites\' own corpora.',
                    (string) $name,
                ));
            }
            $configs[(string) $name] = $config;
        }
        // Each site's own corpus, generated after the configured ones: the
        // first configured profile stays the default.
        $generated = [];
        foreach ($selections as $selection) {
            if ($selection->ownCorpus && $siteCorpus !== null) {
                $generated[SiteSelection::corpusName($selection->siteId)] = self::siteCorpusConfig($siteCorpus, $configs, $selection);
            }
        }
        $profiles = [];
        $collections = [];
        $claimedSites = [];
        foreach ($configs + $generated as $name => $config) {
            if (!isset($generated[$name])) {
                foreach ((array) ($config['sites'] ?? []) as $site) {
                    $claimedSites[] = (string) $site;
                }
            }
            if (($config['kind'] ?? null) === SearchProfile::VALUE_KIND) {
                $config = self::withSourceScope($name, $config, $configs);
            }
            $profile = SearchProfile::fromArray($name, $config);
            if ($profile->isDormant()) {
                continue;
            }
            if (isset($collections[$profile->collection()])) {
                throw new \InvalidArgumentException(sprintf(
                    'Profiles "%s" and "%s" use the same collection alias "%s".',
                    $collections[$profile->collection()],
                    $profile->name(),
                    $profile->collection(),
                ));
            }
            $collections[$profile->collection()] = $profile->name();
            $profiles[$profile->name()] = $profile;
        }
        if ($profiles === []) {
            throw new \InvalidArgumentException('At least one DRE Search profile must be configured.');
        }
        foreach ($profiles as $profile) {
            $values = $profile->valuesOf();
            if ($values === null) {
                continue;
            }
            $source = $profiles[$values['profile']] ?? null;
            if ($source === null || $source->isValueCorpus() || !$source->hasFacet($values['facet'])) {
                throw new \InvalidArgumentException(sprintf(
                    'values_of in profile "%s" must name a configured corpus and one of its facets.',
                    $profile->name(),
                ));
            }
        }
        return new self(
            $profiles,
            $claimedSites,
            $selections,
            $languageGroups,
            $siteCorpus !== null ? (string) ($siteCorpus['base'] ?? self::SITE_CORPUS_DEFAULTS['base']) : null,
        );
    }

    /**
     * A site's own corpus: the base profile's config (its kind, mapping,
     * facets, fields, sorts and source scope), narrowed to the site's items by
     * `site_id`, listed on that site only, on an alias named after the site
     * id. The base's restricted full text is not carried over: discovery
     * through a private text is an operator's opt-in per corpus, never
     * widened to a generated one. A dormant base leaves it dormant. On a site
     * that lists the base corpus too, `label_beside_base` tells the two apart.
     *
     * @param array<string,mixed> $siteCorpus
     * @param array<string,array<string,mixed>> $configs
     * @return array<string,mixed>
     */
    private static function siteCorpusConfig(array $siteCorpus, array $configs, SiteSelection $selection): array
    {
        $siteCorpus += self::SITE_CORPUS_DEFAULTS;
        $baseName = (string) $siteCorpus['base'];
        $base = $configs[$baseName] ?? null;
        if ($base === null || ($base['kind'] ?? 'item') === SearchProfile::VALUE_KIND) {
            throw new \InvalidArgumentException(sprintf('site_corpus.base must name a configured record corpus, not "%s".', $baseName));
        }
        $collection = (string) $siteCorpus['collection'];
        if (!str_contains($collection, '{site}')) {
            throw new \InvalidArgumentException('site_corpus.collection must contain {site}, so each site has its own alias.');
        }
        unset($base['restricted_fulltext']);
        $base['site_id'] = $selection->siteId;
        $base['sites'] = [$selection->slug];
        $base['label'] = (string) $siteCorpus[in_array($baseName, $selection->profiles, true) ? 'label_beside_base' : 'label'];
        $base['collection'] = str_replace('{site}', (string) $selection->siteId, $collection);
        return $base;
    }

    /**
     * A value corpus's config with its source profile's scope filled in where
     * it sets none of its own.
     *
     * @param array<string,mixed> $config
     * @param array<string,array<string,mixed>> $configs every profile's config
     * @return array<string,mixed>
     */
    private static function withSourceScope(string $name, array $config, array $configs): array
    {
        $sourceName = is_array($config['values_of'] ?? null) ? (string) ($config['values_of']['profile'] ?? '') : '';
        $source = $configs[$sourceName] ?? null;
        if ($source === null) {
            throw new \InvalidArgumentException(sprintf('values_of in profile "%s" names no configured profile.', $name));
        }
        if (($config['template_id'] ?? null) === null && ($config['item_set_id'] ?? null) === null) {
            $config['template_id'] = $source['template_id'] ?? null;
            $config['item_set_id'] = $source['item_set_id'] ?? null;
            if (isset($source['site_id']) && !isset($config['site_id'])) {
                $config['site_id'] = $source['site_id'];
            }
            if (isset($source['extra_sources'])) {
                $config['extra_sources'] = $source['extra_sources'];
            }
            // A value corpus goes dormant with its source.
            $config['optional'] = ($config['optional'] ?? false) || !empty($source['optional']);
        }
        return $config;
    }

    public function has(string $name): bool
    {
        return isset($this->profiles[$name]);
    }

    /**
     * Resolve a profile. Only null/empty means "default"; an explicit unknown
     * name is rejected so jobs and public requests can never rebuild/search the
     * first corpus by accident.
     */
    public function get(?string $name): ?SearchProfile
    {
        if ($name !== null && $name !== '') {
            return $this->profiles[$name] ?? null;
        }
        return $this->default();
    }

    public function default(): ?SearchProfile
    {
        foreach ($this->profiles as $profile) {
            return $profile;
        }
        return null;
    }

    /** @return array<string,SearchProfile> */
    public function all(): array
    {
        return $this->profiles;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->profiles);
    }

    /** @return list<string> the value corpora's names */
    public function valueCorpora(): array
    {
        return $this->valueCorporaOf(null);
    }

    /** @return list<string> the value corpora built from a profile's records (null: every one) */
    public function valueCorporaOf(?string $source): array
    {
        $names = [];
        foreach ($this->profiles as $name => $profile) {
            if ($profile->isValueCorpus() && ($source === null || ($profile->valuesOf()['profile'] ?? null) === $source)) {
                $names[] = (string) $name;
            }
        }
        return $names;
    }

    /**
     * The configured profiles, without the sites' generated corpora: what a
     * site's selection may list.
     *
     * @return list<SearchProfile>
     */
    public function configured(): array
    {
        return array_values(array_filter(
            $this->profiles,
            fn(SearchProfile $profile): bool => !$this->isSiteCorpus($profile),
        ));
    }

    /** Whether a profile is a site's generated corpus. */
    public function isSiteCorpus(SearchProfile $profile): bool
    {
        return isset($this->siteCorpora[$profile->name()]);
    }

    /** A site's own corpus, when its selection enables one and the base is active. */
    public function siteCorpus(int $siteId): ?SearchProfile
    {
        $name = SiteSelection::corpusName($siteId);
        return isset($this->siteCorpora[$name]) ? $this->profiles[$name] : null;
    }

    /** The site's saved selection, or null while it follows the module's default. */
    public function selection(?string $slug): ?SiteSelection
    {
        return $slug !== null ? ($this->selections[$slug] ?? null) : null;
    }

    /**
     * The site whose corpora a site searches: itself, unless nobody gave it
     * any (no saved selection, no profile that names it) and it is a
     * translation of a site that has some. AMIRA in French then follows the
     * selection saved for AMIRA, and a translated ICDL searches ICDL's corpora
     * rather than AMIRA's. A selection saved for the translation itself wins.
     */
    public function corporaSite(?string $slug): ?string
    {
        if ($slug === null || isset($this->claimedSites[$slug])) {
            return $slug;
        }
        foreach ($this->languageGroups[$slug] ?? [] as $other) {
            if (isset($this->claimedSites[$other])) {
                return $other;
            }
        }
        return $slug;
    }

    /**
     * The corpora a site's federated surfaces show (the header bar, the results
     * page's tabs, the merged stream):
     *
     *   1. its saved selection, with its own corpus first;
     *   2. else, when some configured profile names the site in `sites`, those
     *      (none, while its corpora are dormant);
     *   3. else those that name no site.
     *
     * A translation nobody gave corpora follows its original ({@see corporaSite()}).
     *
     * AMIRA's corpora name none; the ICDL corpora name `icdl`, so neither site
     * ever searches the other's. A selected value corpus is listed only with
     * its source, whose tab its cards open.
     *
     * @return list<SearchProfile>
     */
    public function forSite(?string $slug): array
    {
        $slug = $this->corporaSite($slug);
        $selection = $this->selection($slug);
        if ($selection !== null) {
            $chosen = array_flip($selection->profiles);
            $list = [];
            $own = $selection->ownCorpus ? $this->siteCorpus($selection->siteId) : null;
            if ($own !== null) {
                $list[] = $own;
            }
            foreach ($this->profiles as $name => $profile) {
                if (isset($chosen[$name]) && !$this->isSiteCorpus($profile)) {
                    $list[] = $profile;
                }
            }
            $names = array_flip(array_map(static fn(SearchProfile $p): string => $p->name(), $list));
            return array_values(array_filter(
                $list,
                static fn(SearchProfile $p): bool => !$p->isValueCorpus() || isset($names[$p->valuesOf()['profile'] ?? '']),
            ));
        }
        $claimed = $slug !== null && isset($this->claimedSites[$slug]);
        return array_values(array_filter(
            $this->profiles,
            fn(SearchProfile $profile): bool => !$this->isSiteCorpus($profile) && ($claimed
                ? in_array($slug, $profile->sites(), true)
                : $profile->sites() === []),
        ));
    }

    /**
     * The corpora a site's merged list draws from, in order:
     *
     *   1. with a saved selection, the selected corpora: those its
     *      `site_union_profiles` entry names first, then any the entry could
     *      not know of (its own corpus, one of another site's or of the default
     *      pool). A corpus the config gives this site but its entry leaves out
     *      stays out, as the config asks;
     *   2. else its `site_union_profiles` entry, when it has one;
     *   3. else the shared `union_profiles` (or every corpus) limited to the
     *      site's corpora, so a site that claims its own corpora (ICDL) never
     *      merges AMIRA's and AMIRA never merges the ICDL ones.
     *
     * A value corpus is never merged by default, and a corpus of the default
     * pool only where `union_profiles` merges it on AMIRA: the term corpora
     * keep their tabs. A site whose corpora are all of that sort merges its
     * record corpora rather than nothing. A translation merges what the site it
     * follows merges ({@see corporaSite()}).
     *
     * @param list<string> $shared the `union_profiles` config
     * @param array<string,list<string>> $siteUnions the `site_union_profiles` config
     * @return list<string>
     */
    public function unionNames(?string $site, array $shared, array $siteUnions): array
    {
        $slug = $this->corporaSite($site);
        $override = $siteUnions[$slug ?? ''] ?? null;
        $selection = $this->selection($slug);
        if ($override !== null && $selection === null) {
            return array_values($override);
        }
        $own = $this->forSite($site);
        $names = static fn(array $profiles): array => array_values(array_map(
            static fn(SearchProfile $p): string => $p->name(),
            $profiles,
        ));
        if (!$this->claimsSite($site)) {
            return $shared === []
                ? $names($own)
                : array_values(array_filter($shared, static fn(string $name): bool => in_array($name, $names($own), true)));
        }
        $records = array_filter($own, static fn(SearchProfile $p): bool => !$p->isValueCorpus());
        $merged = $names(array_filter($records, fn(SearchProfile $p): bool => match (true) {
            $p->sites() === [] => $shared === [] || in_array($p->name(), $shared, true),
            $override !== null && !$this->isSiteCorpus($p) => !in_array($slug, $p->sites(), true),
            default => true,
        }));
        if ($override !== null) {
            $merged = [...array_values(array_intersect($override, $names($own))), ...array_values(array_diff($merged, $override))];
        }
        return $merged !== [] ? $merged : $names($records);
    }

    /**
     * These profiles without a site's own corpus when the corpus it is
     * narrowed from is there too: it holds only records the other one also
     * holds, so a surface that lists records of both would list them twice.
     *
     * @param list<SearchProfile> $profiles
     * @return list<SearchProfile>
     */
    public function withoutContained(array $profiles): array
    {
        $names = array_map(static fn(SearchProfile $p): string => $p->name(), $profiles);
        if ($this->siteCorpusBase === null || !in_array($this->siteCorpusBase, $names, true)) {
            return $profiles;
        }
        return array_values(array_filter($profiles, fn(SearchProfile $p): bool => !$this->isSiteCorpus($p)));
    }

    /**
     * Whether a page block of this corpus may render on a site: a corpus of no
     * site renders anywhere (as it always has); a corpus of particular sites
     * renders on those its config names and on those that selected it; a
     * site's own corpus, on that site only.
     */
    public function allowedOnSite(SearchProfile $profile, string $slug): bool
    {
        if ($this->isSiteCorpus($profile)) {
            return in_array($profile, $this->forSite($slug), true);
        }
        if ($profile->sites() === [] || in_array($slug, $profile->sites(), true)) {
            return true;
        }
        return in_array($profile, $this->forSite($slug), true);
    }

    /**
     * Whether the site has corpora of its own: a saved selection, or a
     * configured profile, dormant or not, that names it or the site it
     * translates ({@see corporaSite()}).
     */
    public function claimsSite(?string $slug): bool
    {
        $slug = $this->corporaSite($slug);
        return $slug !== null && isset($this->claimedSites[$slug]);
    }

    /**
     * Site slugs claimed by any configured profile (active or dormant), in
     * config order, then those with a saved selection, by site id.
     *
     * @return list<string>
     */
    public function claimedSites(): array
    {
        return array_values(array_map('strval', array_keys($this->claimedSites)));
    }

    /**
     * Active profiles partitioned by site for admin screens and per-site
     * reindexing: the unscoped default group first (`key: 'default'`,
     * `slug: null`), followed by one group per claimed site slug that has at
     * least one active profile.
     *
     * @return list<array{key:string,slug:?string,profiles:list<SearchProfile>}>
     */
    public function siteGroups(): array
    {
        $groups = [];
        $unscoped = $this->forSite(null);
        if ($unscoped !== []) {
            $groups[] = ['key' => 'default', 'slug' => null, 'profiles' => $unscoped];
        }
        foreach ($this->claimedSites() as $slug) {
            $own = $this->forSite($slug);
            if ($own !== []) {
                $groups[] = ['key' => $slug, 'slug' => $slug, 'profiles' => $own];
            }
        }
        return $groups;
    }
}
