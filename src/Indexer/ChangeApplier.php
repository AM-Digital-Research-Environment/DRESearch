<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

use Closure;
use Doctrine\DBAL\Connection;
use DRESearch\Indexer\Exception\BatchImportException;
use DRESearch\Search\SearchCache;
use DRESearch\Settings\SearchProfile;
use Laminas\Log\LoggerInterface;

/**
 * Applies queued changes to one profile's collection: the incremental side of
 * indexing, shared by the background worker ({@see IncrementalIndexer}) and by
 * a rebuild, which replays the queue into its staging collection before
 * promotion and drains it on the new live generation afterwards.
 *
 * Every batch is reconciled against current SQL state, never against the event
 * that queued it: an id still in the profile's public scope is mapped and
 * upserted, any other (deleted, made private, moved out of scope) is deleted.
 * The caller holds the profile lock, so an older batch cannot overwrite a
 * newer one.
 */
final class ChangeApplier
{
    /** Documents per Typesense import call. */
    private const BATCH = 100;

    /** @var Closure():void */
    private readonly Closure $invalidate;
    private readonly PropertyResolver $properties;

    /**
     * @param Closure():void|null $invalidate run after each drained batch, before
     *        its acknowledgement; defaults to moving the search-cache epoch so no
     *        cached page outlives the change
     * @param PropertyResolver|null $properties the run's shared property ids
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly CollectionOps $ops,
        private readonly SearchProfile $profile,
        private readonly LoggerInterface $logger,
        private readonly ?RebuildStateStore $stateStore = null,
        ?Closure $invalidate = null,
        ?PropertyResolver $properties = null,
    ) {
        $this->properties = $properties ?? new PropertyResolver($connection);
        $this->invalidate = $invalidate ?? static function () use ($connection): void {
            (new SearchCache($connection))->invalidate();
        };
    }

    /**
     * Reconcile a bounded set of ids against current SQL state, deletions
     * included.
     *
     * @param list<int> $ids
     * @param bool $tolerateRejected on a live generation: remove a document
     *        Typesense rejects and report it, instead of throwing
     * @return list<int> rejected ids (only when tolerated), already removed
     * @throws BatchImportException on a rejection that is not tolerated
     */
    public function apply(array $ids, string $collection, bool $tolerateRejected = false): array
    {
        $source = new OmekaSourceRepository($this->connection, $this->profile, $this->properties);
        // Targeted: resolve only the authorities this batch links to.
        $assembler = new DocumentAssembler(
            $source,
            MapperRegistry::default()->create($this->profile, $this->connection, true, $this->properties),
            $this->profile,
        );
        $rejected = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), self::BATCH) as $chunk) {
            $rows = $source->rows($chunk);
            $docs = $assembler->documents($rows);
            if ($docs !== []) {
                try {
                    $this->ops->import($collection, array_values($docs));
                } catch (BatchImportException $error) {
                    if (!$tolerateRejected) {
                        throw $error;
                    }
                    $failed = array_map('intval', $error->failedIds());
                    // Fail closed: the old copy may carry metadata that has
                    // since changed, such as a value just made private.
                    $this->ops->deleteDocuments($collection, $failed);
                    $this->logger->warn(sprintf(
                        'DRESearch: Typesense rejected %d "%s" document(s): %s',
                        count($failed),
                        $this->profile->name(),
                        implode(' | ', $error->errors()),
                    ), ['profile' => $this->profile->name(), 'collection' => $collection, 'ids' => $failed, 'errors' => $error->errors()]);
                    array_push($rejected, ...$failed);
                }
            }
            $present = array_map(static fn(array $row): int => (int) $row['id'], $rows);
            $removed = array_diff($chunk, $present);
            if ($removed !== []) {
                $this->ops->deleteDocuments($collection, $removed);
            }
        }
        return $rejected;
    }

    /**
     * Apply and acknowledge the profile's queue on a live generation.
     *
     * A document Typesense rejects (a schema violation in the source data) is
     * removed from the live generation and its queue row acknowledged, so one
     * bad record cannot hold the whole corpus paused behind it; the ids are
     * logged and recorded for the admin page. Only the revision each row had
     * when it was read is acknowledged: an edit arriving meanwhile stays queued.
     *
     * @param Closure():bool|null $cancel checked before every batch
     * @param Closure():void|null $beat called after every batch (lease heartbeat)
     * @param Closure():bool|null $between called after every batch but the last;
     *                            false stops the drain, the rest staying queued
     *                            (the worker lets a waiting rebuild take the lock)
     * @return list<int> ids rejected and removed
     */
    public function drain(
        ChangeQueue $queue,
        string $collection,
        ?Closure $cancel = null,
        ?Closure $beat = null,
        ?Closure $between = null,
    ): array {
        if ($this->profile->isValueCorpus()) {
            $this->reconcileValues($queue, $collection, $cancel, $beat);
            return [];
        }
        $rejected = [];
        $rows = $queue->page($this->profile->name());
        while ($rows !== []) {
            if ($cancel !== null && $cancel()) {
                break;
            }
            $ids = array_map('intval', array_column($rows, 'item_id'));
            $batchRejected = $this->apply($ids, $collection, true);
            array_push($rejected, ...$batchRejected);
            ($this->invalidate)();
            $queue->acknowledge($this->profile->name(), $rows);
            // Recorded with the batch it belongs to: a later batch that throws
            // must not lose this one's rejections, which are already out of
            // the live index and acknowledged.
            $this->stateStore?->recordRejected(
                $this->profile->name(),
                $batchRejected,
                array_values(array_diff($ids, $batchRejected)),
            );
            if ($beat !== null) {
                $beat();
            }
            $rows = $queue->page($this->profile->name());
            if ($rows !== [] && $between !== null && !$between()) {
                break;
            }
        }
        $rejected = array_values(array_unique($rejected));
        if ($rejected !== []) {
            $this->logger->err(sprintf(
                'DRESearch: Typesense rejected %d "%s" document(s); they were removed from search until fixed: %s',
                count($rejected),
                $this->profile->name(),
                implode(', ', array_slice($rejected, 0, 50)),
            ), ['profile' => $this->profile->name(), 'collection' => $collection, 'ids' => array_slice($rejected, 0, 500)]);
        }
        return $rejected;
    }

    /**
     * The incremental side of a value corpus. Its documents are the distinct
     * names (or subjects) across its source corpus's records, so a queued
     * record does not say which documents it changes: one that no longer names
     * anybody left no trace of whom it named. The values are read again from
     * SQL, the same read a rebuild makes, and only the difference is written:
     * values no public record carries any more are deleted first, then new ones
     * and changed counts are written. A single pass answers every queued
     * record, however many there are.
     *
     * Until it has run, {@see \DRESearch\Search\ReadinessGate} keeps the whole
     * corpus out of public search: a name that has just been made private
     * cannot be excluded by a record id.
     *
     * @param Closure():bool|null $cancel checked between pages of the read
     * @param Closure():void|null $beat called between pages and batches (lease heartbeat)
     */
    private function reconcileValues(ChangeQueue $queue, string $collection, ?Closure $cancel, ?Closure $beat): void
    {
        // Read before the values: a change queued meanwhile has a revision of
        // its own and stays queued for the next pass.
        $rows = [];
        $after = 0;
        while ($page = $queue->page($this->profile->name(), $after)) {
            array_push($rows, ...$page);
            $after = max(array_map('intval', array_column($page, 'item_id')));
        }
        if ($rows === [] || ($cancel !== null && $cancel())) {
            return;
        }
        $stopped = false;
        $wanted = [];
        $documents = (new ValueCorpusSource($this->connection, $this->profile, $this->properties))->documents(
            static function () use ($cancel, $beat, &$stopped): void {
                $stopped = $stopped || ($cancel !== null && $cancel());
                if ($beat !== null) {
                    $beat();
                }
            },
        );
        if ($stopped) {
            return;
        }
        foreach ($documents as $doc) {
            $wanted[(string) $doc['id']] = $doc;
        }
        $live = $this->ops->fieldById($collection, 'record_count');
        $gone = array_map('strval', array_keys(array_diff_key($live, $wanted)));
        if ($gone !== []) {
            $this->ops->deleteDigests($collection, $gone);
        }
        $changed = array_values(array_filter(
            $wanted,
            static fn(array $doc): bool => (int) ($live[$doc['id']] ?? 0) !== (int) $doc['record_count'],
        ));
        foreach (array_chunk($changed, self::BATCH) as $batch) {
            $this->ops->import($collection, $batch);
            if ($beat !== null) {
                $beat();
            }
        }
        ($this->invalidate)();
        $queue->acknowledge($this->profile->name(), $rows);
        $this->logger->info(sprintf(
            'DRESearch: "%s" follows %d changed record(s): %d values written, %d removed',
            $this->profile->name(),
            count($rows),
            count($changed),
            count($gone),
        ), ['profile' => $this->profile->name(), 'collection' => $collection]);
    }
}
