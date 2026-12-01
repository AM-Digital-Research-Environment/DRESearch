<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Settings\SourcePredicate;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The `require_linked_by` extra source: an item joins the corpus only while a
 * public value of a public record of the rule's source links to it — the same
 * test the reverse counts apply, so a folded-in record never counts zero.
 */
final class SourcePredicateTest extends TestCase
{
    use ProfileFixture;

    private const SUBJECT = 4;
    private const OTHER = 5;

    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec('CREATE TABLE resource (id INTEGER, resource_type TEXT, is_public INTEGER, resource_template_id INTEGER)');
        $this->db->exec('CREATE TABLE item_item_set (item_id INTEGER, item_set_id INTEGER)');
        $this->db->exec('CREATE TABLE value (resource_id INTEGER, property_id INTEGER, value_resource_id INTEGER, is_public INTEGER)');
        $resources = [
            // Terms (set 1852) are always in; people (set 18) only when linked.
            [1, 1, null, [1852]],
            [11, 1, null, [18]],  // named by a public research item
            [12, 1, null, [18]],  // named by a publication
            [13, 1, null, [18]],  // named only by a private research item
            [14, 1, null, [18]],  // named only through a private value
            [15, 1, null, [18]],  // linked through another property
            [16, 1, null, [18]],  // named by a record of neither source
            [17, 1, null, [18]],  // not linked at all
            [18, 0, null, [18]],  // linked, but private itself
            // Sources.
            [30, 1, 10, []],
            [31, 0, 10, []],
            [32, 1, 11, [29918]],
            [33, 1, 99, []],
        ];
        $insert = $this->db->prepare('INSERT INTO resource VALUES (?, ?, ?, ?)');
        $member = $this->db->prepare('INSERT INTO item_item_set VALUES (?, ?)');
        foreach ($resources as [$id, $public, $template, $sets]) {
            $insert->execute([$id, 'Omeka\\Entity\\Item', $public, $template]);
            foreach ($sets as $set) {
                $member->execute([$id, $set]);
            }
        }
        $value = $this->db->prepare('INSERT INTO value VALUES (?, ?, ?, ?)');
        // [source, property, target, value is public]
        $values = [
            [30, self::SUBJECT, 11, 1],
            [32, self::SUBJECT, 12, 1],
            [31, self::SUBJECT, 13, 1],
            [30, self::SUBJECT, 14, 0],
            [30, self::OTHER, 15, 1],
            [33, self::SUBJECT, 16, 1],
            [30, self::SUBJECT, 18, 1],
        ];
        foreach ($values as $row) {
            $value->execute($row);
        }
    }

    public function testOnlyItemsAPublicSourceRecordNamesJoinTheCorpus(): void
    {
        self::assertSame([1, 11, 12], $this->members($this->subjects(), false));
    }

    public function testTheCorpusCountLeavesOutSourcesThatOptOut(): void
    {
        self::assertSame([1], $this->members($this->subjects(), true));
    }

    public function testAMissingLinkingPropertySkipsOnlyThatSource(): void
    {
        $predicate = SourcePredicate::compile($this->subjects(), static fn(string $term): ?int => null);
        self::assertSame('id IN (SELECT item_id FROM item_item_set WHERE item_set_id = 1852)', $predicate);
    }

    public function testAnUnscopedLinkRuleIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->profile([
            'extra_sources' => [['item_set_id' => 18, 'require_linked_by' => [['properties' => ['dcterms:subject']]]]],
        ]);
    }

    public function testALinkRuleWithoutPropertiesIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->profile([
            'extra_sources' => [['item_set_id' => 18, 'require_linked_by' => [['properties' => [], 'from_template' => 10]]]],
        ]);
    }

    private function subjects(): \DRESearch\Settings\SearchProfile
    {
        return $this->profile([
            'template_id' => null,
            'item_set_id' => 1852,
            'extra_sources' => [[
                'item_set_id' => 18,
                'require_linked_by' => [
                    ['properties' => ['dcterms:subject'], 'from_template' => 10],
                    ['properties' => ['dcterms:subject'], 'from_item_set' => 29918],
                ],
                'corpus_count' => false,
            ]],
        ]);
    }

    /** @return list<int> */
    private function members(\DRESearch\Settings\SearchProfile $profile, bool $corpusCount): array
    {
        $predicate = SourcePredicate::compile(
            $profile,
            static fn(string $term): ?int => $term === 'dcterms:subject' ? self::SUBJECT : null,
            $corpusCount,
        );
        $rows = $this->db->query('SELECT id FROM resource WHERE is_public = 1 AND ' . $predicate . ' ORDER BY id');
        self::assertNotFalse($rows);
        return array_values(array_map('intval', $rows->fetchAll(PDO::FETCH_COLUMN)));
    }
}
