<?php

declare(strict_types=1);

namespace DRESearch\Service\View\Helper;

use DRESearch\Search\TypesenseClientProvider;
use DRESearch\View\Helper\SearchBar;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;

/**
 * The header bar renders on every page, and needs only whether search is
 * configured: the connection provider answers that from settings alone,
 * without the search proxy, its readiness gate and cache, or the profile
 * registry (every profile, validated).
 */
final class SearchBarFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): SearchBar
    {
        // The sites some profile claims, read straight from the config: this
        // helper renders on every page and skips the validated registry.
        $sites = [];
        $config = $container->has('Config') ? $container->get('Config') : [];
        foreach ((array) ($config['dre_search']['profiles'] ?? []) as $profile) {
            foreach ((array) (is_array($profile) ? ($profile['sites'] ?? []) : []) as $site) {
                if (is_string($site)) {
                    $sites[$site] = true;
                }
            }
        }
        return new SearchBar(
            $container->get(TypesenseClientProvider::class)->isConfigured(),
            array_keys($sites),
        );
    }
}
