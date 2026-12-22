<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DRESearch\Controller\Admin\MaintenanceController;
use DRESearch\Form\MaintenanceForm;
use DRESearch\Indexer\ChangeQueue;
use DRESearch\Indexer\RebuildStateStore;
use DRESearch\Job\DrainSearchChanges;
use DRESearch\Job\IndexAllSearchProfiles;
use DRESearch\Job\IndexSearchProfile;
use DRESearch\Job\ProvisionAnalytics;
use DRESearch\Job\SyncStopwords;
use DRESearch\Search\PopularModeration;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SiteSelectionStore;
use DRESearch\Test\Support\SqliteMysqlConnection;
use Laminas\Http\Request;
use Laminas\Http\Response;
use Laminas\InputFilter\Input;
use Laminas\Log\Logger;
use Laminas\Log\Writer\Mock;
use Laminas\Mvc\Controller\Plugin\AbstractPlugin;
use Laminas\Mvc\Controller\Plugin\Params;
use Laminas\Mvc\Controller\PluginManager;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Stdlib\Parameters;
use Laminas\Validator\Identical;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Stdlib\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The maintenance page's POST actions: what reaches the job runner, what an
 * editor is told, and what is refused (a GET, a bad CSRF token, an unknown
 * corpus or site, another site's corpus, a site admin without rights). The
 * controller's plugins are stand-ins that record; the CSRF element is a plain
 * required field compared with a token, as Omeka's injected one is.
 */
final class MaintenanceActionsTest extends TestCase
{
    private const TOKEN = 'csrf-token';

    /** @var list<array{0:string,1:?array<string,mixed>}> jobs dispatched, as [class, args] */
    private array $jobs = [];
    /** @var list<array{0:string,1:string|Message}> flash messages, as [type, message] */
    private array $flashes = [];
    /** @var list<array{0:string,1:array<string,mixed>,2:array<string,mixed>}> redirects, as [route, params, options] */
    private array $redirects = [];
    private bool $dispatchFails = false;
    private ?SiteRepresentation $site = null;
    private Mock $log;
    private Connection $db;

    protected function setUp(): void
    {
        if (!class_exists(\Laminas\Mvc\Controller\AbstractActionController::class) || !class_exists(SiteRepresentation::class)) {
            self::markTestSkipped('Requires Omeka core (Laminas MVC, Omeka representations).');
        }
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => SqliteMysqlConnection::class]);
        $this->db->executeStatement(
            'CREATE TABLE dre_search_popular_moderation (profile TEXT NOT NULL, query_hash TEXT NOT NULL, query TEXT NOT NULL,'
            . ' status TEXT NOT NULL, decided_by INTEGER NULL, decided_at TEXT NOT NULL, PRIMARY KEY (profile, query_hash))',
        );
        $this->db->executeStatement('CREATE TABLE dre_search_cache (cache_key TEXT PRIMARY KEY, payload TEXT NOT NULL, expires_at TEXT NOT NULL)');
        $this->db->executeStatement(
            'CREATE TABLE dre_search_profile_state (profile TEXT PRIMARY KEY, status TEXT, dirty INTEGER NOT NULL DEFAULT 0,'
            . ' dirty_reason TEXT, dirty_revision TEXT, updated_at TEXT)',
        );
        $this->db->executeStatement('CREATE TABLE site (id INTEGER PRIMARY KEY, slug TEXT NOT NULL)');
        $this->db->executeStatement('CREATE TABLE site_setting (id TEXT NOT NULL, site_id INTEGER NOT NULL, value TEXT NOT NULL, PRIMARY KEY (id, site_id))');
        foreach ([1 => 'amira', 2 => 'liberia', 3 => 'icdl', 4 => 'wm2w'] as $id => $slug) {
            $this->db->insert('site', ['id' => $id, 'slug' => $slug]);
        }
    }

    // Reindex and the other maintenance buttons

    public function testAGetDispatchesNothing(): void
    {
        $this->call('reindexAction', null, ['reindex_all' => '1']);
        self::assertSame([], $this->jobs);
        self::assertSame([], $this->flashes);
        self::assertSame([['admin/dre-search', [], []]], $this->redirects);
    }

    public function testAPostWithoutAValidCsrfTokenIsRefused(): void
    {
        foreach ([['csrf' => ''], ['csrf' => 'forged']] as $token) {
            $this->call('reindexAction', ['reindex_all' => '1'] + $token);
        }
        self::assertSame([], $this->jobs);
        self::assertSame(array_fill(0, 2, ['error', 'Invalid form submission. Please try again.']), $this->flashes);
    }

    public function testNothingIsQueuedWhileTypesenseIsUnconfigured(): void
    {
        $this->call('reindexAction', ['reindex_all' => '1'], provider: new TypesenseClientProvider('', 0, 'http', ''));
        self::assertSame([], $this->jobs);
        self::assertSame('error', $this->flashes[0][0]);
        self::assertStringStartsWith('Typesense is not configured.', (string) $this->flashes[0][1]);
    }

    /** @return array<string,array{array<string,string>,string,?array<string,mixed>}> */
    public static function buttons(): array
    {
        return [
            'retry pending changes' => [['drain_queue' => '1'], DrainSearchChanges::class, null],
            'sync stopwords' => [['sync_stopwords' => '1'], SyncStopwords::class, null],
            'provision analytics' => [['provision_analytics' => '1'], ProvisionAnalytics::class, null],
            'reindex all' => [['reindex_all' => '1'], IndexAllSearchProfiles::class, ['allow_shrink' => false]],
            'reindex all, shrink allowed' => [['reindex_all' => '1', 'allow_shrink' => '1'], IndexAllSearchProfiles::class, ['allow_shrink' => true]],
            'reindex a site' => [['reindex_site' => 'icdl'], IndexAllSearchProfiles::class, ['site' => 'icdl', 'allow_shrink' => false]],
            'reindex the default site' => [['reindex_site' => ' default '], IndexAllSearchProfiles::class, ['site' => 'default', 'allow_shrink' => false]],
            'reindex one corpus' => [['profile' => 'icdl_people', 'allow_shrink' => '1'], IndexSearchProfile::class, ['profile' => 'icdl_people', 'allow_shrink' => true]],
        ];
    }

    /**
     * @param array<string,string> $post
     * @param ?array<string,mixed> $args
     */
    #[DataProvider('buttons')]
    public function testEachButtonQueuesItsJob(array $post, string $job, ?array $args): void
    {
        $this->call('reindexAction', $post);
        self::assertSame([[$job, $args]], $this->jobs);
        self::assertCount(1, $this->flashes);
        [$type, $message] = $this->flashes[0];
        self::assertSame('success', $type);
        self::assertInstanceOf(Message::class, $message);
        self::assertFalse($message->escapeHtml(), 'The message carries a job link.');
        self::assertStringContainsString('<a href="/admin/job/42">job #42</a>', (string) $message);
        self::assertSame([['admin/dre-search', [], []]], $this->redirects);
    }

    public function testTheFirstButtonWinsWhenSeveralArePosted(): void
    {
        $this->call('reindexAction', ['reindex_all' => '1', 'drain_queue' => '1', 'profile' => 'research_items']);
        self::assertSame([[DrainSearchChanges::class, null]], $this->jobs);
    }

    public function testAnUnknownCorpusOrSiteIsRefused(): void
    {
        $this->call('reindexAction', ['profile' => 'nope']);
        $this->call('reindexAction', ['reindex_site' => 'nowhere']);
        // No button and no corpus: not the default profile.
        $this->call('reindexAction', []);
        self::assertSame([], $this->jobs);
        self::assertSame([['error', 'Unknown search profile.'], ['error', 'Unknown search site.'], ['error', 'Unknown search profile.']], $this->flashes);
    }

    public function testAJobTheRunnerCannotQueueIsReported(): void
    {
        $this->dispatchFails = true;
        $this->call('reindexAction', ['reindex_all' => '1']);
        self::assertSame(
            [['error', 'The background job could not be queued. Check the Omeka job runner (PHP CLI path) under Settings.']],
            $this->flashes,
        );
    }

    // The same action under Sites → {site} → DRE Search

    public function testASiteAdminReindexesTheSitesOwnCorporaUnderItsTitle(): void
    {
        $this->site = $this->site('amira', 'AMIRA <beta>');
        $this->call('siteReindexAction', ['reindex_site' => 'default']);
        self::assertSame([[IndexAllSearchProfiles::class, ['site' => 'default', 'allow_shrink' => false]]], $this->jobs);
        self::assertStringContainsString('Reindex of “AMIRA &lt;beta&gt;” corpora queued.', (string) $this->flashes[0][1], 'The site title is escaped in an HTML message.');
        self::assertSame([['admin/site/slug/dre-search', ['site-slug' => 'amira'], []]], $this->redirects);

        $this->call('siteReindexAction', ['profile' => 'research_items']);
        self::assertSame([IndexSearchProfile::class, ['profile' => 'research_items', 'allow_shrink' => false]], $this->jobs[1]);
    }

    public function testASiteAdminCannotReachAnotherSitesCorpora(): void
    {
        $this->site = $this->site('amira');
        $this->call('siteReindexAction', ['reindex_site' => 'icdl']);
        $this->call('siteReindexAction', ['profile' => 'icdl_bibliography']);
        // An instance-wide button is ignored on a site page and names no corpus.
        $this->call('siteReindexAction', ['reindex_all' => '1']);
        self::assertSame([], $this->jobs);
        self::assertSame([['error', 'Unknown search site.'], ['error', 'Unknown search profile.'], ['error', 'Unknown search profile.']], $this->flashes);
    }

    public function testASiteClaimedByCorporaUsesItsOwnSlugAsItsKey(): void
    {
        $this->site = $this->site('icdl');
        $this->call('siteReindexAction', ['reindex_site' => 'default']);
        $this->call('siteReindexAction', ['reindex_site' => 'icdl']);
        self::assertSame([[IndexAllSearchProfiles::class, ['site' => 'icdl', 'allow_shrink' => false]]], $this->jobs);
        self::assertSame(['error', 'Unknown search site.'], $this->flashes[0]);
    }

    public function testTheInstanceWideButtonsAreIgnoredOnASitePage(): void
    {
        $this->site = $this->site('icdl');
        foreach (['drain_queue', 'sync_stopwords', 'provision_analytics', 'reindex_all'] as $button) {
            $this->call('siteReindexAction', [$button => '1', 'profile' => 'icdl_people']);
        }
        self::assertSame(
            array_fill(0, 4, [IndexSearchProfile::class, ['profile' => 'icdl_people', 'allow_shrink' => false]]),
            $this->jobs,
            'Only the posted corpus is rebuilt.',
        );
    }

    public function testASiteUserWithoutUpdateRightsIsRefused(): void
    {
        $this->site = $this->site('amira', 'AMIRA', false);
        $this->call('siteReindexAction', ['reindex_site' => 'default']);
        $this->call('siteModerateAction', ['profile' => 'research_items', 'approve' => 'kenya']);
        self::assertSame([], $this->jobs);
        self::assertSame([], (new PopularModeration($this->db))->decisions('research_items'));
        self::assertSame([
            ['error', 'You do not have permission to reindex search for this site.'],
            ['error', 'You do not have permission to manage search for this site.'],
        ], $this->flashes);
    }

    // The corpora a site searches

    public function testASiteAdminChoosesTheSitesCorpora(): void
    {
        $this->site = $this->site('liberia', 'Liberia', true, 2);
        $this->call('siteCorporaAction', [
            'corpora_mode' => 'custom',
            'corpora' => ['research_items', 'research_people', 'no_such_corpus', 'site_items_4'],
        ]);

        $saved = (new SiteSelectionStore($this->db))->all();
        self::assertCount(1, $saved);
        self::assertSame(2, $saved[0]->siteId);
        self::assertSame(['research_items', 'research_people'], $saved[0]->profiles, 'Only configured corpora are saved.');
        self::assertFalse($saved[0]->ownCorpus);
        self::assertSame([['success', 'Saved the corpora this site searches.']], $this->flashes);
        self::assertSame([['admin/site/slug/dre-search', ['site-slug' => 'liberia'], ['fragment' => 'dre-search-corpora']]], $this->redirects);
        self::assertSame([], $this->jobs, 'Saving queues no rebuild.');
    }

    /**
     * Turning a site's own corpus on pauses it until a rebuild: no write
     * queued work for it while it was off, so an old generation may hold a
     * record made private since. Saving it again leaves the state alone.
     */
    public function testTurningOnASitesOwnCorpusPausesItUntilItIsRebuilt(): void
    {
        $this->site = $this->site('wm2w', 'Two wheels', true, 4);
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'own_corpus' => '1']);

        $saved = (new SiteSelectionStore($this->db))->all();
        self::assertTrue($saved[0]->ownCorpus);
        self::assertSame('1', (string) $this->db->fetchOne("SELECT dirty FROM dre_search_profile_state WHERE profile = 'site_items_4'"));
        self::assertStringContainsString('Reindex this site’s research items', (string) $this->flashes[0][1]);

        $this->db->executeStatement("UPDATE dre_search_profile_state SET dirty = 0 WHERE profile = 'site_items_4'");
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'own_corpus' => '1', 'corpora' => ['research_items']]);
        self::assertSame('0', (string) $this->db->fetchOne("SELECT dirty FROM dre_search_profile_state WHERE profile = 'site_items_4'"));
    }

    /** Selected before it was paused, a failure in between showed visitors its old generation. */
    public function testACorpusThatCannotBePausedIsNotSelected(): void
    {
        $this->site = $this->site('wm2w', 'Two wheels', true, 4);
        $this->db->executeStatement('DROP TABLE dre_search_profile_state');
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'own_corpus' => '1']);

        self::assertSame([], (new SiteSelectionStore($this->db))->all());
        self::assertSame('error', $this->flashes[0][0]);
        self::assertStringContainsString('could not be saved', (string) $this->flashes[0][1]);
        self::assertCount(1, $this->log->events);
    }

    public function testASiteGoesBackToTheDefault(): void
    {
        $this->site = $this->site('wm2w', 'Two wheels', true, 4);
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'corpora' => ['research_items']]);
        $this->call('siteCorporaAction', ['corpora_mode' => 'default', 'corpora' => ['research_items']]);
        self::assertSame([], (new SiteSelectionStore($this->db))->all());
        self::assertSame('This site now searches the module’s default corpora.', $this->flashes[1][1]);
    }

    public function testChoosingCorporaNeedsUpdateRightsAPostAndAToken(): void
    {
        $this->site = $this->site('wm2w', 'Two wheels', false, 4);
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'own_corpus' => '1']);
        $this->site = $this->site('wm2w', 'Two wheels', true, 4);
        $this->call('siteCorporaAction', null);
        $this->call('siteCorporaAction', ['corpora_mode' => 'custom', 'csrf' => 'forged']);
        self::assertSame([], (new SiteSelectionStore($this->db))->all());
        self::assertSame([
            ['error', 'You do not have permission to manage search for this site.'],
            ['error', 'Invalid form submission. Please try again.'],
        ], $this->flashes);
    }

    // Popular-search moderation

    public function testAGetModeratesNothing(): void
    {
        $this->call('moderateAction', null, ['profile' => 'research_items', 'approve' => 'kenya']);
        self::assertSame([], (new PopularModeration($this->db))->decisions('research_items'));
        self::assertSame([], $this->flashes);
        self::assertSame([['admin/dre-search', [], ['fragment' => 'dre-search-popular']]], $this->redirects);
    }

    public function testAModerationPostWithoutAValidCsrfTokenIsRefused(): void
    {
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => 'kenya', 'csrf' => 'forged']);
        self::assertSame([], (new PopularModeration($this->db))->decisions('research_items'));
        self::assertSame([['error', 'Invalid form submission. Please try again.']], $this->flashes);
    }

    public function testApproveHideAndRevokeAreRecordedAndConfirmed(): void
    {
        $moderation = new PopularModeration($this->db);
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => '  Kenya  drums ']);
        $this->call('moderateAction', ['profile' => 'research_items', 'hide' => 'offensive']);
        self::assertSame(['kenya drums' => 'Kenya drums'], $moderation->approved('research_items'), 'Stored cleaned, under its folded key.');
        self::assertSame('hidden', $moderation->decisions('research_items')['offensive']['status']);

        $this->call('moderateAction', ['profile' => 'research_items', 'revoke' => 'KENYA DRUMS']);
        $this->call('moderateAction', ['profile' => 'research_items', 'revoke' => 'never decided']);
        self::assertSame([], $moderation->approved('research_items'));

        $texts = array_map(static fn(array $flash): string => $flash[0] . ': ' . $flash[1], $this->flashes);
        self::assertSame([
            'success: Approved “Kenya drums”: it can now appear among the popular searches of Research items.',
            'success: Hid “offensive” from the popular searches of Research items.',
            'success: Withdrew the decision on “KENYA DRUMS” for Research items: it is back in review and not shown.',
            'success: There was no decision on “never decided” for Research items to withdraw.',
        ], $texts);
        foreach ($this->flashes as [, $message]) {
            self::assertInstanceOf(Message::class, $message);
            self::assertTrue($message->escapeHtml(), 'The query is visitor-typed text: it is escaped.');
        }
        self::assertSame(array_fill(0, 4, ['admin/dre-search', [], ['fragment' => 'dre-search-popular']]), $this->redirects);
    }

    public function testAQueryThatCouldNeverBeShownIsRefused(): void
    {
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => 'jane.doe@example.org']);
        self::assertSame([], (new PopularModeration($this->db))->decisions('research_items'));
        self::assertSame([['error', 'This query can never be shown to visitors (too short or long, or shaped like personal data).']], $this->flashes);
    }

    public function testAModerationPostWithoutADecisionOrCorpusIsRefused(): void
    {
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => '']);
        $this->call('moderateAction', ['profile' => 'nope', 'approve' => 'kenya']);
        self::assertSame([['error', 'No moderation decision was submitted.'], ['error', 'Unknown search profile.']], $this->flashes);
    }

    public function testModerationWithoutItsStoreIsRefused(): void
    {
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => 'kenya'], moderation: false);
        self::assertSame([['error', 'No moderation decision was submitted.']], $this->flashes);
    }

    public function testADecisionThatCannotBeSavedIsLoggedAndReported(): void
    {
        $this->db->executeStatement('DROP TABLE dre_search_popular_moderation');
        $this->call('moderateAction', ['profile' => 'research_items', 'approve' => 'kenya']);
        self::assertSame(
            [['error', 'The decision could not be saved. If the module was just updated, run its upgrade under Modules.']],
            $this->flashes,
        );
        self::assertCount(1, $this->log->events);
        self::assertStringStartsWith('DRESearch: could not save a popular-search decision: ', (string) $this->log->events[0]['message']);
    }

    public function testASiteAdminModeratesOnlyTheSitesOwnCorpora(): void
    {
        $this->site = $this->site('amira');
        $this->call('siteModerateAction', ['profile' => 'icdl_bibliography', 'approve' => 'kenya']);
        $this->call('siteModerateAction', ['profile' => 'research_items', 'approve' => 'kenya']);
        self::assertSame([], (new PopularModeration($this->db))->decisions('icdl_bibliography'));
        self::assertSame(['kenya' => 'kenya'], (new PopularModeration($this->db))->approved('research_items'));
        self::assertSame(['error', 'Unknown search profile.'], $this->flashes[0]);
        self::assertSame(
            array_fill(0, 2, ['admin/site/slug/dre-search', ['site-slug' => 'amira'], ['fragment' => 'dre-search-popular']]),
            $this->redirects,
        );
    }

    /**
     * Run an action as a POST (or a GET when $post is null), with the CSRF
     * token added unless the post names its own.
     *
     * @param ?array<string,string|list<string>> $post
     * @param array<string,string> $query
     */
    private function call(
        string $action,
        ?array $post,
        array $query = [],
        ?TypesenseClientProvider $provider = null,
        bool $moderation = true,
    ): void {
        $logger = (new Logger())->addWriter($this->log = new Mock());
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $selections = new SiteSelectionStore($this->db);
        $controller = new MaintenanceController(
            $provider ?? new TypesenseClientProvider('typesense.test', 8108, 'http', 'test'),
            ProfileRegistry::fromArray($config['dre_search']['profiles'], $selections->all(), $config['dre_search']['site_corpus']),
            new RebuildStateStore($this->db),
            new ChangeQueue($this->db),
            null,
            250,
            $moderation ? new PopularModeration($this->db) : null,
            [],
            null,
            0.5,
            $selections,
            true,
        );
        $controller->setPluginManager($this->plugins($logger));

        $request = new Request();
        $request->setQuery(new Parameters($query));
        if ($post !== null) {
            $request->setMethod(Request::METHOD_POST);
            $request->setPost(new Parameters($post + ['csrf' => self::TOKEN]));
        }
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);
        self::assertInstanceOf(Response::class, $controller->{$action}());
    }

    private function plugins(Logger $logger): PluginManager
    {
        $plugins = new PluginManager(new ServiceManager());
        $plugins->setService('params', new Params());
        $plugins->setService('redirect', new class (function (string $route, array $params, array $options): void {
            $this->redirects[] = [$route, $params, $options];
        }) extends AbstractPlugin {
            public function __construct(private readonly \Closure $record)
            {
            }

            /** @param array<string,mixed> $params @param array<string,mixed> $options */
            public function toRoute(string $route, array $params = [], array $options = []): Response
            {
                ($this->record)($route, $params, $options);
                return new Response();
            }
        });
        $plugins->setService('messenger', new class (function (string $type, string|Message $message): void {
            $this->flashes[] = [$type, $message];
        }) extends AbstractPlugin {
            public function __construct(private readonly \Closure $record)
            {
            }

            public function addError(string|Message $message): void
            {
                ($this->record)('error', $message);
            }

            public function addSuccess(string|Message $message): void
            {
                ($this->record)('success', $message);
            }
        });
        $plugins->setService('jobDispatcher', new class (function (string $class, ?array $args): ?object {
            $this->jobs[] = [$class, $args];
            return $this->dispatchFails ? null : new class {
                public function getId(): int
                {
                    return 42;
                }
            };
        }) extends AbstractPlugin {
            public function __construct(private readonly \Closure $dispatch)
            {
            }

            /** @param ?array<string,mixed> $args */
            public function dispatch(string $class, ?array $args = null): ?object
            {
                return ($this->dispatch)($class, $args);
            }
        });
        $plugins->setService('url', new class extends AbstractPlugin {
            /** @param array<string,mixed> $params */
            public function fromRoute(string $route, array $params = []): string
            {
                return sprintf('/admin/%s/%s', $params['controller'] ?? '', $params['id'] ?? '');
            }
        });
        $plugins->setService('getForm', new class (fn(): MaintenanceForm => $this->form()) extends AbstractPlugin {
            public function __construct(private readonly \Closure $build)
            {
            }

            public function __invoke(string $class): MaintenanceForm
            {
                return ($this->build)();
            }
        });
        $plugins->setService('translate', new class extends AbstractPlugin {
            public function __invoke(string $text): string
            {
                return $text;
            }
        });
        $plugins->setService('identity', new class extends AbstractPlugin {
            public function __invoke(): null
            {
                return null;
            }
        });
        $plugins->setService('logger', new class ($logger) extends AbstractPlugin {
            public function __construct(private readonly Logger $logger)
            {
            }

            public function __invoke(): Logger
            {
                return $this->logger;
            }
        });
        $plugins->setService('currentSite', new class (fn(): ?SiteRepresentation => $this->site) extends AbstractPlugin {
            public function __construct(private readonly \Closure $site)
            {
            }

            public function __invoke(): ?SiteRepresentation
            {
                return ($this->site)();
            }
        });
        return $plugins;
    }

    /** The maintenance form with the CSRF field Omeka's form initialiser adds to every form. */
    private function form(): MaintenanceForm
    {
        $form = new MaintenanceForm();
        $form->add(new \Laminas\Form\Element\Text('csrf'));
        $csrf = new Input('csrf');
        $csrf->setRequired(true);
        $csrf->getValidatorChain()->attach(new Identical(self::TOKEN));
        $form->getInputFilter()->add($csrf);
        return $form;
    }

    private function site(string $slug, string $title = 'A site', bool $allowed = true, int $id = 1): SiteRepresentation
    {
        return new class ($slug, $title, $allowed, $id) extends SiteRepresentation {
            /** The representation's own constructor needs an entity and an API adapter; none is read here. */
            public function __construct(
                private readonly string $siteSlug,
                private readonly string $siteTitle,
                private readonly bool $allowed,
                private readonly int $siteId,
            ) {
            }

            public function id(): int
            {
                return $this->siteId;
            }

            public function slug(): string
            {
                return $this->siteSlug;
            }

            public function title(): string
            {
                return $this->siteTitle;
            }

            public function userIsAllowed($privilege): bool
            {
                return $privilege === 'update' && $this->allowed;
            }
        };
    }
}
