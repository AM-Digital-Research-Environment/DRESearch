<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\ChronicleMapper;
use DRESearch\Indexer\DocumentAssembler;
use DRESearch\Indexer\OmekaSourceRepository;
use DRESearch\Indexer\ProjectMapper;
use DRESearch\Indexer\PublicationMapper;
use DRESearch\Indexer\ReverseLinkMapper;
use DRESearch\Test\Support\MapperFixtures;
use DRESearch\Test\Support\RecordingMapper;
use DRESearch\Test\Support\SqliteOmeka;
use PHPUnit\Framework\TestCase;

/** What a mapper is handed for a batch, and what the assembler adds to every document. */
final class DocumentAssemblerTest extends TestCase
{
    use MapperFixtures;
    use ProfileFixture;
    use SqliteOmeka;

    protected function setUp(): void
    {
        $this->createSqliteOmeka();
    }

    public function testAnEmptyBatchReadsNothing(): void
    {
        $mapper = new RecordingMapper();
        $this->db->executeStatement('DROP TABLE value');
        $assembler = new DocumentAssembler(new OmekaSourceRepository($this->db, $this->profile()), $mapper, $this->profile());
        self::assertSame([], $assembler->documents([]));
        self::assertSame([], $mapper->prepared);
    }

    public function testEachRowIsMappedWithItsOwnValuesOnceTheBatchIsPrepared(): void
    {
        $profile = $this->profile();
        $this->item(1, 'First', 10);
        $this->item(2, 'Second', 10);
        $this->literalValue(1, 'dcterms:creator', 'Doe, Jane');
        $this->literalValue(1, 'dcterms:creator', 'Secret, Sam', false);
        $this->linkValue(1, 'dcterms:type', 3);
        $this->item(3, 'Interview', 99);
        $this->thumbnail(50, 2, 'abc');
        $source = new OmekaSourceRepository($this->db, $profile);
        $mapper = new RecordingMapper();

        $docs = (new DocumentAssembler($source, $mapper, $profile))->documents($source->rows([1, 2]));

        self::assertCount(1, $mapper->prepared, 'The whole batch is prepared once, before any document is mapped.');
        self::assertSame([1], array_keys($mapper->prepared[0]), 'Only records with values appear.');
        self::assertSame([
            [['id' => 1, 'title' => 'First', 'is_public' => true], [
                'dcterms:creator' => [['vrid' => null, 'value' => 'Doe, Jane', 'uri' => null, 'title' => null]],
                'dcterms:type' => [['vrid' => 3, 'value' => null, 'uri' => null, 'title' => 'Interview']],
            ], null],
            [['id' => 2, 'title' => 'Second', 'is_public' => true], [], '/files/medium/abc.jpg'],
        ], $mapper->mapped, 'Neither a count nor roles are handed to a profile that configures none.');
        self::assertSame(['1', '2'], array_column($docs, 'id'));
        foreach ($docs as $doc) {
            self::assertSame('records', $doc['_profile']);
            self::assertSame('item', $doc['_kind']);
        }
    }

    public function testReverseLinksReachTheMapperAndIdentifiersAreLaidIn(): void
    {
        $profile = $this->configProfile('research_organisations');
        $this->item(40, 'University of Bayreuth', 2, [110]);
        $this->item(41, 'A choir', 2, [110]);
        $this->literalValue(40, 'dcterms:type', 'Institution');
        $this->uriValue(40, 'dcterms:identifier', 'http://www.wikidata.org/entity/Q317053', 'Q317053');
        $this->literalValue(40, 'dcterms:identifier', 'not-a-link');
        $this->item(50, 'Funded project', 5);
        $this->linkValue(50, 'frapo:isFundedBy', 40);
        $this->item(51, 'Private project', 5, [], false);
        $this->linkValue(51, 'frapo:isFundedBy', 40);
        $this->item(60, 'Recording', 10);
        $this->linkValue(60, 'marcrel:ctb', 41);
        // Named as a record's subject and current location: no contribution.
        $this->item(61, 'A photograph of the university', 10);
        $this->linkValue(61, 'dcterms:subject', 40);
        $this->linkValue(61, 'dcterms:provenance', 40);
        $this->item(70, 'Doe, Jane', 4);
        $this->linkValue(70, 'dcterms:isPartOf', 40);
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new ReverseLinkMapper($profile), $profile))->documents($source->rows([40, 41]));

        self::assertSame([
            'id' => '40',
            'is_public' => true,
            'title' => 'University of Bayreuth',
            'type_s' => 'Institution',
            'roles_ss' => ['Funder', 'Host institution'],
            'project_count' => 1,
            'item_count' => 0,
            'people_count' => 1,
            'same_as_ss' => ['http://www.wikidata.org/entity/Q317053'],
            '_profile' => 'research_organisations',
            '_kind' => 'organisation',
        ], $docs[0], 'The private project is not counted; only links are identifiers.');
        self::assertSame(['Contributor'], $docs[1]['roles_ss']);
        self::assertSame(1, $docs[1]['item_count']);
        self::assertArrayNotHasKey('same_as_ss', $docs[1]);
    }

    public function testAProfileTypedByClassHandsTheClassToItsMapper(): void
    {
        $profile = $this->configProfile('research_chronicles');
        $this->item(80, 'An essay', 34, [50105]);
        $this->classify(80, 'fabio:Essay');
        $this->item(81, 'An unclassed work', 34, [50105]);
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new ChronicleMapper($profile), $profile))->documents($source->rows([80, 81]));

        self::assertSame('Essay', $docs[0]['type_s'] ?? null, 'The class read by the source reaches the mapper.');
        self::assertArrayNotHasKey('type_s', $docs[1]);
    }

    /**
     * The ICDL bibliography after its Wikidata reconciliation: the work's
     * item is a public URI identifier beside a private `icdl:<id>` literal, and
     * names, venue and language are URI values labelled with the record's
     * text. The card gets the Wikidata link; every name field keeps the label.
     */
    public function testAReconciledIcdlRecordKeepsItsLabelsAndGainsItsWikidataItem(): void
    {
        $profile = $this->configProfile('icdl_bibliography');
        $this->item(51695, 'A Cyborg Manifesto', 35, [51693]);
        $this->classify(51695, 'bibo:AcademicArticle');
        $this->uriValue(51695, 'dcterms:identifier', 'http://www.wikidata.org/entity/Q29014379', 'Q29014379');
        $this->literalValue(51695, 'dcterms:identifier', 'icdl:1234', false);
        $this->uriValue(51695, 'dcterms:creator', 'http://www.wikidata.org/entity/Q253407', 'Donna Haraway');
        $this->literalValue(51695, 'dcterms:creator', 'Doe, Jane');
        $this->uriValue(51695, 'bibo:editor', 'http://www.wikidata.org/entity/Q6409990', 'Kimberle Crenshaw');
        $this->uriValue(51695, 'dcterms:isPartOf', 'http://www.wikidata.org/entity/Q1404511', 'Feminist Studies');
        $this->uriValue(51695, 'dcterms:publisher', 'http://www.wikidata.org/entity/Q1', 'Feminist Studies, Inc.');
        $this->uriValue(51695, 'dcterms:language', 'http://www.wikidata.org/entity/Q1860', 'en');
        $this->item(51696, 'Not reconciled', 35, [51693]);
        $this->literalValue(51696, 'dcterms:identifier', 'icdl:5678', false);
        $this->literalValue(51696, 'dcterms:language', 'fr');
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new PublicationMapper($profile), $profile))->documents($source->rows([51695, 51696]));

        self::assertSame(['http://www.wikidata.org/entity/Q29014379'], $docs[0]['same_as_ss'] ?? null, 'Only the public Wikidata link, never the ICDL id.');
        self::assertSame('Academic article', $docs[0]['type_s'] ?? null);
        self::assertSame(['Donna Haraway', 'Doe, Jane'], $docs[0]['author_ss'] ?? null);
        self::assertSame(['Kimberle Crenshaw'], $docs[0]['editor_ss'] ?? null);
        self::assertSame(['Donna Haraway', 'Doe, Jane', 'Kimberle Crenshaw'], $docs[0]['creator_ss'] ?? null);
        self::assertSame(['Feminist Studies'], $docs[0]['container_ss'] ?? null);
        self::assertSame(['Feminist Studies, Inc.'], $docs[0]['publisher_ss'] ?? null);
        self::assertSame(['en'], $docs[0]['language_ss'] ?? null, 'A language URI facets on its label, as a literal code does.');
        self::assertArrayNotHasKey('same_as_ss', $docs[1]);
        self::assertSame(['fr'], $docs[1]['language_ss'] ?? null);
    }

    /** A person who appears only in a podcast or a research section still has roles. */
    public function testPeopleTakeRolesFromPodcastsAndSections(): void
    {
        $profile = $this->configProfile('research_people');
        $this->item(70, 'Doe, Jane', 4, [18]);
        $this->item(90, 'An episode', 21);
        $this->linkValue(90, 'marcrel:spk', 70);
        $this->item(91, 'Mobilities', 7);
        $this->linkValue(91, 'foaf:member', 70);
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new ReverseLinkMapper($profile), $profile))->documents($source->rows([70]));

        self::assertSame(['Section member', 'Podcast guest'], $docs[0]['roles_ss'] ?? null);
    }

    /** An organisation is found by its acronym or translated name. */
    public function testAlternativeNamesAreLaidInWithoutRepeatingTheTitle(): void
    {
        $profile = $this->configProfile('research_organisations');
        $this->item(45, 'National Centre for Scientific and Technological Research', 2, [110]);
        $this->literalValue(45, 'dcterms:alternative', 'CNRST');
        $this->literalValue(45, 'dcterms:alternative', 'National Centre for Scientific and Technological Research');
        $this->literalValue(45, 'dcterms:alternative', 'Retired variant', false);
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new ReverseLinkMapper($profile), $profile))->documents($source->rows([45]));

        self::assertSame(['CNRST'], $docs[0]['alternative_ss'] ?? null, 'Public variants only, the title not repeated.');
    }

    public function testItemLinkCountsTheResearchItemsOfAProject(): void
    {
        $profile = $this->configProfile('research_projects');
        $this->item(5, 'A project', 5, [20]);
        foreach ([[100, true], [101, true], [102, false]] as [$id, $public]) {
            $this->item($id, 'Item ' . $id, 10, [], $public);
            $this->linkValue($id, 'dcterms:isPartOf', 5);
        }
        $this->item(6, 'Another project', 5, [20]);
        $source = new OmekaSourceRepository($this->db, $profile);

        $docs = (new DocumentAssembler($source, new ProjectMapper($profile), $profile))->documents($source->rows(after: 0));

        self::assertSame(['5', '6'], array_column($docs, 'id'));
        self::assertSame([2, 0], array_column($docs, 'item_count'));
        self::assertSame(['Yes', 'No'], array_column($docs, 'has_items'));
    }

    public function testAMapperThatSetsItsOwnIdentifiersKeepsThem(): void
    {
        $profile = $this->configProfile('research_people');
        $this->item(70, 'Doe, Jane', 4, [18]);
        $this->uriValue(70, 'dcterms:identifier', 'https://orcid.org/0000-0002-1825-0097');
        $source = new OmekaSourceRepository($this->db, $profile);
        $mapper = new RecordingMapper(['same_as_ss' => ['https://example.org/own']]);

        $docs = (new DocumentAssembler($source, $mapper, $profile))->documents($source->rows([70]));

        self::assertSame(['https://example.org/own'], $docs[0]['same_as_ss']);
        self::assertSame(['item_count' => 0, 'publication_count' => 0], $mapper->mapped[0][0]['counts'] ?? null, 'Every count bucket is handed in, zero included.');
        self::assertSame([], $mapper->mapped[0][0]['roles'] ?? null);
    }
}
