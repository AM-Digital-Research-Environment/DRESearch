<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DRESearch\Search\BlockScopeResolver;
use DRESearch\Search\SearchProxy;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use PHPUnit\Framework\TestCase;

/** The proxy's own orchestration, without a Typesense to answer it. */
final class SearchProxyTest extends TestCase
{
    use ProfileFixture;

    protected function setUp(): void
    {
        if (!class_exists(DriverManager::class)) {
            self::markTestSkipped('Requires Omeka core (Doctrine DBAL).');
        }
    }

    public function testFederatedSearchResolvesTheBlockScopeOnce(): void
    {
        $db = $this->blockDatabase();
        $log = new \Doctrine\DBAL\Logging\DebugStack();
        $db->getConfiguration()->setSQLLogger($log);
        // Nothing listens there: the counts and the active search both fail
        // fast, which is all this test needs to reach the active search.
        $provider = new TypesenseClientProvider('127.0.0.1', 18199, 'http', 'k', 2.0, 2.0, 0.5);

        $result = $this->proxy($provider, $db)->searchAll('research_items', ['q' => 'river', 'block_id' => 7]);

        self::assertFalse($result['available']);
        $lookups = array_filter(
            $log->queries,
            static fn(array $query): bool => str_contains((string) $query['sql'], 'site_page_block'),
        );
        self::assertCount(1, $lookups, 'The active search reuses the scope searchAll() resolved.');
    }

    /**
     * A map whose pages came back short used to be refused without a word in
     * the log, unlike an export. Both now log a failed request as the
     * operation and a short pull as `<operation>_verification`.
     */
    public function testShortAndFailedBulkPullsAreLogged(): void
    {
        $writer = new \Laminas\Log\Writer\Mock();
        $proxy = $this->proxy(new TypesenseClientProvider('', 0, 'http', ''), $this->blockDatabase(), $writer);
        $pull = new \ReflectionMethod($proxy, 'pull');
        $profile = $this->researchItems();

        $short = static fn(int $page): array => ['found' => 3, 'hits' => [['document' => ['id' => '1']]]];
        self::assertNull($pull->invoke($proxy, 'map', new \DRESearch\Search\BulkPager(1000), $short, $profile, 'req-1'));
        $down = static fn(int $page): array => throw new \RuntimeException('Typesense is down');
        self::assertNull($pull->invoke($proxy, 'export', new \DRESearch\Search\BulkPager(1000), $down, $profile, 'req-2'));

        self::assertSame(
            [['map_verification', 'req-1'], ['export', 'req-2']],
            array_map(static fn(array $event): array => [$event['extra']['operation'], $event['extra']['request_id']], $writer->events),
        );
        self::assertSame('Typesense returned 1 of 3 expected documents.', $writer->events[0]['extra']['message']);
    }

    /**
     * The circuit breaker: a connection failure anywhere in the cause chain
     * stops every later call in the request from waiting out its own connect
     * timeout. Any other failure (a 500, a timeout reading a reply) leaves
     * the client in use, and a refused search key is forgotten instead.
     */
    public function testAConnectionFailureOpensTheBreakerForTheRestOfTheRequest(): void
    {
        $failures = [
            'other' => [new \RuntimeException('500 from Typesense'), false],
            // What it answers when a search reaches its time limit with nothing
            // found: the server is alive, only this search is given up.
            'a search over its limit' => [new \Typesense\Exceptions\TypesenseClientError('Request Timeout', 408), false],
            'refused key' => [new \Typesense\Exceptions\RequestUnauthorized('Forbidden'), false],
            'connect, wrapped' => [new \RuntimeException('search failed', 0, new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('POST', 'http://127.0.0.1:18199/multi_search'),
            )), true],
        ];
        foreach ($failures as $name => [$error, $opens]) {
            $proxy = $this->proxy(new TypesenseClientProvider('127.0.0.1', 18199, 'http', 'k'), $this->blockDatabase());
            $client = new \ReflectionMethod($proxy, 'client');
            self::assertNotNull($client->invoke($proxy), $name . ': a configured client is used.');

            (new \ReflectionMethod($proxy, 'noteFailure'))->invoke($proxy, $error);

            self::assertSame($opens, !is_object($client->invoke($proxy)), $name);
            self::assertSame($opens, !is_object($client->invoke($proxy, true)), $name . ', admin key');
        }
    }

    /**
     * A slow query is not an outage: a read timeout spares the rest of this
     * request, and only a third one within the window turns search off for
     * everybody. It used to take one.
     */
    public function testAReadTimeoutClosesOnlyThisRequestUntilItRepeats(): void
    {
        $request = new \GuzzleHttp\Psr7\Request('POST', 'http://127.0.0.1:18199/multi_search');
        $timeout = new \RuntimeException('search failed', 0, new \GuzzleHttp\Exception\NetworkTimeoutException('Operation timed out', $request));
        $shared = function_exists('apcu_enabled') && apcu_enabled();
        // A key of its own, so no other test's breaker is read or opened.
        $key = 'k-' . bin2hex(random_bytes(4));
        $seen = [];
        for ($i = 1; $i <= 4; $i++) {
            $proxy = $this->proxy(new TypesenseClientProvider('127.0.0.1', 18199, 'http', $key), $this->blockDatabase());
            $client = new \ReflectionMethod($proxy, 'client');
            $seen[] = is_object($client->invoke($proxy));
            (new \ReflectionMethod($proxy, 'noteFailure'))->invoke($proxy, $timeout);
            self::assertNull($client->invoke($proxy), 'The rest of the request never waits it out again.');
        }
        self::assertSame($shared ? [true, true, true, false] : [true, true, true, true], $seen);
    }

    /** A page opens on a corpus that can answer, not on a paused one. */
    public function testThePageOpensOnACorpusThatAnswers(): void
    {
        $db = $this->blockDatabase();
        $db->executeStatement('CREATE TABLE dre_search_profile_state (profile TEXT, dirty INTEGER)');
        $db->executeStatement('CREATE TABLE dre_search_change (profile TEXT, item_id INTEGER, queued_at TEXT)');
        $items = $this->researchItems();
        $other = \DRESearch\Settings\SearchProfile::fromArray('other', [
            'label' => 'Other', 'collection' => 'other_current', 'template_id' => 11, 'query_by' => 'title', 'facets' => [],
        ]);
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter(new \Laminas\Log\Writer\Noop());
        $proxy = new SearchProxy(
            new TypesenseClientProvider('', 0, 'http', ''),
            new ProfileRegistry(['research_items' => $items, 'other' => $other]),
            new BlockScopeResolver($db),
            $logger,
            [],
            $db,
        );
        self::assertSame($items, $proxy->openingProfile($items, [$items, $other]));
        $db->insert('dre_search_profile_state', ['profile' => 'research_items', 'dirty' => 1]);
        self::assertSame($other, $proxy->openingProfile($items, [$items, $other]));
        $db->insert('dre_search_profile_state', ['profile' => 'other', 'dirty' => 1]);
        self::assertSame($items, $proxy->openingProfile($items, [$items, $other]), 'None can answer: keep the configured one.');
    }

    /** One pending record is hidden by its id; a value corpus has none to hide, so it pauses. */
    public function testAPendingChangePausesAValueCorpusAndHidesARecordElsewhere(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE dre_search_profile_state (profile TEXT, dirty INTEGER)');
        $db->executeStatement('CREATE TABLE dre_search_change (profile TEXT, item_id INTEGER, queued_at TEXT)');
        foreach (['records', 'names'] as $profile) {
            $db->insert('dre_search_change', ['profile' => $profile, 'item_id' => 5, 'queued_at' => gmdate('Y-m-d H:i:s')]);
        }
        $gate = new \DRESearch\Search\ReadinessGate($db, wholeCorpora: ['names']);
        self::assertEquals([
            'records' => ['ready' => true, 'exclude' => [5]],
            'names' => ['ready' => false, 'exclude' => []],
        ], $gate->check(['records', 'names']));
    }

    /**
     * A refined search tries the facet recount first. When that fails on the
     * network, the plain search it falls back to would only wait out a second
     * connect timeout and log the outage twice.
     */
    public function testARefinedSearchDuringAnOutageTriesOnce(): void
    {
        $writer = new \Laminas\Log\Writer\Mock();
        $proxy = $this->proxy(new TypesenseClientProvider('127.0.0.1', 18199, 'http', 'k', 2.0, 2.0, 0.5), $this->blockDatabase(), $writer);

        $result = $proxy->search('research_items', ['q' => 'river', 'filters' => ['type_s' => ['Book']]]);

        self::assertFalse($result['available']);
        $failed = array_values(array_filter(
            $writer->events,
            static fn(array $event): bool => $event['message'] === 'DRESearch backend request failed',
        ));
        self::assertSame(['facet_recount'], array_map(static fn(array $event): string => $event['extra']['operation'], $failed));
    }

    /** With the breaker open, a search answers "unavailable" without a request. */
    public function testAnOpenBreakerAnswersUnavailableAtOnce(): void
    {
        $proxy = $this->proxy(new TypesenseClientProvider('127.0.0.1', 18199, 'http', 'k', 2.0, 2.0, 0.5), $this->blockDatabase());
        (new \ReflectionProperty($proxy, 'backendDown'))->setValue($proxy, true);
        // Building the Typesense client (HTTP client discovery) is slow on a
        // cold process and is not what is measured: build it first.
        self::assertNull((new \ReflectionMethod($proxy, 'client'))->invoke($proxy));

        $started = hrtime(true);
        $result = $proxy->search('research_items', ['q' => 'river']);
        self::assertFalse($result['available']);
        self::assertLessThan(0.4, (hrtime(true) - $started) / 1e9, 'No connect timeout was waited out.');
    }

    private function proxy(TypesenseClientProvider $provider, Connection $db, ?\Laminas\Log\Writer\WriterInterface $writer = null): SearchProxy
    {
        $logger = new \Laminas\Log\Logger();
        $logger->addWriter($writer ?? new \Laminas\Log\Writer\Noop());
        return new SearchProxy(
            $provider,
            new ProfileRegistry(['research_items' => $this->researchItems()]),
            new BlockScopeResolver($db),
            $logger,
        );
    }

    /** A small profile under the name the stored `dreSearch` layout maps to. */
    private function researchItems(): \DRESearch\Settings\SearchProfile
    {
        return \DRESearch\Settings\SearchProfile::fromArray('research_items', [
            'label' => 'Research items',
            'collection' => 'records_current',
            'template_id' => 10,
            'query_by' => 'title',
            'facets' => ['type_s' => ['property' => 'dcterms:type', 'label' => 'Type', 'array' => false]],
        ]);
    }

    /** One saved research-items block (layout `dreSearch`) with a locked filter. */
    private function blockDatabase(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE site_page_block (id INTEGER PRIMARY KEY, page_id INTEGER, layout TEXT, data TEXT)');
        $db->executeStatement(
            'INSERT INTO site_page_block (id, layout, data) VALUES (7, ?, ?)',
            ['dreSearch', json_encode(['locked_filter' => 'type_s:=`Book`'], JSON_THROW_ON_ERROR)],
        );
        return $db;
    }
}
