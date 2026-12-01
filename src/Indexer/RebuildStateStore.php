<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Doctrine\DBAL\Connection;

/** Persists operator-visible rebuild state and session-owned generations. */
final class RebuildStateStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function dirtyRevision(string $profile): string
    {
        return (string) $this->connection->executeQuery(
            'SELECT dirty_revision FROM dre_search_profile_state WHERE profile = :profile',
            ['profile' => $profile],
        )->fetchOne();
    }

    public function activeJobId(string $profile): ?string
    {
        $value = $this->connection->executeQuery(
            'SELECT active_job_id FROM dre_search_profile_state WHERE profile = :profile',
            ['profile' => $profile],
        )->fetchOne();
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return list<string> Session-owned builds left by a worker that no longer holds the profile lock. */
    public function orphanedCollections(string $profile): array
    {
        $rows = $this->connection->executeQuery(
            'SELECT collection_name FROM dre_search_generation'
            . ' WHERE profile = :profile AND status IN (:building, :verifying)',
            ['profile' => $profile, 'building' => 'building', 'verifying' => 'verifying'],
        )->fetchFirstColumn();
        return array_values(array_map('strval', $rows));
    }

    public function markBuilding(
        string $profile,
        string $alias,
        string $collection,
        string $token,
        string $jobId,
    ): void {
        $now = gmdate('Y-m-d H:i:s');
        $this->connection->transactional(function (Connection $connection) use (
            $profile,
            $alias,
            $collection,
            $token,
            $jobId,
            $now,
        ): void {
            $connection->executeStatement(
                'INSERT INTO dre_search_profile_state'
                . ' (profile, collection_alias, status, active_job_id, active_collection, started_at, updated_at)'
                . ' VALUES (:profile, :alias, :status, :job, :collection, :now, :now)'
                . ' ON DUPLICATE KEY UPDATE collection_alias = VALUES(collection_alias), status = VALUES(status),'
                . ' active_job_id = VALUES(active_job_id), active_collection = VALUES(active_collection),'
                . ' started_at = VALUES(started_at), updated_at = VALUES(updated_at)',
                [
                    'profile' => $profile,
                    'alias' => $alias,
                    'collection' => $collection,
                    'status' => 'building',
                    'job' => $jobId,
                    'now' => $now,
                ],
            );
            $connection->executeStatement(
                'INSERT INTO dre_search_generation (profile, collection_name, session_token, status, created_at)'
                . ' VALUES (:profile, :collection, :token, :status, :now)'
                . ' ON DUPLICATE KEY UPDATE session_token = VALUES(session_token), status = VALUES(status)',
                ['profile' => $profile, 'collection' => $collection, 'token' => $token, 'status' => 'building', 'now' => $now],
            );
        });
    }

    public function markLive(
        string $profile,
        string $collection,
        ?string $previous,
        int $durationMs,
        int $attempted,
        int $imported,
        int $failed,
        ?string $dirtyRevision = null,
        ?int $documents = null,
    ): void {
        $now = gmdate('Y-m-d H:i:s');
        $this->connection->transactional(function (Connection $connection) use (
            $profile,
            $collection,
            $previous,
            $durationMs,
            $attempted,
            $imported,
            $failed,
            $dirtyRevision,
            $documents,
            $now,
        ): void {
            $connection->executeStatement(
                'UPDATE dre_search_generation SET status = :retired'
                . ' WHERE profile = :profile AND status IN (:live, :rollback)',
                ['retired' => 'retired', 'profile' => $profile, 'live' => 'live', 'rollback' => 'rollback'],
            );
            if ($previous !== null && $previous !== '') {
                $connection->executeStatement(
                    'UPDATE dre_search_generation SET status = :status'
                    . ' WHERE profile = :profile AND collection_name = :collection',
                    ['status' => 'rollback', 'profile' => $profile, 'collection' => $previous],
                );
            }
            $connection->executeStatement(
                'UPDATE dre_search_generation SET status = :status, promoted_at = :now'
                . ' WHERE profile = :profile AND collection_name = :collection',
                ['status' => 'live', 'now' => $now, 'profile' => $profile, 'collection' => $collection],
            );
            $connection->executeStatement(
                'UPDATE dre_search_profile_state SET status = :status, live_collection = :collection,'
                . ' previous_collection = :previous, active_job_id = NULL, active_collection = NULL,'
                . ' dirty_reason = IF(dirty_revision = :revision, NULL, dirty_reason),'
                . ' dirty = IF(dirty_revision = :revision, 0, dirty), last_success_at = :now, finished_at = :now,'
                . ' last_duration_ms = :duration, last_documents = :documents, documents_attempted = :attempted,'
                . ' documents_imported = :imported, documents_failed = :failed, last_error_code = NULL, rejected_ids = NULL,'
                . ' updated_at = :now WHERE profile = :profile',
                [
                    'revision' => $dirtyRevision ?? '',
                    'status' => 'live',
                    'collection' => $collection,
                    'previous' => $previous,
                    'now' => $now,
                    'duration' => $durationMs,
                    'documents' => $documents ?? $imported,
                    'attempted' => $attempted,
                    'imported' => $imported,
                    'failed' => $failed,
                    'profile' => $profile,
                ],
            );
        });
    }

    public function markVerifying(string $profile, int $attempted, int $imported, int $failed): void
    {
        $this->connection->executeStatement(
            'UPDATE dre_search_profile_state SET status = :status, documents_attempted = :attempted,'
            . ' documents_imported = :imported, documents_failed = :failed, updated_at = :now'
            . ' WHERE profile = :profile',
            [
                'status' => 'verifying',
                'attempted' => $attempted,
                'imported' => $imported,
                'failed' => $failed,
                'now' => gmdate('Y-m-d H:i:s'),
                'profile' => $profile,
            ],
        );
    }

    public function markTerminal(
        string $profile,
        string $status,
        string $errorCode,
        int $durationMs,
        int $attempted,
        int $imported,
        int $failed,
    ): void {
        $now = gmdate('Y-m-d H:i:s');
        $this->connection->executeStatement(
            'UPDATE dre_search_profile_state SET status = :status, active_job_id = NULL, active_collection = NULL,'
            . ' last_failure_at = :now, finished_at = :now, last_duration_ms = :duration,'
            . ' documents_attempted = :attempted, documents_imported = :imported, documents_failed = :failed,'
            . ' last_error_code = :code, updated_at = :now WHERE profile = :profile',
            [
                'status' => $status,
                'now' => $now,
                'duration' => $durationMs,
                'attempted' => $attempted,
                'imported' => $imported,
                'failed' => $failed,
                'code' => $errorCode,
                'profile' => $profile,
            ],
        );
    }

    /** @param list<string> $profiles */
    public function markDirty(array $profiles, string $reason): void
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach ($profiles as $profile) {
            $this->connection->executeStatement(
                'INSERT INTO dre_search_profile_state (profile, status, dirty, dirty_reason, dirty_revision, updated_at)'
                . ' VALUES (:profile, :status, 1, :reason, :revision, :now)'
                . ' ON DUPLICATE KEY UPDATE dirty = 1, dirty_revision = VALUES(dirty_revision), dirty_reason = VALUES(dirty_reason), updated_at = VALUES(updated_at)',
                ['revision' => bin2hex(random_bytes(16)), 'profile' => $profile, 'status' => 'stale', 'reason' => mb_substr($reason, 0, 255), 'now' => $now],
            );
        }
    }

    /**
     * Documents Typesense refused during an incremental drain. They are out of
     * the live index until their source record is fixed and saved again (or a
     * rebuild succeeds); the admin page lists them.
     *
     * Merged into the list already recorded, less $cleared (ids the drain has
     * since indexed): overwriting it dropped the ids an earlier batch or
     * drain had rejected, which were still out of search.
     *
     * @param list<int> $ids rejected now
     * @param list<int> $cleared indexed now
     */
    public function recordRejected(string $profile, array $ids, array $cleared = []): void
    {
        $stored = $this->connection->executeQuery(
            'SELECT rejected_ids FROM dre_search_profile_state WHERE profile = :profile',
            ['profile' => $profile],
        )->fetchOne();
        $before = array_values(array_filter(array_map('intval', explode(',', is_string($stored) ? $stored : ''))));
        $after = array_values(array_unique(array_merge(
            array_diff($before, array_map('intval', $cleared)),
            array_map('intval', $ids),
        )));
        if ($after === $before) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        if ($after === []) {
            // Every rejected record has since been indexed.
            $this->connection->executeStatement(
                'UPDATE dre_search_profile_state SET rejected_ids = NULL,'
                . " last_error_code = CASE WHEN last_error_code = 'documents_rejected' THEN NULL ELSE last_error_code END,"
                . ' updated_at = :now WHERE profile = :profile',
                ['now' => $now, 'profile' => $profile],
            );
            return;
        }
        $this->connection->executeStatement(
            'UPDATE dre_search_profile_state SET rejected_ids = :ids, updated_at = :now'
            . ($ids !== [] ? ', last_error_code = :code, last_failure_at = :now' : '')
            . ' WHERE profile = :profile',
            [
                'now' => $now,
                'ids' => mb_substr(implode(',', array_slice($after, 0, 500)), 0, 4000),
                'profile' => $profile,
            ] + ($ids !== [] ? ['code' => 'documents_rejected'] : []),
        );
    }

    /** @return array<string,array<string,mixed>> */
    public function all(): array
    {
        $rows = $this->connection->executeQuery('SELECT * FROM dre_search_profile_state')->fetchAllAssociative();
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['profile']] = $row;
        }
        return $out;
    }

    /**
     * Retired, failed and cancelled generations eligible for deletion. With the
     * default retention of 0 days they go at the next promotion: every retained
     * generation is a full corpus copy in Typesense RAM, and older ones may hold
     * metadata that has since been made private. The live generation and the
     * single rollback target are always kept ($keep).
     *
     * @param list<string> $keep
     * @return list<string>
     */
    public function cleanupCandidates(string $profile, array $keep, int $retentionDays): array
    {
        $cutoff = $retentionDays <= 0
            ? '9999-12-31 23:59:59'
            : gmdate('Y-m-d H:i:s', time() - $retentionDays * 86400);
        $rows = $this->connection->executeQuery(
            'SELECT collection_name FROM dre_search_generation'
            . ' WHERE profile = :profile AND status IN (:retired, :failed, :cancelled) AND created_at < :cutoff',
            ['profile' => $profile, 'retired' => 'retired', 'failed' => 'failed', 'cancelled' => 'cancelled', 'cutoff' => $cutoff],
        )->fetchFirstColumn();
        return array_values(array_filter(array_map('strval', $rows), static fn(string $name): bool => !in_array($name, $keep, true)));
    }

    public function markGeneration(string $collection, string $status): void
    {
        $this->connection->executeStatement(
            'UPDATE dre_search_generation SET status = :status WHERE collection_name = :collection',
            compact('status', 'collection'),
        );
    }

    public function forgetGeneration(string $collection): void
    {
        $this->connection->executeStatement(
            'DELETE FROM dre_search_generation WHERE collection_name = :collection',
            compact('collection'),
        );
    }
}
