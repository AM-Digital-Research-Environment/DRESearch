<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use PHPUnit\Framework\TestCase;

/**
 * Corpora claimed by one site (ICDL), dormant until their ids are configured,
 * and value corpora built from another corpus's values.
 */
final class ProfileSitesTest extends TestCase
{
    /** @return array<string,array<string,mixed>> */
    private function shipped(): array
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        return $config['dre_search']['profiles'];
    }

    public function testTheIcdlCorporaShipDormant(): void
    {
        $registry = ProfileRegistry::fromArray($this->shipped());
        foreach (['icdl_bibliography', 'icdl_gdo_events', 'icdl_people', 'icdl_subjects'] as $name) {
            self::assertFalse($registry->has($name), "{$name} waits for its item set.");
        }
        self::assertTrue($registry->claimsSite('icdl'), 'A dormant corpus still claims its site.');
        self::assertSame([], $registry->forSite('icdl'), 'The ICDL site then searches nothing, never AMIRA.');
    }

    public function testConfiguredIcdlCorporaStayOnTheirSite(): void
    {
        $profiles = $this->shipped();
        $profiles['icdl_bibliography']['item_set_id'] = 9001;
        $profiles['icdl_gdo_events']['item_set_id'] = 9002;
        $registry = ProfileRegistry::fromArray($profiles);

        $names = static fn(array $list): array => array_map(static fn(SearchProfile $p): string => $p->name(), $list);
        self::assertSame(
            ['icdl_bibliography', 'icdl_gdo_events', 'icdl_people', 'icdl_subjects'],
            $names($registry->forSite('icdl')),
        );
        foreach ([null, 'amira', 'unknown'] as $site) {
            $amira = $names($registry->forSite($site));
            self::assertContains('research_items', $amira);
            self::assertSame([], array_values(array_filter($amira, static fn(string $n): bool => str_starts_with($n, 'icdl_'))));
        }
    }

    public function testAValueCorpusTakesItsSourcesScope(): void
    {
        $profiles = $this->shipped();
        $profiles['icdl_bibliography']['item_set_id'] = 9001;
        $people = ProfileRegistry::fromArray($profiles)->get('icdl_people');

        self::assertNotNull($people);
        self::assertTrue($people->isValueCorpus());
        self::assertSame(9001, $people->itemSetId());
        self::assertNull($people->templateId());
        self::assertSame(
            ['profile' => 'icdl_bibliography', 'property' => 'dcterms:creator', 'facet' => 'creator_ss'],
            $people->valuesOf(),
        );
    }

    public function testAValueCorpusMustNameAFacetOfItsSource(): void
    {
        $profiles = $this->shipped();
        $profiles['icdl_bibliography']['item_set_id'] = 9001;
        $profiles['icdl_people']['values_of']['facet'] = 'nonexistent_ss';

        $this->expectException(\InvalidArgumentException::class);
        ProfileRegistry::fromArray($profiles);
    }

    public function testOnlyTheValueKindTakesValuesOf(): void
    {
        $profiles = $this->shipped();
        $definition = $profiles['research_items'];
        $definition['values_of'] = ['profile' => 'research_publications', 'property' => 'dcterms:creator', 'facet' => 'creator_ss'];

        $this->expectException(\InvalidArgumentException::class);
        SearchProfile::fromArray('research_items', $definition);
    }

    /**
     * The merged stream: a site's own `site_union_profiles` entry, else the
     * shared `union_profiles` limited to the site's corpora.
     */
    public function testEachSiteMergesOnlyItsOwnCorpora(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $profiles = $this->shipped();
        $profiles['icdl_bibliography']['item_set_id'] = 9001;
        $profiles['icdl_gdo_events']['item_set_id'] = 9002;
        $registry = ProfileRegistry::fromArray($profiles);
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        $connection = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $shared = array_values($config['dre_search']['federated']['union_profiles']);
        $proxy = new \DRESearch\Search\SearchProxy(
            new \DRESearch\Search\TypesenseClientProvider('', 0, 'http', ''),
            $registry,
            new \DRESearch\Search\BlockScopeResolver($connection),
            $logger,
            [...$shared, 'icdl_bibliography'],
            null,
            null,
            [],
            $config['dre_search']['federated']['site_union_profiles'],
        );
        $names = (new \ReflectionMethod($proxy, 'unionNames'))->getClosure($proxy);

        self::assertSame(['icdl_bibliography', 'icdl_gdo_events'], $names('icdl'));
        self::assertSame($shared, $names(null), 'A stray ICDL name in union_profiles stays off AMIRA.');
        self::assertSame($shared, $names('amira'));
    }

    public function testAProfileThatIsNotOptionalStillNeedsAScope(): void
    {
        $definition = $this->shipped()['icdl_gdo_events'];
        unset($definition['optional']);

        $this->expectException(\InvalidArgumentException::class);
        SearchProfile::fromArray('icdl_gdo_events', $definition);
    }
}
