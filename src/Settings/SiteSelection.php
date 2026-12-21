<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/**
 * The corpora an administrator chose for one Omeka site, under Sites → {site}
 * → DRE Search: the configured profiles ticked there, and whether the site has
 * a corpus of its own research items ({@see ProfileRegistry::forSite()},
 * docs/site-corpora.md).
 *
 * Stored in Omeka's `site_setting` table under {@see SETTING}, so it belongs to
 * the site id: a new slug or a host of the site's own changes nothing, and
 * deleting the site deletes the row. The slug is read with it, from `site`, to
 * match the slug the public routes and the `?site=` parameter carry.
 */
final class SiteSelection
{
    /** The `site_setting` id. Omeka lowercases setting ids; this one already is. */
    public const SETTING = 'dre_search_corpora';

    /** A site's own corpus is named after the site id, never its slug. */
    private const CORPUS_PREFIX = 'site_items_';

    /** @param list<string> $profiles profile names, in no meaningful order */
    public function __construct(
        public readonly int $siteId,
        public readonly string $slug,
        public readonly array $profiles,
        public readonly bool $ownCorpus,
    ) {
        if ($siteId <= 0) {
            throw new \InvalidArgumentException('A site selection needs a positive site id.');
        }
    }

    /**
     * A selection from its stored JSON, or null when the row holds anything
     * else: the site then follows the module's default, as if nobody had
     * saved one, rather than searching nothing.
     */
    public static function fromStored(int $siteId, string $slug, mixed $raw): ?self
    {
        $value = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($value) || !is_array($value['profiles'] ?? null) || $siteId <= 0 || $slug === '') {
            return null;
        }
        $profiles = [];
        foreach ($value['profiles'] as $name) {
            if (is_string($name) && preg_match('/^[a-z][a-z0-9_]*$/', $name) === 1) {
                $profiles[$name] = true;
            }
        }
        return new self($siteId, $slug, array_keys($profiles), ($value['own_corpus'] ?? false) === true);
    }

    /** @return array{profiles:list<string>,own_corpus:bool} what {@see fromStored()} reads */
    public function toStored(): array
    {
        return ['profiles' => array_values($this->profiles), 'own_corpus' => $this->ownCorpus];
    }

    /** The profile name of a site's own research-items corpus. */
    public static function corpusName(int $siteId): string
    {
        return self::CORPUS_PREFIX . $siteId;
    }

    /** The site id a generated corpus name stands for, or null for any other name. */
    public static function siteOfCorpus(string $name): ?int
    {
        if (preg_match('/^' . self::CORPUS_PREFIX . '([1-9][0-9]*)$/', $name, $m) !== 1) {
            return null;
        }
        return (int) $m[1];
    }
}
