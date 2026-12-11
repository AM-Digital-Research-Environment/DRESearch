<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/**
 * The set of search profiles (corpora) the module exposes, built from
 * `dre_search.profiles` config. The first profile is the default — used when a
 * request or block omits an explicit profile name (back-compat with the
 * single-corpus era, where everything was "research items").
 *
 * Two things are settled here, before any profile is built:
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
 */
final class ProfileRegistry
{
    /** @var array<string,SearchProfile> */
    private readonly array $profiles;

    /** @var array<string,true> site slugs some configured profile names, dormant or not */
    private readonly array $claimedSites;

    /**
     * @param array<string,SearchProfile> $profiles
     * @param list<string> $claimedSites site slugs named by profiles, including dormant ones
     */
    public function __construct(array $profiles, array $claimedSites = [])
    {
        $this->profiles = $profiles;
        $claimed = [];
        foreach ($profiles as $profile) {
            foreach ($profile->sites() as $site) {
                $claimed[$site] = true;
            }
        }
        foreach ($claimedSites as $site) {
            $claimed[(string) $site] = true;
        }
        $this->claimedSites = $claimed;
    }

    public static function fromArray(array $profilesConfig): self
    {
        $configs = [];
        foreach ($profilesConfig as $name => $config) {
            if (!is_array($config)) {
                throw new \InvalidArgumentException(sprintf('Search profile "%s" must be an object.', (string) $name));
            }
            $configs[(string) $name] = $config;
        }
        $profiles = [];
        $collections = [];
        $claimedSites = [];
        foreach ($configs as $name => $config) {
            foreach ((array) ($config['sites'] ?? []) as $site) {
                $claimedSites[] = (string) $site;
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
        return new self($profiles, $claimedSites);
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

    /**
     * The corpora a site's federated surfaces show (the header bar, the results
     * page's tabs, the merged stream): those that name the site in `sites`
     * when some profile claims it (none, while its corpora are dormant), else
     * those that name no site. AMIRA's corpora name none; the ICDL corpora name
     * `icdl`, so neither site ever searches the other's.
     *
     * @return list<SearchProfile>
     */
    public function forSite(?string $slug): array
    {
        $claimed = $slug !== null && isset($this->claimedSites[$slug]);
        return array_values(array_filter(
            $this->profiles,
            static fn(SearchProfile $profile): bool => $claimed
                ? in_array($slug, $profile->sites(), true)
                : $profile->sites() === [],
        ));
    }

    /** Whether some configured profile, dormant or not, names the site. */
    public function claimsSite(?string $slug): bool
    {
        return $slug !== null && isset($this->claimedSites[$slug]);
    }

    /**
     * Site slugs claimed by any configured profile (active or dormant), in
     * config order.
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
