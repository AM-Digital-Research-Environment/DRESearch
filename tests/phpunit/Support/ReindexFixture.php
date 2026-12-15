<?php

declare(strict_types=1);

namespace DRESearch\Test\Support;

use Doctrine\DBAL\DriverManager;
use DRESearch\Indexer\RebuildStateStore;
use DRESearch\Indexer\ReindexOrchestrator;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use Laminas\Log\Logger;
use Laminas\Log\Writer\Mock;

/**
 * A reindex orchestrator that never reaches a database or a server: the
 * connection is an empty SQLite database, so every corpus fails at its
 * rebuild lock (SQLite has no GET_LOCK()), after the orchestrator has chosen
 * the order, synced the word sets and logged the corpus' start. That is
 * enough to observe what the orchestrator and the jobs decide, not a rebuild.
 */
trait ReindexFixture
{
    private Mock $log;

    /**
     * The module's own profile definitions, listed with value corpora first
     * so that running them in config order would be visibly wrong. Two
     * corpora name the `icdl` site; `research_items` names none.
     */
    private function registry(): ProfileRegistry
    {
        $profiles = (require dirname(__DIR__, 3) . '/config/module.config.php')['dre_search']['profiles'];
        $config = [];
        foreach (['icdl_people', 'research_items', 'icdl_subjects', 'icdl_bibliography'] as $name) {
            $config[$name] = $profiles[$name];
        }
        return ProfileRegistry::fromArray($config);
    }

    private function logger(): Logger
    {
        $this->log = new Mock();
        return (new Logger())->addWriter($this->log);
    }

    private function orchestrator(TypesenseClientProvider $provider, ?ProfileRegistry $registry = null, ?Logger $logger = null): ReindexOrchestrator
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        return new ReindexOrchestrator(
            $db,
            $provider,
            $registry ?? $this->registry(),
            new RebuildStateStore($db),
            $logger ?? $this->logger(),
            0,
            0.5,
            0,
        );
    }

    /** @return list<string> the corpora a rebuild was started for, in order */
    private function started(): array
    {
        $started = [];
        foreach ($this->log->events as $event) {
            if (preg_match("/^DRESearch: Starting reindex of '([^']+)'/", (string) $event['message'], $match) === 1) {
                $started[] = $match[1];
            }
        }
        return $started;
    }

    /** @return list<array<string,mixed>> logged events at a priority name (INFO, WARN, ERR) */
    private function events(string $priority): array
    {
        return array_values(array_filter($this->log->events, static fn(array $event): bool => $event['priorityName'] === $priority));
    }

    /** @return list<string> the messages logged at a priority name */
    private function messages(string $priority): array
    {
        return array_map(static fn(array $event): string => (string) $event['message'], $this->events($priority));
    }
}
