<?php

declare(strict_types=1);

namespace DRESearch\Indexer;

/**
 * The `value` kind's place in the mapper registry, which is what makes a kind
 * valid in profile config. A value corpus has no record per document to map:
 * its documents are built whole by {@see ValueCorpusSource}, and the
 * Reindexer takes that path for the kind. Saves never reach it either
 * (ScopeMatcher queues no work for a value corpus), so this is never called.
 */
final class ValueMapper implements MapperInterface
{
    public function map(array $item, array $values, ?string $thumbnailUrl): array
    {
        throw new \LogicException('A value corpus is built by ValueCorpusSource, not mapped record by record.');
    }
}
