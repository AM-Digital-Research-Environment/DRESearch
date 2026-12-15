<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\DriverManager;
use DRESearch\Indexer\Exception\ReindexCancelledException;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Test\Support\ReindexFixture;
use DRESearch\Test\Support\Typesense\ScriptedTransport;
use PHPUnit\Framework\TestCase;

/**
 * What the shared rebuild graph decides before and around each corpus: the
 * order, which site's corpora, carrying on past a failed corpus, stopping on
 * request, and the word sets and analytics around the run. Every corpus fails
 * at its lock here ({@see ReindexFixture}); a successful rebuild is covered by
 * the integration suite.
 */
final class ReindexOrchestratorTest extends TestCase
{
    use ReindexFixture;

    private ScriptedTransport $typesense;

    protected function setUp(): void
    {
        if (!class_exists(DriverManager::class)) {
            self::markTestSkipped('Requires Omeka core (Doctrine DBAL, Laminas Log).');
        }
        $this->typesense = new ScriptedTransport();
    }

    public function testRecordCorporaRunBeforeValueCorporaAndAFailureDoesNotStopTheRest(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runAll('job-1', static fn(): bool => false);
            self::fail('A run with failed corpora reported success.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Reindex-all finished with 4 of 4 corpora failing: Research items (', $error->getMessage());
            // The summary names every corpus with its own reason, in run order.
            self::assertMatchesRegularExpression(
                '/Research items \(.+\); ICDL bibliography \(.+\); ICDL creators and authors \(.+\); ICDL subject terms \(.+\)$/s',
                $error->getMessage(),
            );
        }
        self::assertSame(['research_items', 'icdl_bibliography', 'icdl_people', 'icdl_subjects'], $this->started());
        self::assertCount(4, $this->messages('ERR'), 'One error line per failed corpus.');
        foreach ($this->events('ERR') as $event) {
            self::assertSame('job-1', $event['extra']['job']);
        }
    }

    public function testTheWordSetsAreSyncedFirstAndAnalyticsAfterEvenWhenCorporaFail(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runAll('job-1', static fn(): bool => false);
        } catch (\RuntimeException) {
        }
        $requests = $this->typesense->requests;
        self::assertSame('GET /health', $requests[0]);
        self::assertSame('PUT /stopwords/dre_default', $requests[1]);
        self::assertSame('PUT /synonym_sets/dre_synonyms', $requests[2]);
        self::assertCount(8, $this->typesense->matching('#^PUT /analytics/rules/#'), 'Two rules for each of the four corpora.');
    }

    public function testASiteRebuildsOnlyItsOwnCorpora(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runSite('icdl', 'job-2', static fn(): bool => false);
            self::fail('A run with failed corpora reported success.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Reindex site "icdl" finished with 3 of 3 corpora failing', $error->getMessage());
        }
        self::assertSame(['icdl_bibliography', 'icdl_people', 'icdl_subjects'], $this->started());
    }

    public function testTheDefaultSiteKeyMeansTheCorporaThatNameNoSite(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runSite('default', 'job-3', static fn(): bool => false);
            self::fail('A run with failed corpora reported success.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Reindex site "default" finished with 1 of 1 corpora failing', $error->getMessage());
        }
        self::assertSame(['research_items'], $this->started());
    }

    public function testAnUnknownSiteIsRefusedBeforeTypesenseIsContacted(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runSite('nowhere', 'job', static fn(): bool => false);
            self::fail('An unknown site was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame('Unknown search site "nowhere".', $error->getMessage());
        }
        self::assertSame([], $this->typesense->requests);
    }

    public function testASiteWhoseCorporaAreAllDormantIsRefused(): void
    {
        $registry = new ProfileRegistry($this->registry()->all(), ['archive']);
        try {
            $this->orchestrator($this->typesense->provider(), $registry)->runSite('archive', 'job', static fn(): bool => false);
            self::fail('A site with no active corpus was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame('No active search profiles are configured for site "archive".', $error->getMessage());
        }
        self::assertSame([], $this->typesense->requests);
    }

    public function testAStopBeforeTheFirstCorpusLeavesEverythingUntouched(): void
    {
        try {
            $this->orchestrator($this->typesense->provider())->runAll('job', static fn(): bool => true);
            self::fail('A stop request was ignored.');
        } catch (ReindexCancelledException $error) {
            self::assertSame('Reindex-all stopped after 0 of 4 corpora; live aliases were preserved.', $error->getMessage());
        }
        self::assertSame([], $this->started());
        self::assertSame([], $this->typesense->matching('#^PUT /analytics/#'), 'A stopped run provisions nothing after it.');
    }

    public function testAStopIsHonouredBetweenCorpora(): void
    {
        $checks = 0;
        try {
            $this->orchestrator($this->typesense->provider())->runAll('job', static function () use (&$checks): bool {
                return ++$checks > 2;
            });
            self::fail('A stop request was ignored.');
        } catch (ReindexCancelledException $error) {
            // Neither attempted corpus completed, so none is counted as done.
            self::assertStringContainsString('stopped after 0 of 4 corpora', $error->getMessage());
        }
        self::assertSame(['research_items', 'icdl_bibliography'], $this->started());
    }

    public function testWithoutTypesenseEveryEntryPointSkipsWithAWarning(): void
    {
        $orchestrator = $this->orchestrator(new TypesenseClientProvider('', 0, 'http', ''));
        $never = static fn(): bool => false;
        self::assertSame(['skipped' => true], $orchestrator->runAll('job', $never));
        self::assertSame(['skipped' => true], $orchestrator->runSite('icdl', 'job', $never));
        self::assertSame(['skipped' => true], $orchestrator->runOne('research_items', 'job', $never));
        self::assertSame(array_fill(0, 3, 'DRESearch: Typesense is not configured — reindex skipped.'), $this->messages('WARN'));
        self::assertSame([], $this->started());
    }

    public function testOneCorpusIsNamedAndItsFailureIsNotWrapped(): void
    {
        $orchestrator = $this->orchestrator($this->typesense->provider());
        try {
            $orchestrator->runOne('nope', 'job', static fn(): bool => false);
            self::fail('An unknown profile was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame('Unknown search profile "nope".', $error->getMessage());
        }
        try {
            $orchestrator->runOne('', 'job', static fn(): bool => false);
            self::fail('An empty profile name rebuilt the default corpus.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame('Unknown search profile "".', $error->getMessage());
        }
        self::assertSame([], $this->started());

        try {
            $orchestrator->runOne('icdl_people', 'job', static fn(): bool => false);
            self::fail('A failed rebuild reported success.');
        } catch (\Doctrine\DBAL\Exception $error) {
            self::assertStringNotContainsString('finished with', $error->getMessage(), 'The corpus\' own error reaches the job.');
        }
        self::assertSame(['icdl_people'], $this->started(), 'A value corpus can be rebuilt on its own.');
    }

    public function testAFailedWordSetSyncOnlyWarns(): void
    {
        $this->typesense->answers['#^PUT /stopwords/#'] = [400, '{"message":"Bad stopwords"}'];
        $this->typesense->answers['#^PUT /synonym_sets/#'] = [400, '{"message":"Bad synonyms"}'];
        try {
            $this->orchestrator($this->typesense->provider())->runSite('default', 'job', static fn(): bool => false);
        } catch (\RuntimeException) {
        }
        $warnings = $this->messages('WARN');
        self::assertCount(2, $warnings);
        self::assertStringStartsWith('DRESearch: stopwords sync failed; search will retry without them', $warnings[0]);
        self::assertStringStartsWith('DRESearch: synonyms sync failed; search will retry without them', $warnings[1]);
        self::assertSame(['research_items'], $this->started(), 'The rebuild went ahead.');
    }

    public function testATypesenseThatIsNotReadyIsWaitedForOnlyUntilTheDeadline(): void
    {
        $this->typesense->answers['#^GET /health$#'] = [503, '{"ok":false}'];
        try {
            $this->orchestrator($this->typesense->provider())->runSite('default', 'job', static fn(): bool => false);
        } catch (\RuntimeException) {
        }
        // A zero-second wait probes once and proceeds, so a real outage still
        // surfaces as the corpus' failure rather than a hung job.
        self::assertCount(1, $this->typesense->matching('#^GET /health$#'));
        self::assertSame(['research_items'], $this->started());
    }
}
