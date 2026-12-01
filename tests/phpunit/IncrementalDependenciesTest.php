<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\IncrementalIndexer;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Test\Support\SqliteOmeka;
use PHPUnit\Framework\TestCase;

/** Which records a saved item makes stale. */
final class IncrementalDependenciesTest extends TestCase
{
    use SqliteOmeka;

    protected function setUp(): void
    {
        if (!class_exists(\Doctrine\DBAL\DriverManager::class)) {
            self::markTestSkipped('Requires Omeka core (Doctrine DBAL).');
        }
        $this->createSqliteOmeka();
    }

    /**
     * Saving a country reaches the records placed in its cities (a record's
     * country is its place's dcterms:isPartOf), but saving a university does
     * not reach every record of every person affiliated with it, although
     * people link their institution through the same dcterms:isPartOf: a
     * document embeds its people's names, not their employers.
     */
    public function testTheSecondHopFollowsOnlyTheAuthorityHierarchy(): void
    {
        $this->item(1, 'Kenya');
        $this->item(2, 'Nairobi');
        $this->linkValue(2, 'dcterms:isPartOf', 1);
        $this->item(3, 'A recording');
        $this->linkValue(3, 'dcterms:spatial', 2);

        $this->item(10, 'University of Bayreuth');
        $this->item(11, 'Doe, Jane');
        $this->linkValue(11, 'dcterms:isPartOf', 10);
        $this->item(12, 'An interview');
        $this->linkValue(12, 'marcrel:ive', 11);

        $indexer = new IncrementalIndexer(
            $this->db,
            new TypesenseClientProvider('', 0, 'http', ''),
            ProfileRegistry::fromArray((require dirname(__DIR__, 2) . '/config/module.config.php')['dre_search']['profiles']),
            (new \Laminas\Log\Logger())->addWriter(new \Laminas\Log\Writer\Noop()),
        );

        self::assertSame([2, 3], $indexer->dependencies(1), 'The city, then the record placed in it.');
        self::assertSame([11], $indexer->dependencies(10), 'The person, not the records naming them.');
    }
}
