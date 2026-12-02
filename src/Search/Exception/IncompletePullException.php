<?php

declare(strict_types=1);

namespace DRESearch\Search\Exception;

/**
 * A bulk pull ({@see \DRESearch\Search\BulkPager}) that cannot be trusted to
 * hold every match: its pages held fewer documents than Typesense said matched,
 * or Typesense stopped searching early (`search_cutoff`), in which case even
 * `found` is a partial count. The caller refuses the result — a citation file
 * or a map missing records looks complete and is not — and logs it as its own
 * failure, apart from a request that could not be sent.
 */
final class IncompletePullException extends \RuntimeException
{
    public function __construct(
        public readonly int $received,
        public readonly int $expected,
        public readonly bool $cutoff = false,
    ) {
        parent::__construct($cutoff
            ? sprintf('Typesense stopped searching early (search_cutoff) after %d documents.', $received)
            : sprintf('Typesense returned %d of %d expected documents.', $received, $expected));
    }
}
