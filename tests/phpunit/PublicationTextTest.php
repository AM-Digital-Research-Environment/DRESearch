<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\PublicationMapper;
use DRESearch\Test\Support\MapperFixtures;
use PHPUnit\Framework\TestCase;

/** A publication's abstracts and page reference, as AMIRA stores them. */
final class PublicationTextTest extends TestCase
{
    use MapperFixtures;

    /** @param array<string, list<array{vrid:?int, value:?string, uri:?string, title:?string}>> $values */
    private function map(array $values): array
    {
        return (new PublicationMapper($this->configProfile('research_publications')))
            ->map($this->record(5, 'A publication'), $values, null);
    }

    /** One bibo:abstract per language: the second language is searchable too. */
    public function testEveryAbstractIsKeptFirstOneLeading(): void
    {
        $doc = $this->map(['bibo:abstract' => [
            $this->literal('An English abstract.'),
            $this->literal('Un résumé en français.'),
            $this->literal('An English abstract.'),
        ]]);
        self::assertSame("An English abstract.\n\nUn résumé en français.", $doc['abstract']);

        self::assertSame('Only one.', $this->map(['bibo:abstract' => [$this->literal('Only one.')]])['abstract']);
    }

    public function testPagesNeitherRepeatAPageNorItsUnit(): void
    {
        $pages = fn(array $values): ?string => $this->map($values)['pages_s'] ?? null;
        self::assertSame('42', $pages(['bibo:pageStart' => [$this->literal('42')], 'bibo:pageEnd' => [$this->literal('42')]]));
        self::assertSame('42–57', $pages(['bibo:pageStart' => [$this->literal('42')], 'bibo:pageEnd' => [$this->literal('57')]]));
        self::assertSame('250 pp.', $pages(['bibo:numPages' => [$this->literal('250')]]));
        self::assertSame('250 pp.', $pages(['bibo:numPages' => [$this->literal('250 pp.')]]));
        self::assertSame('xii, 250 p.', $pages(['bibo:numPages' => [$this->literal('xii, 250 p.')]]));
    }
}
