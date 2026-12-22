<?php

declare(strict_types=1);

namespace DRESearch\Service;

use DRESearch\Settings\LanguageGroups;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SiteSelectionStore;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;

/**
 * Builds the ProfileRegistry from `dre_search.profiles`, so every search corpus
 * (and its facet / index mapping) is overridable via config/local.config.php,
 * and from the corpora each site's administrators chose (one query over
 * `site_setting`; docs/site-corpora.md). A site's translations, which the
 * Internationalisation module groups with it, follow that choice.
 */
final class ProfileRegistryFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): ProfileRegistry
    {
        $config = $container->get('Config')['dre_search'] ?? [];
        $selections = $container->has('Omeka\Connection')
            ? (new SiteSelectionStore($container->get('Omeka\Connection')))->all()
            : [];
        $groups = $container->has('Omeka\Settings')
            ? $container->get('Omeka\Settings')->get(LanguageGroups::SETTING, [])
            : [];
        $siteCorpus = $config['site_corpus'] ?? null;
        return ProfileRegistry::fromArray(
            $config['profiles'] ?? [],
            $selections,
            is_array($siteCorpus) ? $siteCorpus : null,
            LanguageGroups::fromSetting($groups),
        );
    }
}
