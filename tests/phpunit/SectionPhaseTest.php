<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DRESearch\Indexer\PropertyResolver;
use DRESearch\Indexer\SectionPhase;
use PHPUnit\Framework\TestCase;

/** A section's phase from its public leaders, read in one query. */
final class SectionPhaseTest extends TestCase
{
    public function testTheRule(): void
    {
        self::assertSame('Phase 1', SectionPhase::of(true, false));
        self::assertSame('Phase 2', SectionPhase::of(false, true));
        self::assertSame('Phase 1', SectionPhase::of(true, true), 'PIs mark a Phase 1 section.');
        self::assertNull(SectionPhase::of(false, false));
    }

    public function testOnlyWhatAVisitorSeesCounts(): void
    {
        $db = $this->database();
        // 10: PIs (Phase 1). 11: a spokesperson (Phase 2). 12: neither (External).
        // 13: its only PI value is private. 14: its spokesperson is a private person.
        // 15: a private section.
        foreach ([10, 11, 12, 13, 14, 15] as $id) {
            $db->insert('resource', ['id' => $id, 'is_public' => $id === 15 ? 0 : 1]);
        }
        $db->insert('resource', ['id' => 90, 'is_public' => 1]);
        $db->insert('resource', ['id' => 91, 'is_public' => 0]);
        $this->value($db, 10, 1, 90);
        $this->value($db, 11, 2, null);
        $this->value($db, 13, 1, null, false);
        $this->value($db, 14, 2, 91);
        $this->value($db, 15, 1, 90);

        self::assertSame(
            [10 => 'Phase 1', 11 => 'Phase 2'],
            SectionPhase::load($db, new PropertyResolver($db), [10, 11, 12, 13, 14, 15]),
        );
        self::assertSame([], SectionPhase::load($db, new PropertyResolver($db), []));
    }

    private function database(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE vocabulary (id INTEGER PRIMARY KEY, prefix TEXT)');
        $db->executeStatement('CREATE TABLE property (id INTEGER PRIMARY KEY, vocabulary_id INTEGER, local_name TEXT)');
        $db->executeStatement('CREATE TABLE resource (id INTEGER PRIMARY KEY, is_public INTEGER)');
        $db->executeStatement('CREATE TABLE value (id INTEGER PRIMARY KEY AUTOINCREMENT, resource_id INTEGER, property_id INTEGER,'
            . ' value_resource_id INTEGER NULL, value TEXT NULL, uri TEXT NULL, is_public INTEGER)');
        $db->insert('vocabulary', ['id' => 1, 'prefix' => 'dcterms']);
        $db->insert('vocabulary', ['id' => 2, 'prefix' => 'marcrel']);
        $db->insert('property', ['id' => 1, 'vocabulary_id' => 1, 'local_name' => 'creator']);
        $db->insert('property', ['id' => 2, 'vocabulary_id' => 2, 'local_name' => 'spk']);
        return $db;
    }

    private function value(Connection $db, int $resource, int $property, ?int $target, bool $public = true): void
    {
        $db->insert('value', [
            'resource_id' => $resource,
            'property_id' => $property,
            'value_resource_id' => $target,
            'value' => $target === null ? 'Doe, Jane' : null,
            'is_public' => $public ? 1 : 0,
        ]);
    }
}
