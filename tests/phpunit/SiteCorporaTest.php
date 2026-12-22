<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\DriverManager;
use DRESearch\Search\BlockScopeResolver;
use DRESearch\Search\SearchProxy;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use DRESearch\Settings\SiteSelection;
use DRESearch\Settings\SiteSelectionStore;
use DRESearch\Settings\SourcePredicate;
use PHPUnit\Framework\TestCase;

/**
 * The corpora an administrator chooses per site, and a site's own generated
 * research-items corpus (docs/site-corpora.md): the config stays the default,
 * a saved selection replaces it, and sites stay apart by site id.
 */
final class SiteCorporaTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $config;

    protected function setUp(): void
    {
        $this->config = (require dirname(__DIR__, 2) . '/config/module.config.php')['dre_search'];
    }

    /** @param list<SiteSelection> $selections */
    private function registry(array $selections = [], ?array $siteCorpus = null): ProfileRegistry
    {
        return ProfileRegistry::fromArray($this->config['profiles'], $selections, $siteCorpus ?? $this->config['site_corpus']);
    }

    /** @param list<SearchProfile> $profiles @return list<string> */
    private static function names(array $profiles): array
    {
        return array_map(static fn(SearchProfile $p): string => $p->name(), $profiles);
    }

    public function testASiteWithoutASelectionFollowsTheConfig(): void
    {
        $plain = ProfileRegistry::fromArray($this->config['profiles']);
        $registry = $this->registry();
        foreach (['amira', 'icdl', 'liberia', null] as $site) {
            self::assertSame(self::names($plain->forSite($site)), self::names($registry->forSite($site)));
        }
        self::assertNull($registry->selection('liberia'));
        self::assertFalse($registry->claimsSite('liberia'));
    }

    public function testASavedSelectionReplacesTheDefaultWithTheSitesOwnCorpusFirst(): void
    {
        $registry = $this->registry([new SiteSelection(4, 'wm2w', ['research_people', 'research_items'], true)]);

        // Config order for the chosen corpora, the site's own first.
        self::assertSame(['site_items_4', 'research_items', 'research_people'], self::names($registry->forSite('wm2w')));
        self::assertTrue($registry->claimsSite('wm2w'));
        self::assertContains('wm2w', $registry->claimedSites());

        // Nobody else lists the site's corpus; AMIRA's default pool is unchanged.
        foreach ([null, 'amira', 'icdl', 'liberia'] as $site) {
            self::assertNotContains('site_items_4', self::names($registry->forSite($site)));
        }
        self::assertContains('research_items', self::names($registry->forSite('amira')));
        self::assertSame(
            ['icdl_bibliography', 'icdl_gdo_events', 'icdl_people', 'icdl_subjects'],
            self::names($registry->forSite('icdl')),
        );
        self::assertSame('research_items', $registry->default()?->name(), 'The first configured corpus stays the default.');
    }

    public function testASelectionOverridesAConfiguredClaim(): void
    {
        $registry = $this->registry([new SiteSelection(3, 'icdl', ['icdl_bibliography'], false)]);
        self::assertSame(['icdl_bibliography'], self::names($registry->forSite('icdl')));
    }

    public function testAnEmptySelectionSearchesNothing(): void
    {
        $registry = $this->registry([new SiteSelection(2, 'liberia', [], false)]);
        self::assertSame([], $registry->forSite('liberia'));
        self::assertTrue($registry->claimsSite('liberia'), 'Never the default pool instead.');
    }

    public function testAValueCorpusIsListedOnlyWithItsSource(): void
    {
        $alone = $this->registry([new SiteSelection(2, 'liberia', ['icdl_people'], false)]);
        self::assertSame([], self::names($alone->forSite('liberia')));

        $paired = $this->registry([new SiteSelection(2, 'liberia', ['icdl_people', 'icdl_bibliography'], false)]);
        self::assertSame(['icdl_bibliography', 'icdl_people'], self::names($paired->forSite('liberia')));
    }

    public function testUnknownAndGeneratedNamesInASelectionAreIgnored(): void
    {
        $registry = $this->registry([
            new SiteSelection(4, 'wm2w', [], true),
            new SiteSelection(2, 'liberia', ['research_items', 'retired_corpus', 'site_items_4'], false),
        ]);
        self::assertSame(['research_items'], self::names($registry->forSite('liberia')), 'Another site\'s corpus is never selectable.');
        self::assertNotContains('site_items_4', self::names($registry->configured()));
        self::assertTrue($registry->has('site_items_4'));
    }

    /**
     * The generated corpus: the base profile's mapping and scope, narrowed to
     * the site's items by site id, on an alias of its own; never the base's
     * restricted full text.
     */
    public function testASitesOwnCorpusIsTheBaseProfileNarrowedToTheSite(): void
    {
        $profiles = $this->config['profiles'];
        $profiles['research_items']['restricted_fulltext']['item_sets'] = [27724];
        $registry = ProfileRegistry::fromArray($profiles, [new SiteSelection(4, 'wm2w', [], true)], $this->config['site_corpus']);

        $corpus = $registry->siteCorpus(4);
        $base = $registry->get('research_items');
        self::assertNotNull($corpus);
        self::assertNotNull($base);
        self::assertTrue($registry->isSiteCorpus($corpus));
        self::assertFalse($registry->isSiteCorpus($base));
        self::assertSame('site_items_4', $corpus->name());
        self::assertSame('dre_site_4_items_current', $corpus->collection());
        self::assertSame('Research items', $corpus->label());
        self::assertSame('item', $corpus->kind());
        self::assertSame(['wm2w'], $corpus->sites());
        self::assertSame(4, $corpus->siteId());
        self::assertSame($base->templateId(), $corpus->templateId());
        self::assertSame($base->fieldNames(), $corpus->fieldNames());
        self::assertSame(array_keys($base->all()), array_keys($corpus->all()));
        self::assertTrue($base->restrictedFulltextEnabled());
        self::assertFalse($corpus->restrictedFulltextEnabled(), 'A generated corpus never widens private-text discovery.');
        self::assertNull($registry->siteCorpus(2));

        $sql = SourcePredicate::compile($corpus, static fn(string $term): ?int => null);
        self::assertSame(
            '(resource_template_id = ' . $base->templateId() . ' AND id IN (SELECT item_id FROM item_site WHERE site_id = 4))',
            $sql,
        );
    }

    public function testSiteCorporaCanBeTurnedOff(): void
    {
        $registry = ProfileRegistry::fromArray($this->config['profiles'], [new SiteSelection(4, 'wm2w', ['research_items'], true)]);
        self::assertNull($registry->siteCorpus(4));
        self::assertSame(['research_items'], self::names($registry->forSite('wm2w')));
    }

    public function testAProfileNamedLikeASiteCorpusIsRefused(): void
    {
        $profiles = $this->config['profiles'];
        $profiles['site_items_9'] = $profiles['research_items'];
        $profiles['site_items_9']['collection'] = 'other_current';

        $this->expectException(\InvalidArgumentException::class);
        ProfileRegistry::fromArray($profiles);
    }

    public function testTheBaseMustBeARecordCorpus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->registry([new SiteSelection(4, 'wm2w', [], true)], ['base' => 'icdl_people'] + $this->config['site_corpus']);
    }

    public function testTheAliasPatternMustNameTheSite(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->registry([new SiteSelection(4, 'wm2w', [], true)], ['collection' => 'dre_site_items_current'] + $this->config['site_corpus']);
    }

    /**
     * The merged stream of a site with a selection: its own corpus and any
     * corpus of particular sites, but a corpus of the default pool only where
     * union_profiles merges it on AMIRA (term corpora keep their tabs).
     */
    public function testTheMergedStreamOfASelection(): void
    {
        $registry = $this->registry([
            new SiteSelection(4, 'wm2w', ['research_items', 'research_subjects', 'icdl_bibliography', 'icdl_people'], true),
        ]);
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        $proxy = new SearchProxy(
            new TypesenseClientProvider('', 0, 'http', ''),
            $registry,
            new BlockScopeResolver(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])),
            $logger,
            array_values($this->config['federated']['union_profiles']),
            null,
            null,
            [],
            $this->config['federated']['site_union_profiles'],
        );
        $names = fn(string $site): array => $this->unionNames($registry, $site);

        self::assertSame(['site_items_4', 'research_items', 'icdl_bibliography'], $names('wm2w'));
        self::assertSame(array_values($this->config['federated']['union_profiles']), $names('amira'));

        // A corpus outside the site's selection is refused on its page.
        $this->expectException(\DRESearch\Search\Exception\RequestValidationException::class);
        $proxy->searchAll('research_people', ['q' => 'test'], null, 'wm2w');
    }

    /**
     * The corpora ICDL's site merges once $chosen are ticked for it.
     *
     * @param list<string> $chosen
     * @return list<string>
     */
    private function merged(array $chosen, bool $own = false): array
    {
        return $this->unionNames($this->registry([new SiteSelection(4, 'icdl', $chosen, $own)]), 'icdl');
    }

    /**
     * A saved selection decides what a site merges, even for a site the config
     * lists in `site_union_profiles`: a corpus ticked there used to be missing
     * from the merged list, and one unticked still in it.
     */
    public function testASelectionDecidesTheMergedStreamOfASiteWithItsOwnEntry(): void
    {
        self::assertSame(['icdl_bibliography', 'icdl_gdo_events'], $this->unionNames($this->registry([]), 'icdl'));
        self::assertSame(['icdl_bibliography', 'research_items'], $this->merged(['research_items', 'icdl_bibliography']));
        self::assertSame(['icdl_bibliography', 'site_items_4'], $this->merged(['icdl_bibliography'], true));
        self::assertSame(['icdl_gdo_events'], $this->merged(['icdl_gdo_events']), 'An unticked corpus is not merged.');
        self::assertSame(['research_subjects'], $this->merged(['research_subjects']), 'Never an empty list.');
    }

    /**
     * A site's own corpus holds only records its base corpus holds too, so a
     * list of both would show each of them twice.
     */
    public function testAListOfBothTheBaseAndTheSitesCorpusLeavesTheNarrowerOut(): void
    {
        $registry = $this->registry([new SiteSelection(4, 'wm2w', ['research_items', 'research_people'], true)]);
        $names = static fn(array $profiles): array => array_map(static fn($p): string => $p->name(), $profiles);
        $all = $registry->forSite('wm2w');
        self::assertSame(['site_items_4', 'research_items', 'research_people'], $names($all));
        self::assertSame(['research_items', 'research_people'], $names($registry->withoutContained($all)));
        // Alone (the base unticked, or paused), it stays.
        self::assertSame(['site_items_4', 'research_people'], $names($registry->withoutContained([$all[0], $all[2]])));
        // Side by side, the two tabs need two names.
        self::assertSame('This site’s research items', $all[0]->label());
        $alone = $this->registry([new SiteSelection(4, 'wm2w', ['research_people'], true)])->forSite('wm2w');
        self::assertNotSame('This site’s research items', $alone[0]->label());
    }

    /** @return list<string> */
    private function unionNames(ProfileRegistry $registry, string $site): array
    {
        return $registry->unionNames(
            $site,
            array_values($this->config['federated']['union_profiles']),
            $this->config['federated']['site_union_profiles'],
        );
    }

    public function testAdminGroupsListASiteWithASelection(): void
    {
        $registry = $this->registry([new SiteSelection(4, 'wm2w', [], true)]);
        $groups = $registry->siteGroups();
        self::assertSame(['default', 'icdl', 'wm2w'], array_column($groups, 'key'));
        self::assertSame(['site_items_4'], self::names($groups[2]['profiles']));
    }

    public function testAStoredSelectionReadsBackOnlyWhenWellFormed(): void
    {
        $selection = SiteSelection::fromStored(4, 'wm2w', '{"profiles":["research_items","research_items","Bad-Name",7],"own_corpus":true}');
        self::assertNotNull($selection);
        self::assertSame(['research_items'], $selection->profiles);
        self::assertTrue($selection->ownCorpus);
        self::assertFalse(SiteSelection::fromStored(4, 'wm2w', '{"profiles":[],"own_corpus":"yes"}')?->ownCorpus);

        foreach (['', 'null', '"research_items"', '{"own_corpus":true}', '{"profiles":"research_items"}', 'not json'] as $raw) {
            self::assertNull(SiteSelection::fromStored(4, 'wm2w', $raw), $raw);
        }
        self::assertSame(4, SiteSelection::siteOfCorpus('site_items_4'));
        self::assertNull(SiteSelection::siteOfCorpus('site_items_04'));
        self::assertNull(SiteSelection::siteOfCorpus('research_items'));
    }

    /**
     * The store keeps one row per site id, read back with the site's current
     * slug: renaming the site changes nothing but the slug.
     */
    public function testTheStoreKeysSelectionsBySiteId(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site (id INTEGER PRIMARY KEY, slug TEXT NOT NULL)');
        $db->executeStatement('CREATE TABLE site_setting (id TEXT NOT NULL, site_id INTEGER NOT NULL, value TEXT NOT NULL, PRIMARY KEY (id, site_id))');
        $db->insert('site', ['id' => 2, 'slug' => 'liberia']);
        $db->insert('site', ['id' => 4, 'slug' => 'wm2w']);
        $db->insert('site_setting', ['id' => 'theme_settings_dre', 'site_id' => 4, 'value' => '{}']);
        $store = new SiteSelectionStore($db);

        $store->save(new SiteSelection(4, 'wm2w', ['research_items'], false));
        $store->save(new SiteSelection(4, 'wm2w', ['research_people'], true));
        $store->save(new SiteSelection(2, 'liberia', [], false));
        $db->update('site', ['slug' => 'two-wheels'], ['id' => 4]);

        $all = $store->all();
        self::assertSame([2, 4], array_map(static fn(SiteSelection $s): int => $s->siteId, $all));
        self::assertSame('two-wheels', $all[1]->slug);
        self::assertSame(['research_people'], $all[1]->profiles);
        self::assertTrue($all[1]->ownCorpus);

        $registry = ProfileRegistry::fromArray($this->config['profiles'], $all, $this->config['site_corpus']);
        self::assertSame(['site_items_4', 'research_people'], self::names($registry->forSite('two-wheels')));
        self::assertSame(['two-wheels'], $registry->siteCorpus(4)?->sites());

        $store->clear(4);
        self::assertSame([2], array_map(static fn(SiteSelection $s): int => $s->siteId, $store->all()));
        self::assertSame('{}', $db->fetchOne("SELECT value FROM site_setting WHERE id = 'theme_settings_dre'"), 'Other settings stay.');
    }
}
