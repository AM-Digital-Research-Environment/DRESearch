<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Closure;
use Doctrine\DBAL\Connection;
use DRESearch\Indexer\Exception\ReindexCancelledException;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\SearchProfile;
use DRESearch\Settings\ProfileRegistry;
use Laminas\Log\LoggerInterface;
use Typesense\Client;

/** Shared dependency graph for the one-profile and all-profile reindex jobs. */
final class ReindexOrchestrator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TypesenseClientProvider $provider,
        private readonly ProfileRegistry $registry,
        private readonly RebuildStateStore $stateStore,
        private readonly LoggerInterface $logger,
        private readonly int $retentionDays = 0,
        private readonly float $minRetainedRatio = 0.5,
        /** Seconds to wait for a starting Typesense (it answers 503 while loading). */
        private readonly int $readyWaitSeconds = 120,
    ) {
    }

    /** @param Closure():bool $cancel @return array<string,mixed> */
    public function runOne(string $profileName, string $jobId, Closure $cancel, bool $allowShrink = false): array
    {
        $client = $this->provider->getIndexClient();
        if ($client === null) {
            $this->logger->warn('DRESearch: Typesense is not configured — reindex skipped.');
            return ['skipped' => true];
        }
        $this->awaitReady($client, $cancel);
        // ProfileRegistry::get('') answers the default profile; a job or CLI
        // call that names no corpus must fail, not rebuild the first one.
        $profile = $profileName === '' ? null : $this->registry->get($profileName);
        if ($profile === null) {
            throw new \InvalidArgumentException(sprintf('Unknown search profile "%s".', $profileName));
        }
        $this->syncStopwords($client);
        $stats = $this->runProfile($client, $profile, $jobId, $cancel, $allowShrink);
        // The names and subjects indexed from this corpus read the same
        // records. A rebuild is how a change no event announced (SQL, an import
        // behind the API) reaches the index, so it must reach them too.
        foreach ($this->registry->valueCorporaOf($profile->name()) as $name) {
            $dependent = $this->registry->get($name);
            if ($dependent !== null) {
                $stats['value_corpora'][$name] = $this->runProfile($client, $dependent, $jobId, $cancel, $allowShrink);
            }
        }
        $stats['analytics'] = (new AnalyticsSync($client, $this->registry, $this->logger))->sync();
        return $stats;
    }

    /** @param Closure():bool $cancel @return array<string,mixed> */
    public function runAll(string $jobId, Closure $cancel, bool $allowShrink = false): array
    {
        return $this->runProfiles(array_values($this->registry->all()), $jobId, $cancel, $allowShrink, 'Reindex-all');
    }

    /**
     * Rebuild every active corpus belonging to one site group: `'default'`
     * targets the unscoped corpora (`sites: []`), while a site slug (e.g.
     * `'icdl'`) targets `ProfileRegistry::forSite($siteKey)`. Non-value
     * corpora always run before dependent `value` corpora.
     *
     * @param Closure():bool $cancel
     * @return array<string,mixed>
     */
    public function runSite(string $siteKey, string $jobId, Closure $cancel, bool $allowShrink = false): array
    {
        $slug = $siteKey === 'default' ? null : $siteKey;
        if ($slug !== null && !$this->registry->claimsSite($slug)) {
            throw new \InvalidArgumentException(sprintf('Unknown search site "%s".', $siteKey));
        }
        $profiles = $this->registry->forSite($slug);
        if ($profiles === []) {
            throw new \InvalidArgumentException(sprintf('No active search profiles are configured for site "%s".', $siteKey));
        }
        return $this->runProfiles($profiles, $jobId, $cancel, $allowShrink, sprintf('Reindex site "%s"', $siteKey));
    }

    /**
     * @param list<SearchProfile> $profiles
     * @param Closure():bool $cancel
     * @return array<string,mixed>
     */
    private function runProfiles(
        array $profiles,
        string $jobId,
        Closure $cancel,
        bool $allowShrink,
        string $label,
    ): array {
        $client = $this->provider->getIndexClient();
        if ($client === null) {
            $this->logger->warn('DRESearch: Typesense is not configured — reindex skipped.');
            return ['skipped' => true];
        }
        $this->awaitReady($client, $cancel);
        $this->syncStopwords($client);
        // Run record corpora before dependent value corpora so value counts see
        // the freshly indexed state.
        $ordered = array_merge(
            array_values(array_filter($profiles, static fn(SearchProfile $p): bool => !$p->isValueCorpus())),
            array_values(array_filter($profiles, static fn(SearchProfile $p): bool => $p->isValueCorpus())),
        );
        $total = count($ordered);
        $done = 0;
        $failed = [];
        $results = [];
        foreach ($ordered as $profile) {
            if ($cancel()) {
                throw new ReindexCancelledException(sprintf(
                    '%s stopped after %d of %d corpora; live aliases were preserved.',
                    $label,
                    $done,
                    $total,
                ));
            }
            try {
                $results[$profile->name()] = $this->runProfile($client, $profile, $jobId, $cancel, $allowShrink);
                $done++;
                $this->logger->info(sprintf(
                    'DRESearch: [%d/%d] "%s" complete',
                    $done,
                    $total,
                    $profile->label(),
                ), $results[$profile->name()]);
            } catch (ReindexCancelledException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $failed[] = sprintf('%s (%s)', $profile->label(), $e->getMessage());
                $this->logger->err(sprintf(
                    'DRESearch: reindex of "%s" failed — %s',
                    $profile->label(),
                    $e->getMessage(),
                ), ['profile' => $profile->name(), 'job' => $jobId, 'error' => $e->getMessage()]);
            }
        }
        $analytics = (new AnalyticsSync($client, $this->registry, $this->logger))->sync();
        if ($failed !== []) {
            // Carry each corpus' reason into the summary: this exception is what
            // the admin UI surfaces, and hunting the per-corpus log line for it
            // is the difference between a readable failure and a log dig.
            throw new \RuntimeException(sprintf(
                '%s finished with %d of %d corpora failing: %s',
                $label,
                count($failed),
                $total,
                implode('; ', $failed),
            ));
        }
        return ['profiles' => $results, 'analytics' => $analytics, 'completed' => $done];
    }

    /** @param Closure():bool $cancel @return array<string,mixed> */
    private function runProfile(
        Client $client,
        SearchProfile $profile,
        string $jobId,
        Closure $cancel,
        bool $allowShrink = false,
    ): array {
        return (new Reindexer(
            $this->connection,
            new CollectionOps($client),
            $profile,
            $this->logger,
            $this->stateStore,
            $this->retentionDays,
            $jobId,
            $cancel,
            $this->minRetainedRatio,
            $allowShrink,
        ))->run();
    }

    /**
     * A Typesense that has just (re)started answers "Not Ready or Lagging"
     * while it loads its collections; starting a rebuild then fails every
     * corpus. Wait for /health instead (bounded, cancellable), then proceed
     * either way so a real outage still surfaces as a rebuild failure.
     *
     * @param Closure():bool $cancel
     */
    private function awaitReady(Client $client, Closure $cancel): void
    {
        $deadline = time() + max(0, $this->readyWaitSeconds);
        $warned = false;
        while (true) {
            try {
                if (!empty($client->health->retrieve()['ok'])) {
                    return;
                }
            } catch (\Throwable) {
            }
            if (time() >= $deadline || $cancel()) {
                return;
            }
            if (!$warned) {
                $this->logger->info('DRESearch: waiting for Typesense to finish loading before the rebuild.');
                $warned = true;
            }
            sleep(3);
        }
    }

    private function syncStopwords(Client $client): void
    {
        try {
            $stats = StopwordsSync::create($client)->sync();
            $this->logger->info('DRESearch: stopwords synced', $stats);
        } catch (\Throwable $e) {
            $this->logger->warn('DRESearch: stopwords sync failed; search will retry without them — ' . $e->getMessage(), ['error' => $e->getMessage()]);
        }
        try {
            $stats = SynonymsSync::create($client)->sync();
            $this->logger->info('DRESearch: synonyms synced', $stats);
        } catch (\Throwable $e) {
            $this->logger->warn('DRESearch: synonyms sync failed; search will retry without them — ' . $e->getMessage(), ['error' => $e->getMessage()]);
        }
    }
}
