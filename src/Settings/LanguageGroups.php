<?php

declare(strict_types=1);

namespace DRESearch\Settings;

/**
 * Which sites are translations of each other: the groups the
 * Internationalisation module keeps in one global setting. AMIRA in French is
 * a site of its own over the same records, so it searches what AMIRA searches
 * ({@see ProfileRegistry::corporaSite()}).
 *
 * Without that module there is no group and every site stands alone, as
 * before. No slug is ever named here: DRE-theme's SiteChrome::groupOf() reads
 * the same setting the same way.
 */
final class LanguageGroups
{
    /** The module's global setting: site slug => the slugs of its group, itself included. */
    public const SETTING = 'internationalisation_site_groups';

    /**
     * The setting as slug => list of slugs. A group is stored either as a list
     * of slugs or as an array keyed by them; anything else is no group.
     *
     * @return array<string,list<string>>
     */
    public static function fromSetting(mixed $setting): array
    {
        $groups = [];
        foreach (is_array($setting) ? $setting : [] as $slug => $group) {
            if (!is_array($group) || $group === []) {
                continue;
            }
            $slugs = is_array(reset($group)) ? array_keys($group) : array_filter($group, 'is_scalar');
            $groups[(string) $slug] = array_values(array_map('strval', $slugs));
        }
        return $groups;
    }
}
