<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Search\BlockScopeResolver;
use DRESearch\Search\SearchProxy;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Service\BlockLayout\SearchBlockFactory;
use DRESearch\Settings\BlockProfiles;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SiteSelection;
use DRESearch\Site\BlockLayout\SearchBlock;
use DRESearch\View\Helper\DreBootstrapJson;
use Laminas\ServiceManager\ServiceManager;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The page-block layouts: one class, one entry per stored layout name. */
final class SearchBlockTest extends TestCase
{
    use SiteViewFixture;

    protected function setUp(): void
    {
        if (!class_exists(SitePageBlockRepresentation::class)) {
            self::markTestSkipped('Requires Omeka core.');
        }
    }

    /**
     * Omeka lists in the block picker only the names configured under
     * block_layouts, and pages store those names: the configuration and
     * BlockProfiles must name the same layouts, every one with the factory.
     */
    public function testTheConfiguredLayoutsAreExactlyTheRegisteredOnes(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $factories = $config['block_layouts']['factories'];
        $configured = array_keys($factories);
        sort($configured);
        $registered = BlockProfiles::names();
        sort($registered);
        self::assertSame($registered, $configured);
        self::assertSame([SearchBlockFactory::class], array_values(array_unique($factories)));
    }

    /**
     * The names editors' pages already store. Renaming one would orphan
     * every block saved under it (Omeka renders an unknown layout as a
     * placeholder), so the list is pinned here.
     */
    public function testStoredLayoutNamesNeverChange(): void
    {
        self::assertSame([
            'dreSearch' => 'research_items',
            'dreSearchProjects' => 'research_projects',
            'dreSearchPublications' => 'research_publications',
            'dreSearchPodcasts' => 'research_podcasts',
            'dreSearchVideos' => 'research_videos',
            'dreSearchChronicles' => 'research_chronicles',
            'dreSearchPeople' => 'research_people',
            'dreSearchSections' => 'research_sections',
            'dreSearchOrganisations' => 'research_organisations',
            'dreSearchGenres' => 'research_genres',
            'dreSearchLanguages' => 'research_languages',
            'dreSearchLocations' => 'research_locations',
            'dreSearchSubjects' => 'research_subjects',
            'dreSearchIcdlBibliography' => 'icdl_bibliography',
            'dreSearchIcdlGdoEvents' => 'icdl_gdo_events',
            'dreSearchIcdlPeople' => 'icdl_people',
            'dreSearchIcdlSubjects' => 'icdl_subjects',
            'dreSearchSiteItems' => BlockProfiles::SITE_CORPUS,
        ], array_map(static fn(array $layout): string => $layout['profile'], BlockProfiles::LAYOUTS));
    }

    /** @return iterable<string,array{string}> */
    public static function layouts(): iterable
    {
        foreach (BlockProfiles::names() as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('layouts')]
    public function testEveryRegisteredLayoutMapsToAProfileAndRenders(string $name): void
    {
        // The site-corpus layout searches the corpus of its page's site: here
        // site 4, which enabled one.
        $siteId = BlockProfiles::isSiteCorpusLayout($name) ? 4 : 1;
        $registry = $siteId === 4 ? $this->registry([new SiteSelection(4, 'wm2w', [], true)]) : $this->registry();
        $profileName = BlockProfiles::profileFor($name, $siteId);
        self::assertNotNull($profileName);
        $profile = $registry->get($profileName);
        self::assertNotNull($profile, "{$name} searches a shipped profile.");

        $layout = $this->factory($registry, $siteId)($name);
        self::assertSame(BlockProfiles::labelFor($name), $layout->getLabel());

        $siteSlug = $profile->sites()[0] ?? 'amira';
        $html = (string) $layout->render($this->view($siteSlug), $this->block(42, ['title' => 'Find'], $siteSlug, $siteId));
        self::assertStringContainsString('data-dre-search-root', $html);
        self::assertStringContainsString('data-dre-block-id="42"', $html);
        preg_match('#<script type="application/json" id="dre-search-state-42">(.*?)</script>#s', $html, $match);
        $bootstrap = json_decode($match[1] ?? '', true);
        self::assertIsArray($bootstrap);
        self::assertSame($profileName, $bootstrap['profile']);
        self::assertSame($profile->kind(), $bootstrap['card_kind']);
        self::assertSame(42, $bootstrap['block_id']);
        self::assertFalse($bootstrap['initial_response']['available'], 'Typesense is unconfigured here.');
        if ($profile->sites() !== []) {
            self::assertSame(
                '',
                (string) $layout->render($this->view('amira'), $this->block(42, ['title' => 'Find'], 'amira')),
                "{$name} stays hidden on a site outside its configured sites.",
            );
        }
    }

    /** Without JavaScript the block points to Omeka's own item browse. */
    public function testTheNoscriptFallbackLinksToTheItemBrowse(): void
    {
        $layout = $this->factory($this->registry())('dreSearch');
        // As a browser reads it: attribute values are entity-encoded.
        $html = html_entity_decode((string) $layout->render($this->view(), $this->block(42, [])), ENT_QUOTES | ENT_HTML5);
        self::assertMatchesRegularExpression(
            '#<noscript>\s*<p>\s*Search requires JavaScript to be enabled.\s*<a href="/omeka/s/amira/item/browse">Browse the items instead.</a>#',
            $html,
        );

        $html = (string) $layout->render($this->view(null), $this->block(42, []));
        self::assertStringContainsString('Search requires JavaScript to be enabled.', $html);
        self::assertStringNotContainsString('item/browse', $html, 'Off a site there is no browse to point to.');
    }

    /**
     * The site-corpus layout searches the corpus of the site its page is on,
     * renders nothing where that site has none, and lends its scope to that
     * corpus only: never to another site's.
     */
    public function testASiteCorpusBlockSearchesOnlyItsOwnSitesCorpus(): void
    {
        $registry = $this->registry([new SiteSelection(4, 'wm2w', [], true), new SiteSelection(2, 'liberia', ['research_items'], false)]);
        $layout = $this->factory($registry, 4)('dreSearchSiteItems');

        $html = (string) $layout->render($this->view('wm2w'), $this->block(42, [], 'wm2w', 4));
        self::assertStringContainsString('"profile":"site_items_4"', $html);
        self::assertSame('', (string) $layout->render($this->view('liberia'), $this->block(42, [], 'liberia', 2)), 'Liberia has no corpus of its own.');
        self::assertSame('', (string) $layout->render($this->view('amira'), $this->block(42, [], 'amira', 1)));

        $db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site_page_block (id INTEGER PRIMARY KEY, page_id INTEGER, layout TEXT, data TEXT)');
        $db->executeStatement('CREATE TABLE site_page (id INTEGER PRIMARY KEY, site_id INTEGER)');
        $db->executeStatement("INSERT INTO site_page VALUES (10, 4)");
        $db->executeStatement("INSERT INTO site_page_block VALUES (7, 10, 'dreSearchSiteItems', '{\"locked_filter\":\"type_s:=`Text`\"}')");
        $resolver = new BlockScopeResolver($db);
        self::assertSame('type_s:=`Text`', $resolver->resolve(7, 'site_items_4'));
        foreach (['site_items_2', 'research_items'] as $profile) {
            try {
                $resolver->resolve(7, $profile);
                self::fail("Site 4's block lent its scope to {$profile}.");
            } catch (\DRESearch\Search\Exception\RequestValidationException $e) {
                self::assertSame('invalid_block_scope', $e->publicCode());
            }
        }
    }

    /**
     * A block of a claimed corpus renders on the sites its config names and on
     * those that selected it; a block of the default pool, everywhere.
     */
    public function testABlockOfAClaimedCorpusRendersWhereItsCorpusIsSearched(): void
    {
        $registry = $this->registry([new SiteSelection(2, 'liberia', ['icdl_bibliography'], false)]);
        $layout = $this->factory($registry)('dreSearchIcdlBibliography');
        self::assertStringContainsString('data-dre-search-root', (string) $layout->render($this->view('icdl'), $this->block(42, [], 'icdl', 3)));
        self::assertStringContainsString('data-dre-search-root', (string) $layout->render($this->view('liberia'), $this->block(42, [], 'liberia', 2)));
        self::assertSame('', (string) $layout->render($this->view('amira'), $this->block(42, [], 'amira', 1)));

        $items = $this->factory($registry)('dreSearch');
        self::assertStringContainsString('data-dre-search-root', (string) $items->render($this->view('icdl'), $this->block(42, [], 'icdl', 3)));
    }

    /** A saved block lends its locked filter only to the profile its layout searches. */
    public function testABlockScopeBelongsToTheProfileOfItsLayout(): void
    {
        $db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site_page_block (id INTEGER PRIMARY KEY, page_id INTEGER, layout TEXT, data TEXT)');
        $db->executeStatement("INSERT INTO site_page_block VALUES (7, 1, 'dreSearchProjects', '{\"locked_filter\":\"section_ss:=`Mobilities`\"}')");
        $db->executeStatement("INSERT INTO site_page_block VALUES (8, 1, 'html', '{\"locked_filter\":\"section_ss:=`Mobilities`\"}')");
        $resolver = new BlockScopeResolver($db);

        self::assertSame('section_ss:=`Mobilities`', $resolver->resolve(7, 'research_projects'));
        foreach ([[7, 'research_items'], [8, 'research_projects']] as [$id, $profile]) {
            try {
                $resolver->resolve($id, $profile);
                self::fail("Block {$id} lent its scope to {$profile}.");
            } catch (\DRESearch\Search\Exception\RequestValidationException $e) {
                self::assertSame('invalid_block_scope', $e->publicCode());
            }
        }
    }

    /**
     * A link into the block's own state (a shared search, a filter chip, page
     * 2) makes the client fetch that state and discard the default first page,
     * so the server does not render one. Another block's state, or the host
     * page's own parameters, leave this block's first page in place.
     */
    public function testTheFirstPageIsSkippedWhenTheUrlCarriesTheBlocksOwnState(): void
    {
        $registry = $this->registry();
        $render = function (string $query) use ($registry): array {
            $proxy = $this->services($registry, 'dreSearch')->get(SearchProxy::class);
            self::assertInstanceOf(SearchProxy::class, $proxy);
            $layout = new SearchBlock($proxy, $registry, 'dreSearch', static fn(): string => $query);
            $html = (string) $layout->render($this->view(), $this->block(42, []));
            preg_match('#<script type="application/json" id="dre-search-state-42">(.*?)</script>#s', $html, $match);
            $bootstrap = json_decode($match[1] ?? '', true);
            self::assertIsArray($bootstrap);
            return $bootstrap;
        };

        self::assertArrayNotHasKey('initial_response', $render('b42.f.type_s=Text&b42.page=2'));
        self::assertArrayNotHasKey('initial_response', $render('b42.q=kenya'));
        self::assertArrayHasKey('initial_response', $render('b7.q=kenya&page=3'));
        self::assertArrayHasKey('initial_response', $render('b42.view=gallery'));
    }

    public function testAnUnknownLayoutNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->factory($this->registry())('dreSearchNothing');
    }

    /**
     * The shipped profiles, and the sites' saved selections.
     *
     * @param list<SiteSelection> $selections
     */
    private function registry(array $selections = []): ProfileRegistry
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        return ProfileRegistry::fromArray($config['dre_search']['profiles'], $selections, $config['dre_search']['site_corpus']);
    }

    /**
     * The factory as Omeka's block-layout manager calls it, each layout over a
     * database holding block 42 saved under that layout's name.
     *
     * @return \Closure(string):SearchBlock
     */
    private function factory(ProfileRegistry $registry, int $siteId = 1): \Closure
    {
        return function (string $name) use ($registry, $siteId): SearchBlock {
            return (new SearchBlockFactory())($this->services($registry, $name, $siteId), $name);
        };
    }

    /** The module services a block needs, over a database holding block 42 saved as `$layout` on a page of site `$siteId`. */
    private function services(ProfileRegistry $registry, string $layout, int $siteId = 1): ServiceManager
    {
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        $db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site_page_block (id INTEGER PRIMARY KEY, page_id INTEGER, layout TEXT, data TEXT)');
        $db->executeStatement('CREATE TABLE site_page (id INTEGER PRIMARY KEY, site_id INTEGER)');
        $db->executeStatement('INSERT INTO site_page (id, site_id) VALUES (1, ?)', [$siteId]);
        $db->executeStatement("INSERT INTO site_page_block (id, page_id, layout, data) VALUES (42, 1, ?, '{}')", [$layout]);
        $services = new ServiceManager();
        $services->setService(ProfileRegistry::class, $registry);
        $services->setService(SearchProxy::class, new SearchProxy(
            new TypesenseClientProvider('', 0, 'http', ''),
            $registry,
            new BlockScopeResolver($db),
            $logger,
        ));
        return $services;
    }

    /** @param array<string,mixed> $data */
    private function block(int $id, array $data, string $siteSlug = 'amira', int $siteId = 1): SitePageBlockRepresentation
    {
        return new class ($id, $data, $siteSlug, $siteId) extends SitePageBlockRepresentation {
            /** @param array<string,mixed> $blockData */
            public function __construct(
                private readonly int $blockId,
                private readonly array $blockData,
                private readonly string $siteSlug,
                private readonly int $siteId,
            ) {
            }

            public function id()
            {
                return $this->blockId;
            }

            public function data()
            {
                return $this->blockData;
            }

            public function page()
            {
                $slug = $this->siteSlug;
                $siteId = $this->siteId;
                return new class ($slug, $siteId) extends \Omeka\Api\Representation\SitePageRepresentation {
                    public function __construct(private readonly string $slug, private readonly int $siteId)
                    {
                    }

                    public function site()
                    {
                        return new class ($this->slug, $this->siteId) extends \Omeka\Api\Representation\SiteRepresentation {
                            public function __construct(private readonly string $slug, private readonly int $siteId)
                            {
                            }

                            public function id(): int
                            {
                                return $this->siteId;
                            }

                            public function slug(): string
                            {
                                return $this->slug;
                            }
                        };
                    }
                };
            }
        };
    }

    /**
     * An editor who unticks every facet: the form posts only its blank entry,
     * and the block is saved with no facets rather than as a legacy block
     * that shows them all.
     */
    public function testABlockSavedWithNoFacetTickedKeepsAnEmptyList(): void
    {
        $layout = $this->factory($this->registry())('dreSearch');
        $block = new \Omeka\Entity\SitePageBlock();
        $block->setData(['facets' => [''], 'title' => 'Find']);
        $errors = new \Omeka\Stdlib\ErrorStore();

        $layout->onHydrate($block, $errors);

        self::assertFalse($errors->hasErrors());
        self::assertSame([], $block->getData()['facets']);
    }

    /** @param string|null $site the current site's slug; null off a site */
    private function view(?string $site = 'amira'): PhpRenderer
    {
        $view = new PhpRenderer();
        $view->setResolver(new \Laminas\View\Resolver\TemplatePathStack([
            'script_paths' => [dirname(__DIR__, 2) . '/view'],
        ]));
        $helpers = $view->getHelperPluginManager();
        $helpers->setService('translate', new class {
            public function __invoke(string $s): string
            {
                return $s;
            }
        });
        $helpers->setService('dreBootstrapJson', new DreBootstrapJson());
        $basePath = $helpers->get('basePath');
        self::assertInstanceOf(\Laminas\View\Helper\BasePath::class, $basePath);
        $basePath->setBasePath('/omeka');
        $this->stubSiteHelpers($view, $site);
        return $view;
    }
}
