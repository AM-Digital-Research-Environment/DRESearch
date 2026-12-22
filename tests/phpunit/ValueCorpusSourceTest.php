<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\ChangeApplier;
use DRESearch\Indexer\ChangeQueue;
use DRESearch\Indexer\CollectionOps;
use DRESearch\Indexer\ValueCorpusSource;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use DRESearch\Test\Support\SqliteOmeka;
use DRESearch\Test\Support\Typesense\FakeTypesense;
use Laminas\Log\Logger;
use Laminas\Log\Writer\Mock;
use PHPUnit\Framework\TestCase;

/** The documents of a value corpus: ICDL's authors and subjects. */
final class ValueCorpusSourceTest extends TestCase
{
    use SqliteOmeka;

    protected function setUp(): void
    {
        $this->createSqliteOmeka();
    }

    private function people(): SearchProfile
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $profiles = $config['dre_search']['profiles'];
        $profiles['icdl_bibliography']['item_set_id'] = 7;
        $profile = ProfileRegistry::fromArray($profiles)->get('icdl_people');
        self::assertNotNull($profile);
        return $profile;
    }

    public function testEachPublicValueCountsTheRecordsThatCarryIt(): void
    {
        $this->item(1, 'First', null, [7]);
        $this->literalValue(1, 'dcterms:creator', 'Hackett, Rosalind');
        $this->literalValue(1, 'dcterms:creator', 'Olupona, Jacob');
        $this->literalValue(1, 'bibo:editor', 'Hackett, Rosalind');
        $this->literalValue(1, 'bibo:editor', 'Vogt-William, Christine');
        $this->item(2, 'Second', null, [7]);
        $this->literalValue(2, 'dcterms:creator', 'Hackett, Rosalind');
        $this->literalValue(2, 'dcterms:creator', 'Hidden, Person', false);
        $this->item(3, 'Private record', null, [7], false);
        $this->literalValue(3, 'dcterms:creator', 'Secret, Author');
        $this->item(4, 'AMIRA record', null, [8]);
        $this->literalValue(4, 'dcterms:creator', 'Elsewhere, Author');
        $this->item(5, 'Accented', null, [7]);
        $this->literalValue(5, 'dcterms:creator', 'Hackétt,  Rosalind');

        $docs = (new ValueCorpusSource($this->db, $this->people()))->documents();

        self::assertSame(
            [['Hackett, Rosalind', 2], ['Hackétt,  Rosalind', 1], ['Olupona, Jacob', 1], ['Vogt-William, Christine', 1]],
            array_map(static fn(array $d): array => [$d['title'], $d['record_count']], $docs),
            'Private records, private values and records outside the set are never counted; editors are included and deduplicated per record.',
        );
        self::assertSame('hackett rosalind', $docs[0]['key_s']);
        self::assertSame($docs[0]['key_s'], $docs[1]['key_s'], 'Two spellings share a key.');
        self::assertSame(sha1('Hackett, Rosalind'), $docs[0]['id']);
        self::assertTrue($docs[0]['is_public']);
        self::assertSame('icdl_bibliography', $docs[0]['filter_profile_s']);
        self::assertSame('creator_ss', $docs[0]['filter_field_s']);
        self::assertSame('icdl_people', $docs[0]['_profile']);
        self::assertSame('value', $docs[0]['_kind']);
    }

    public function testAReconciledNameCountsUnderItsLabel(): void
    {
        $this->item(1, 'Reconciled', null, [7]);
        $this->uriValue(1, 'dcterms:creator', 'http://www.wikidata.org/entity/Q253407', 'Donna Haraway');
        $this->item(2, 'Not reconciled', null, [7]);
        $this->literalValue(2, 'bibo:editor', 'Donna Haraway');

        $docs = (new ValueCorpusSource($this->db, $this->people()))->documents();

        self::assertSame(
            [['Donna Haraway', 2]],
            array_map(static fn(array $d): array => [$d['title'], $d['record_count']], $docs),
            'A Wikidata URI value counts as its label, the same name as the literal.',
        );
    }

    /**
     * A name made private leaves the corpus with the next worker pass, not the
     * next rebuild: this corpus used to queue no work at all.
     */
    public function testAQueuedRecordReconcilesTheCorpusInPlace(): void
    {
        $this->item(1, 'First', null, [7]);
        $this->literalValue(1, 'dcterms:creator', 'Hackett, Rosalind');
        $this->literalValue(1, 'dcterms:creator', 'Withdrawn, Person');
        $this->item(2, 'Second', null, [7]);
        $this->literalValue(2, 'dcterms:creator', 'Hackett, Rosalind');
        $this->literalValue(2, 'dcterms:creator', 'Olupona, Jacob');
        $server = new FakeTypesense();
        $server->collections['people_g1'] = (new ValueCorpusSource($this->db, $this->people()))->documents();
        $queue = new ChangeQueue($this->db);
        $log = new Mock();
        $invalidated = 0;
        $applier = new ChangeApplier(
            $this->db,
            new CollectionOps($server->client()),
            $this->people(),
            (new Logger())->addWriter($log),
            null,
            static function () use (&$invalidated): void {
                $invalidated++;
            },
        );

        self::assertSame([], $applier->drain($queue, 'people_g1'));
        self::assertSame(0, $invalidated, 'Nothing queued, nothing read or written.');

        $this->db->executeStatement("UPDATE value SET is_public = 0 WHERE value = 'Withdrawn, Person'");
        $this->db->executeStatement("DELETE FROM value WHERE resource_id = 2 AND value = 'Hackett, Rosalind'");
        $this->literalValue(2, 'bibo:editor', 'Vogt-William, Christine');
        $this->queueFor('icdl_people', [1, 2]);
        $this->queueFor('icdl_bibliography', [1]);
        self::assertSame([], $applier->drain($queue, 'people_g1', static fn(): bool => true));
        self::assertCount(3, $server->ids('people_g1'), 'A stopped worker changes nothing and keeps the queue.');

        self::assertSame([], $applier->drain($queue, 'people_g1'));

        $counts = array_column($server->collections['people_g1'], 'record_count', 'title');
        ksort($counts);
        self::assertSame(['Hackett, Rosalind' => 1, 'Olupona, Jacob' => 1, 'Vogt-William, Christine' => 1], $counts);
        self::assertSame([['people_g1', 'id:=[' . sha1('Withdrawn, Person') . ']']], $server->filterDeletes);
        self::assertSame([['people_g1', 2]], $server->imports, 'An unchanged value is not written again.');
        self::assertSame(1, $invalidated);
        self::assertSame(
            ['icdl_bibliography'],
            $this->db->fetchFirstColumn('SELECT profile FROM dre_search_change'),
            'Its own rows are acknowledged; the source corpus keeps its own.',
        );
    }

    public function testOnlyAValueCorpusIsBuiltThisWay(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $items = ProfileRegistry::fromArray($config['dre_search']['profiles'])->get('research_items');
        self::assertNotNull($items);

        $this->expectException(\InvalidArgumentException::class);
        new ValueCorpusSource($this->db, $items);
    }

    public function testTheKeyFoldsCaseAccentsAndPunctuation(): void
    {
        self::assertSame('ogunbiyi olusegun', ValueCorpusSource::normalise('  Ògúnbíyì, OLÚṢẸGUN. '));
        self::assertSame('women s studies', ValueCorpusSource::normalise("Women's studies"));
        self::assertSame('', ValueCorpusSource::normalise(' – '));
    }
}
