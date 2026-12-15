<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DRESearch\Indexer\IncrementalIndexer;
use DRESearch\Indexer\ReindexOrchestrator;
use DRESearch\Indexer\SynonymsSync;
use DRESearch\Indexer\WorkerLease;
use DRESearch\Job\DrainSearchChanges;
use DRESearch\Job\IndexAllSearchProfiles;
use DRESearch\Job\IndexSearchProfile;
use DRESearch\Job\ProvisionAnalytics;
use DRESearch\Job\SyncStopwords;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Test\Support\ReindexFixture;
use DRESearch\Test\Support\Typesense\ScriptedTransport;
use Laminas\ServiceManager\ServiceManager;
use Omeka\Entity\Job;
use Omeka\Job\AbstractJob;
use PHPUnit\Framework\TestCase;

/**
 * The five background jobs, run as Omeka's runner runs them: built with a job
 * entity and the service container, then perform(). The entity manager is a
 * stand-in that answers the job-status query behind shouldStop(), so a stop
 * request reaches the work the way it does in production.
 */
final class SearchJobsTest extends TestCase
{
    use ReindexFixture;

    private const JOB_ID = 42;

    private ScriptedTransport $typesense;
    private ServiceManager $services;
    private string $status = Job::STATUS_IN_PROGRESS;
    /** @var list<mixed> job ids shouldStop() asked the entity manager about */
    private array $statusQueries = [];

    protected function setUp(): void
    {
        if (!class_exists(AbstractJob::class) || !class_exists(DriverManager::class)) {
            self::markTestSkipped('Requires Omeka core (Omeka\Job, Doctrine DBAL, Laminas).');
        }
        $this->typesense = new ScriptedTransport();
        $this->services = new ServiceManager();
        $this->services->setService('Omeka\Logger', $this->logger());
        $this->services->setService('Omeka\EntityManager', $this->entityManager());
        $this->services->setService(ProfileRegistry::class, $this->registry());
    }

    // IndexSearchProfile

    public function testAProfileJobFailsLoudlyOnAnUnknownProfile(): void
    {
        $this->useOrchestrator($this->typesense->provider());
        try {
            $this->perform(IndexSearchProfile::class, ['profile' => 'nope']);
            self::fail('An unknown profile was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertSame('Unknown search profile "nope".', $error->getMessage());
        }
        $errors = $this->events('ERR');
        self::assertCount(1, $errors);
        self::assertSame('DRESearch: reindex failed — Unknown search profile "nope".', $errors[0]['message']);
        self::assertSame(['profile' => 'nope', 'job' => '42', 'error' => 'Unknown search profile "nope".'], $errors[0]['extra']);
    }

    public function testAProfileJobRebuildsTheNamedCorpusUnderItsJobId(): void
    {
        $this->useOrchestrator($this->typesense->provider());
        try {
            $this->perform(IndexSearchProfile::class, ['profile' => 'icdl_people', 'allow_shrink' => true]);
            self::fail('A failed rebuild was not rethrown: Omeka would mark the job completed.');
        } catch (\Doctrine\DBAL\Exception) {
        }
        self::assertSame(['icdl_people'], $this->started());
        $start = $this->lastEvent('INFO');
        self::assertSame('42', $start['extra']['job'], 'The rebuild is logged under the Omeka job id.');
        self::assertSame('icdl_people', $this->events('ERR')[0]['extra']['profile']);
    }

    public function testAProfileJobWithoutTypesenseCompletesAsSkipped(): void
    {
        $this->useOrchestrator(new TypesenseClientProvider('', 0, 'http', ''));
        $this->perform(IndexSearchProfile::class, ['profile' => 'research_items']);
        $done = $this->events('INFO');
        self::assertSame('DRESearch: reindex complete', $done[0]['message']);
        self::assertSame(['profile' => 'research_items', 'job' => '42', 'skipped' => true], $done[0]['extra']);
    }

    // IndexAllSearchProfiles

    public function testAnAllJobReportsEveryFailedCorpusAndRethrows(): void
    {
        $this->useOrchestrator($this->typesense->provider());
        try {
            $this->perform(IndexAllSearchProfiles::class, ['allow_shrink' => false]);
            self::fail('A failed run was not rethrown.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Reindex-all finished with 4 of 4 corpora failing', $error->getMessage());
        }
        self::assertSame(['research_items', 'icdl_bibliography', 'icdl_people', 'icdl_subjects'], $this->started());
        $summary = $this->lastEvent('ERR');
        self::assertStringStartsWith('DRESearch: reindex failed — Reindex-all finished with', (string) $summary['message']);
        self::assertSame('42', $summary['extra']['job']);
        self::assertArrayNotHasKey('site', $summary['extra']);
    }

    public function testASiteArgumentIsTrimmedAndLimitsTheRun(): void
    {
        $this->useOrchestrator($this->typesense->provider());
        try {
            $this->perform(IndexAllSearchProfiles::class, ['site' => ' icdl ']);
            self::fail('A failed run was not rethrown.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Reindex site "icdl" finished with 3 of 3', $error->getMessage());
        }
        self::assertSame(['icdl_bibliography', 'icdl_people', 'icdl_subjects'], $this->started());
        $summary = $this->lastEvent('ERR');
        self::assertSame('icdl', $summary['extra']['site']);
    }

    public function testAnAllJobRefusesAnUnknownSite(): void
    {
        $this->useOrchestrator($this->typesense->provider());
        $this->expectExceptionMessage('Unknown search site "nowhere".');
        $this->perform(IndexAllSearchProfiles::class, ['site' => 'nowhere']);
    }

    public function testAStoppedAllJobEndsWithAWarningNotAnError(): void
    {
        $this->status = Job::STATUS_STOPPING;
        $this->useOrchestrator($this->typesense->provider());
        $this->perform(IndexAllSearchProfiles::class, []);
        self::assertSame(['DRESearch: Reindex-all stopped after 0 of 4 corpora; live aliases were preserved.'], $this->messages('WARN'));
        self::assertSame([], $this->messages('ERR'));
        self::assertSame([], $this->started());
        self::assertSame([self::JOB_ID], $this->statusQueries, 'Stopping is read from this job\'s own row.');
    }

    public function testAnAllJobWithoutTypesenseCompletesAsSkipped(): void
    {
        $this->useOrchestrator(new TypesenseClientProvider('', 0, 'http', ''));
        $this->perform(IndexAllSearchProfiles::class, ['site' => 'icdl']);
        $done = $this->events('INFO');
        self::assertSame('DRESearch: site reindex complete', $done[0]['message']);
        self::assertSame(['job' => '42', 'site' => 'icdl', 'skipped' => true], $done[0]['extra']);
    }

    // DrainSearchChanges

    public function testTheDrainJobReleasesTheLeaseWhenNothingIsRequested(): void
    {
        $db = $this->workerDatabase();
        $this->perform(DrainSearchChanges::class, null);
        $lease = (new WorkerLease($db))->status();
        self::assertFalse($lease['alive'], 'The worker gave the lease back.');
        self::assertFalse($lease['requested']);
        self::assertSame([self::JOB_ID], $this->statusQueries, 'The worker asked once whether to stop.');
    }

    public function testAStoppedDrainJobLeavesTheWorkRequestedForTheNextWorker(): void
    {
        $this->status = Job::STATUS_STOPPING;
        $db = $this->workerDatabase();
        $this->perform(DrainSearchChanges::class, null);
        $lease = (new WorkerLease($db))->status();
        self::assertFalse($lease['alive']);
        self::assertTrue($lease['requested'], 'A stop must not lose queued work.');
    }

    public function testADrainFailureFailsTheJob(): void
    {
        // No lease table: the worker cannot begin a pass.
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->useIndexer($db);
        $this->expectException(\Doctrine\DBAL\Exception::class);
        $this->perform(DrainSearchChanges::class, null);
    }

    // ProvisionAnalytics

    public function testAnalyticsProvisioningNeedsTypesense(): void
    {
        $this->services->setService(TypesenseClientProvider::class, new TypesenseClientProvider('', 0, 'http', ''));
        $this->expectExceptionMessage('Typesense is not configured.');
        $this->perform(ProvisionAnalytics::class, null);
    }

    public function testAnalyticsProvisioningWritesTwoRulesPerCorpus(): void
    {
        $this->services->setService(TypesenseClientProvider::class, $this->typesense->provider());
        $this->perform(ProvisionAnalytics::class, null);
        self::assertCount(8, $this->typesense->matching('#^PUT /analytics/rules/#'));
        self::assertSame('DRESearch: analytics provisioning complete', $this->lastEvent('INFO')['message']);
        self::assertTrue($this->lastEvent('INFO')['extra']['enabled']);
    }

    public function testAnalyticsProvisioningThatTypesenseRefusesFailsTheJobWithItsReason(): void
    {
        $this->typesense->answers['#^PUT /analytics/rules/#'] = [400, '{"message":"Analytics is not enabled."}'];
        $this->services->setService(TypesenseClientProvider::class, $this->typesense->provider());
        try {
            $this->perform(ProvisionAnalytics::class, null);
            self::fail('Refused provisioning completed.');
        } catch (\RuntimeException $error) {
            self::assertStringStartsWith('Analytics provisioning failed. Enable search analytics', $error->getMessage());
            self::assertStringContainsString('Analytics is not enabled.', $error->getMessage(), 'The first rule\'s reason is shown.');
        }
    }

    // SyncStopwords

    public function testTheStopwordJobSkipsWithoutTypesense(): void
    {
        $this->services->setService(TypesenseClientProvider::class, new TypesenseClientProvider('', 0, 'http', ''));
        $this->perform(SyncStopwords::class, null);
        self::assertCount(1, $this->messages('WARN'));
        self::assertStringStartsWith('DRESearch: Typesense is not configured — stopwords sync skipped.', $this->messages('WARN')[0]);
    }

    public function testTheStopwordJobPutsBothWordSets(): void
    {
        $this->services->setService(TypesenseClientProvider::class, $this->typesense->provider());
        $this->perform(SyncStopwords::class, null);
        self::assertSame(['PUT /stopwords/dre_default', 'PUT /synonym_sets/dre_synonyms'], $this->typesense->requests);
        $done = $this->events('INFO');
        self::assertSame('DRESearch: stopwords and synonyms synced', $done[0]['message']);
        self::assertSame('dre_default', $done[0]['extra']['set']);
        self::assertSame(count(SynonymsSync::items(dirname(__DIR__, 2) . '/data/synonyms.json')), $done[0]['extra']['synonym_groups']);
    }

    public function testAFailedStopwordSyncFailsTheJob(): void
    {
        $this->typesense->answers['#^PUT /synonym_sets/#'] = [400, '{"message":"Bad synonyms"}'];
        $this->services->setService(TypesenseClientProvider::class, $this->typesense->provider());
        try {
            $this->perform(SyncStopwords::class, null);
            self::fail('A failed sync completed.');
        } catch (\Typesense\Exceptions\RequestMalformed $error) {
            self::assertStringContainsString('Bad synonyms', $error->getMessage());
        }
        self::assertSame(['DRESearch: stopwords/synonyms sync failed — Bad synonyms'], $this->messages('ERR'));
    }

    /** @param class-string<AbstractJob> $class @param array<string,mixed>|null $args */
    private function perform(string $class, ?array $args): void
    {
        $job = new Job();
        $job->setArgs($args);
        (new \ReflectionProperty(Job::class, 'id'))->setValue($job, self::JOB_ID);
        $instance = new $class($job, $this->services);
        $instance->perform();
    }

    /** @return array<string,mixed> the last event logged at a priority name */
    private function lastEvent(string $priority): array
    {
        $events = $this->events($priority);
        self::assertNotSame([], $events, 'Nothing was logged at ' . $priority . '.');
        return end($events) ?: [];
    }

    private function useOrchestrator(TypesenseClientProvider $provider): void
    {
        $this->services->setService(ReindexOrchestrator::class, $this->orchestrator(
            $provider,
            $this->services->get(ProfileRegistry::class),
            $this->services->get('Omeka\Logger'),
        ));
    }

    /** A queue and a worker lease in SQLite; Typesense is unconfigured, so a pass finds nothing to send. */
    private function workerDatabase(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE dre_search_worker (name TEXT PRIMARY KEY, requested INTEGER NOT NULL DEFAULT 0, heartbeat TEXT NULL, updated_at TEXT NOT NULL)');
        $db->executeStatement('CREATE TABLE dre_search_change (profile TEXT, item_id INTEGER, revision TEXT, queued_at TEXT, PRIMARY KEY (profile, item_id))');
        $this->useIndexer($db);
        return $db;
    }

    private function useIndexer(Connection $db): void
    {
        $this->services->setService(IncrementalIndexer::class, new IncrementalIndexer(
            $db,
            new TypesenseClientProvider('', 0, 'http', ''),
            $this->services->get(ProfileRegistry::class),
            $this->services->get('Omeka\Logger'),
        ));
    }

    /** Answers AbstractJob::shouldStop()'s DQL with $this->status, recording the job id asked about. */
    private function entityManager(): object
    {
        $test = $this;
        return new class ($test) {
            public function __construct(private readonly SearchJobsTest $test)
            {
            }

            public function createQuery(string $dql): object
            {
                return new class ($this->test) {
                    public function __construct(private readonly SearchJobsTest $test)
                    {
                    }

                    public function setParameter(string $name, mixed $value): self
                    {
                        $this->test->recordStatusQuery($value);
                        return $this;
                    }

                    public function getSingleScalarResult(): string
                    {
                        return $this->test->jobStatus();
                    }
                };
            }
        };
    }

    /** @internal for the entity-manager stand-in */
    public function recordStatusQuery(mixed $jobId): void
    {
        $this->statusQueries[] = $jobId;
    }

    /** @internal for the entity-manager stand-in */
    public function jobStatus(): string
    {
        return $this->status;
    }
}
