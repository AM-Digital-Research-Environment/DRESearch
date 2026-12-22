<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DRESearch\Controller\SearchController;
use DRESearch\Search\BlockScopeResolver;
use DRESearch\Search\RateLimiter;
use DRESearch\Search\ResourceScopeResolver;
use DRESearch\Search\SearchProxy;
use DRESearch\Search\SiteLocales;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\LanguageGroups;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use DRESearch\Settings\SiteSelection;
use DRESearch\Site\ResourcePageBlockLayout\ProjectRecords;
use DRESearch\Test\Support\SqliteUpsertConnection;
use DRESearch\Test\Support\Typesense\ScriptedTransport;
use DRESearch\View\ClientStrings;
use DRESearch\View\Helper\DreBootstrapJson;
use DRESearch\View\Helper\FederatedSearch;
use DRESearch\View\Helper\SearchBar;
use Laminas\Http\PhpEnvironment\Request;
use Laminas\Http\Response;
use Laminas\Mvc\Controller\Plugin\AbstractPlugin;
use Laminas\Stdlib\Parameters;
use Laminas\View\Renderer\PhpRenderer;
use PHPUnit\Framework\TestCase;

/**
 * AMIRA in a second language: a site of its own over the same records, in the
 * language group the Internationalisation module keeps. It searches what
 * AMIRA searches, links to its own pages and speaks its own language; a site
 * in no group behaves as it always has.
 */
final class SecondLanguageSiteTest extends TestCase
{
    use SiteViewFixture;

    /** The module stores a group as a list of slugs. The slug stands for any translation. */
    private const GROUPS = [
        'amira' => ['amira', 'amira-xx'],
        'amira-xx' => ['amira', 'amira-xx'],
    ];

    protected function setUp(): void
    {
        if (!interface_exists(\Omeka\Site\ResourcePageBlockLayout\ResourcePageBlockLayoutInterface::class)) {
            self::markTestSkipped('Requires Omeka core.');
        }
    }

    protected function tearDown(): void
    {
        ClientStrings::reset();
    }

    public function testTheSettingIsReadInBothItsShapes(): void
    {
        $list = ['amira' => ['amira', 'amira-xx']];
        self::assertSame($list, LanguageGroups::fromSetting($list));
        self::assertSame($list, LanguageGroups::fromSetting(['amira' => ['amira' => ['id' => 1], 'amira-xx' => ['id' => 9]]]));
        foreach ([null, '', [], 'amira', ['amira' => null], ['amira' => []]] as $none) {
            self::assertSame([], LanguageGroups::fromSetting($none));
        }
    }

    public function testATranslationSearchesTheDefaultCorpora(): void
    {
        $registry = $this->registry();
        self::assertSame(self::names($registry->forSite('amira')), self::names($registry->forSite('amira-xx')));
        self::assertContains('research_items', self::names($registry->forSite('amira-xx')));
        self::assertFalse($registry->claimsSite('amira-xx'), 'The default pool needs no claim.');
        foreach ($registry->forSite('amira') as $profile) {
            self::assertTrue($registry->allowedOnSite($profile, 'amira-xx'), 'A copied page keeps its blocks.');
        }
    }

    /** A selection saved for AMIRA used to leave its translation on the default pool. */
    public function testATranslationFollowsTheSelectionSavedForItsOriginal(): void
    {
        $amira = new SiteSelection(1, 'amira', ['research_items', 'research_people'], false);
        $registry = $this->registry([$amira]);
        self::assertSame('amira', $registry->corporaSite('amira-xx'));
        self::assertSame(['research_items', 'research_people'], self::names($registry->forSite('amira-xx')));
        self::assertTrue($registry->claimsSite('amira-xx'));
        self::assertNull($registry->selection('amira-xx'), 'Its admin screen still shows no selection of its own.');
        self::assertNotContains('amira-xx', $registry->claimedSites(), 'Nor a second group on the maintenance page.');

        $own = $this->registry([$amira, new SiteSelection(9, 'amira-xx', ['research_projects'], false)]);
        self::assertSame(['research_projects'], self::names($own->forSite('amira-xx')), 'One saved for the translation wins.');
        self::assertSame(['research_items', 'research_people'], self::names($own->forSite('amira')));
    }

    public function testATranslatedIcdlSearchesIcdlAndNeverAmira(): void
    {
        $registry = $this->registry([], ['icdl' => ['icdl', 'icdl-xx'], 'icdl-xx' => ['icdl', 'icdl-xx']]);
        self::assertSame(self::names($registry->forSite('icdl')), self::names($registry->forSite('icdl-xx')));
        $bibliography = $registry->get('icdl_bibliography');
        self::assertNotNull($bibliography);
        self::assertTrue($registry->allowedOnSite($bibliography, 'icdl-xx'));
        self::assertFalse($registry->allowedOnSite($bibliography, 'amira'));

        $federated = self::config()['federated'];
        $names = static fn(string $site): array => $registry->unionNames(
            $site,
            array_values($federated['union_profiles']),
            $federated['site_union_profiles'],
        );
        self::assertSame($names('icdl'), $names('icdl-xx'), 'The merged stream too.');
    }

    public function testASiteInNoGroupIsUnchanged(): void
    {
        $selection = [new SiteSelection(1, 'amira', ['research_items'], false)];
        $before = ProfileRegistry::fromArray(self::config()['profiles'], $selection);
        foreach ([$this->registry($selection), $this->registry($selection, [])] as $registry) {
            foreach (['amira', 'icdl', 'liberia', null] as $site) {
                self::assertSame(self::names($before->forSite($site)), self::names($registry->forSite($site)));
                self::assertSame($before->claimsSite($site), $registry->claimsSite($site));
            }
        }
    }

    public function testTheHeaderBarStaysOnTheTranslation(): void
    {
        $bar = new SearchBar(true);
        $bar->setView($this->view());
        $bootstrap = self::state($bar('desktop'), 'dre-search-bar-state-desktop');
        self::assertSame('/omeka/s/amira-xx/dre-search', $bootstrap['results_url']);
        self::assertSame('/omeka/s/amira-xx/item', $bootstrap['item_url_base']);
        self::assertSame('/omeka/dre-search/api/suggest-all?site=amira-xx', $bootstrap['endpoints']['suggest_all']);
        self::assertSame('[Search…]', $bootstrap['placeholder']);
    }

    public function testTheResultsPageOffersAmirasTabsInTheSitesLanguage(): void
    {
        $registry = $this->registry();
        $page = new FederatedSearch($this->proxy($registry, null), $registry);
        $page->setView($this->view());
        $bootstrap = self::state($page('kenya'), 'dre-federated-state-main');
        self::assertSame(self::names($registry->forSite('amira')), array_column($bootstrap['profiles'], 'name'));
        self::assertSame('research_items', $bootstrap['default_profile']);
        self::assertSame('/omeka/s/amira-xx/item', $bootstrap['item_url_base']);
        self::assertSame('/omeka/dre-search/api/search-all?site=amira-xx', $bootstrap['endpoints']['search_all']);
        self::assertSame('/omeka/dre-search/api/union?site=amira-xx', $bootstrap['endpoints']['union']);
        self::assertSame('[Research items]', $bootstrap['profiles'][0]['label']);
        self::assertSame('[Type]', $bootstrap['profiles'][0]['facet_labels']['type_s']);
    }

    /** The project's scope is the item's id, which both sites share. */
    public function testTheProjectRecordsRenderOnTheTranslation(): void
    {
        $registry = $this->registry();
        $transport = new ScriptedTransport();
        $found = '{"found":2,"page":1,"hits":[{"document":{"id":"101","title":"Drum"}}],"facet_counts":[]}';
        $transport->answers = [
            '#^POST /multi_search#' => [200, '{"results":[' . $found . ']}'],
            '#^GET /collections/.*/search#' => [200, $found],
        ];
        $view = $this->view();
        $view->setResolver(new \Laminas\View\Resolver\TemplatePathStack(['script_paths' => [dirname(__DIR__, 2) . '/view']]));

        $html = (new ProjectRecords($this->proxy($registry, $transport), $registry))
            ->renderProject($view, 1797, 'foaf:Project', [20], static fn(): int => 2);

        self::assertStringContainsString('[Records of this project]', $html);
        $bootstrap = self::state($html, 'dre-search-state-r1797');
        self::assertSame(1797, $bootstrap['scope_item']);
        self::assertSame('/omeka/s/amira-xx/item', $bootstrap['item_url_base']);
        self::assertSame(2, $bootstrap['initial_response']['found']);
    }

    /**
     * The API routes belong to no site, so Omeka leaves them in the
     * installation's language: corpus names came back in English on a French
     * site's header bar and merged results.
     */
    public function testTheApiNamesCorporaInTheLanguageOfTheSiteItIsAskedFor(): void
    {
        $hit = '{"found":1,"hits":[{"document":{"id":"101","title":"Drum","_profile":"research_items"},"text_match":9}]}';
        foreach (['amira-xx' => 'fr:Research items', 'amira' => 'en_US:Research items', 'liberia' => 'current:Research items'] as $site => $label) {
            $transport = new ScriptedTransport();
            $transport->answers = ['#^POST /multi_search#' => [200, '{"results":[' . $hit . ']}']];
            $suggested = $this->call($transport, 'apiSuggestAllAction', 'GET', ['q' => 'drum', 'site' => $site]);
            self::assertSame($label, $suggested['groups'][0]['label'] ?? null, $site);

            // A union answers one merged list, not one result per search.
            $transport->answers = ['#^POST /multi_search#' => [200, $hit]];
            $merged = $this->call($transport, 'apiUnionAction', 'POST', ['site' => $site], '{"q":"drum"}');
            self::assertSame($label, $merged['hits'][0]['_profile_label'] ?? null, $site);
        }
    }

    public function testALocaleIsReadFromTheSiteAndNeverFails(): void
    {
        $locales = new SiteLocales(self::sites());
        self::assertSame('fr', $locales->of('amira-xx'));
        foreach (['liberia', 'unknown', '', null] as $none) {
            self::assertNull($locales->of($none));
        }
        $empty = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        self::assertNull((new SiteLocales($empty))->of('amira'), 'No tables: the label stays in the current language.');
    }

    /** @return array<string,mixed> */
    private static function config(): array
    {
        return (require dirname(__DIR__, 2) . '/config/module.config.php')['dre_search'];
    }

    /**
     * @param list<SiteSelection> $selections
     * @param array<string,list<string>> $groups
     */
    private function registry(array $selections = [], array $groups = self::GROUPS): ProfileRegistry
    {
        return ProfileRegistry::fromArray(self::config()['profiles'], $selections, null, $groups);
    }

    /** @param list<SearchProfile> $profiles @return list<string> */
    private static function names(array $profiles): array
    {
        return array_map(static fn(SearchProfile $p): string => $p->name(), $profiles);
    }

    private function proxy(ProfileRegistry $registry, ?ScriptedTransport $transport): SearchProxy
    {
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        // A project's scope, as the API would answer for the current user.
        $scopes = new ResourceScopeResolver(static fn(int $id): array => ['class' => 'foaf:Project', 'item_sets' => [20]], 20);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        return new SearchProxy(
            $transport?->provider() ?? new TypesenseClientProvider('', 0, 'http', ''),
            $registry,
            new BlockScopeResolver($connection, $scopes),
            $logger,
            array_values(self::config()['federated']['union_profiles']),
            null,
            null,
            [],
            self::config()['federated']['site_union_profiles'],
        );
    }

    /** A page of the translated site; a translated string stands in brackets. */
    private function view(): PhpRenderer
    {
        $view = new PhpRenderer();
        $helpers = $view->getHelperPluginManager();
        $helpers->setService('translate', new class {
            public function __invoke(string $s): string
            {
                return '[' . $s . ']';
            }
        });
        $helpers->setService('assetUrl', new class {
            public function __invoke(string $file): string
            {
                return '/asset/' . $file;
            }
        });
        $this->stubSiteHelpers($view, 'amira-xx');
        $helpers->setService('dreBootstrapJson', new DreBootstrapJson());
        $basePath = $helpers->get('basePath');
        self::assertInstanceOf(\Laminas\View\Helper\BasePath::class, $basePath);
        $basePath->setBasePath('/omeka');
        return $view;
    }

    /** @return array<string,mixed> the bootstrap a surface printed */
    private static function state(string $html, string $id): array
    {
        preg_match('#<script type="application/json" id="' . $id . '">(.*?)</script>#s', $html, $match);
        $state = json_decode($match[1] ?? '', true);
        self::assertIsArray($state, $id);
        return $state;
    }

    private static function sites(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site (id INTEGER PRIMARY KEY, slug TEXT)');
        $db->executeStatement('CREATE TABLE site_setting (id TEXT, site_id INTEGER, value TEXT)');
        foreach ([1 => ['amira', '"en_US"'], 2 => ['liberia', '""'], 9 => ['amira-xx', '"fr"']] as $id => [$slug, $locale]) {
            $db->insert('site', ['id' => $id, 'slug' => $slug]);
            $db->insert('site_setting', ['id' => 'locale', 'site_id' => $id, 'value' => $locale]);
        }
        return $db;
    }

    /**
     * @param array<string,string> $query
     * @return array<string,mixed>
     */
    private function call(ScriptedTransport $transport, string $action, string $method, array $query, string $body = ''): array
    {
        $limits = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => SqliteUpsertConnection::class]);
        $limits->executeStatement(
            'CREATE TABLE dre_search_rate_limit (bucket_key CHAR(64) NOT NULL PRIMARY KEY, window_started DATETIME NOT NULL, request_count INT NOT NULL DEFAULT 0)',
        );
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        $controller = new SearchController(
            $this->proxy($this->registry(), $transport),
            new RateLimiter($limits),
            $logger,
            SearchController::DEFAULT_LIMITS,
            new SiteLocales(self::sites()),
        );
        // Omeka's `translate` plugin: the locale is its third argument.
        $controller->getPluginManager()->setService('translate', new class extends AbstractPlugin {
            public function __invoke(string $message, string $domain = 'default', ?string $locale = null): string
            {
                return ($locale ?? 'current') . ':' . $message;
            }
        });
        $request = new Request();
        $request->setMethod($method);
        $request->setQuery(new Parameters($query));
        $request->setServer(new Parameters(['REMOTE_ADDR' => '203.0.113.5']));
        if ($body !== '') {
            $request->setContent($body);
            $headers = new \Laminas\Http\Headers();
            $headers->addHeaderLine('Content-Type', 'application/json');
            $request->setHeaders($headers);
        }
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);
        (new \ReflectionProperty($controller, 'response'))->setValue($controller, new Response());
        // params() reads the query through the controller's event.
        $controller->getEvent()->setRequest($request);
        $response = $controller->{$action}();
        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        return (array) json_decode((string) $response->getContent(), true);
    }
}
