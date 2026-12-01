<?php

declare(strict_types=1);

namespace DRESearch\Service\Search;

use DRESearch\Indexer\OmekaSourceRepository;
use DRESearch\Search\BlockScopeResolver;
use DRESearch\Search\ResourceScopeResolver;
use DRESearch\Settings\ProfileRegistry;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;

final class BlockScopeResolverFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): BlockScopeResolver
    {
        $connection = $container->get('Omeka\Connection');
        $profile = $container->get(ProfileRegistry::class)->get(ResourceScopeResolver::PROFILE);

        $resources = new ResourceScopeResolver(
            // Through the API, so the current user's visibility applies: a
            // private project is "not found" to a visitor.
            static function (int $id) use ($container): ?array {
                try {
                    $item = $container->get('Omeka\ApiManager')->read('items', $id)->getContent();
                } catch (\Omeka\Api\Exception\NotFoundException | \Omeka\Api\Exception\PermissionDeniedException) {
                    return null;
                }
                if (!$item instanceof \Omeka\Api\Representation\ItemRepresentation) {
                    return null;
                }
                return [
                    'class' => $item->resourceClass()?->term(),
                    'item_sets' => array_map('intval', array_keys($item->itemSets())),
                ];
            },
            // The title the indexer writes into project_s, by the same code.
            static function (int $id) use ($connection, $profile): string {
                if ($profile === null) {
                    return '';
                }
                return (new OmekaSourceRepository($connection, $profile))->publicTitles([$id])[$id] ?? '';
            },
            $profile?->itemSet('project'),
        );

        // A visitor may use a block only on a page they can see. A public page
        // of a public site is settled by one query; anything else (an editor
        // previewing a draft) is asked of the API as the current user, which
        // applies the visibility Omeka gives the page itself.
        $pageVisible = static function (int $pageId) use ($connection, $container): bool {
            $public = $connection->executeQuery(
                'SELECT 1 FROM site_page sp JOIN site s ON s.id = sp.site_id'
                . ' WHERE sp.id = :id AND sp.is_public = 1 AND s.is_public = 1',
                ['id' => $pageId],
            )->fetchOne();
            if ($public !== false) {
                return true;
            }
            try {
                $container->get('Omeka\ApiManager')->read('site_pages', $pageId);
                return true;
            } catch (\Omeka\Api\Exception\NotFoundException | \Omeka\Api\Exception\PermissionDeniedException) {
                return false;
            }
        };

        return new BlockScopeResolver($connection, $resources, $pageVisible);
    }
}
