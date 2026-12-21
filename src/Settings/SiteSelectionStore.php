<?php

declare(strict_types=1);

namespace DRESearch\Settings;

use Doctrine\DBAL\Connection;

/**
 * Reads and writes every site's {@see SiteSelection} in `site_setting`, as
 * Omeka's own site settings would (the value json_encode()d).
 *
 * Read in one query for all sites when the profile registry is built, joined
 * to `site` for each one's current slug; written from the site's admin screen.
 * Raw SQL rather than Omeka's site-settings service, which answers for one
 * target site at a time and is not set on admin routes.
 */
final class SiteSelectionStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<SiteSelection> every site that saved a selection, by site id */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.slug, ss.value FROM site_setting ss JOIN site s ON s.id = ss.site_id'
            . ' WHERE ss.id = ? ORDER BY s.id',
            [SiteSelection::SETTING],
        );
        $selections = [];
        foreach ($rows as $row) {
            $selection = SiteSelection::fromStored((int) $row['id'], (string) $row['slug'], $row['value']);
            if ($selection !== null) {
                $selections[] = $selection;
            }
        }
        return $selections;
    }

    public function save(SiteSelection $selection): void
    {
        $this->connection->transactional(function (Connection $connection) use ($selection): void {
            $connection->delete('site_setting', ['id' => SiteSelection::SETTING, 'site_id' => $selection->siteId]);
            $connection->insert('site_setting', [
                'id'      => SiteSelection::SETTING,
                'site_id' => $selection->siteId,
                'value'   => json_encode($selection->toStored(), JSON_THROW_ON_ERROR),
            ]);
        });
    }

    /** Hand the site back to the module's default. */
    public function clear(int $siteId): void
    {
        $this->connection->delete('site_setting', ['id' => SiteSelection::SETTING, 'site_id' => $siteId]);
    }
}
