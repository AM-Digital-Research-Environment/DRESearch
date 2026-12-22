<?php

declare(strict_types=1);

namespace DRESearch\Search;

use Doctrine\DBAL\Connection;

/**
 * The language of the site a federated call names (`?site=`).
 *
 * The API routes sit outside every site, so Omeka never applies a site's
 * locale to them: without this, the corpus names in the header bar's
 * suggestions and on the merged results came in the installation's language on
 * a site that has another. The locale is read from the site's settings, never
 * from the request: a locale names the catalogue file Omeka loads.
 */
final class SiteLocales
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** The site's own locale, or null when it has none: the translator's current one then applies. */
    public function of(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }
        try {
            $raw = $this->connection->fetchOne(
                'SELECT ss.value FROM site_setting ss JOIN site s ON s.id = ss.site_id WHERE ss.id = ? AND s.slug = ?',
                ['locale', $slug],
            );
        } catch (\Throwable) {
            // A label in the wrong language is better than no suggestions.
            return null;
        }
        $locale = is_string($raw) ? json_decode($raw, true) : null;
        return is_string($locale) && $locale !== '' ? $locale : null;
    }
}
