<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Doctrine\DBAL\DriverManager;
use DRESearch\Indexer\AuthorityResolver;
use DRESearch\Indexer\ResearchItemMapper;
use DRESearch\Test\Support\MapperFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Research items: the origin date, and the labels a research item carries. */
final class ResearchItemMapperTest extends TestCase
{
    use MapperFixtures;

    private string $timezone;

    protected function setUp(): void
    {
        // Omeka's bootstrap runs every request in UTC.
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    /** @return array<string,array{string,int,int}> raw value, year, epoch */
    public static function originDates(): array
    {
        return [
            'full date' => ['1950-05-12', 1950, self::utc('1950-05-12')],
            'date and time' => ['1950-05-12T14:30:00Z', 1950, self::utc('1950-05-12 14:30')],
            'month' => ['May 1950', 1950, self::utc('1950-05-01')],
            // strtotime() alone reads these as a clock time today, or fills in
            // today's month and day.
            'bare year' => ['1950', 1950, self::utc('1950-01-01')],
            'current year' => [gmdate('Y'), (int) gmdate('Y'), self::utc(gmdate('Y') . '-01-01')],
            'decade' => ['1890s', 1890, self::utc('1890-01-01')],
            'range' => ['1950-1960', 1950, self::utc('1950-01-01')],
            'slashed range' => ['1999/2001', 1999, self::utc('1999-01-01')],
            'approximate' => ['ca. 1950', 1950, self::utc('1950-01-01')],
            'impossible day' => ['2024-02-30', 2024, self::utc('2024-01-01')],
            // The first run of four digits is not always a year.
            'shelf mark first' => ['MS 12345, 1950', 1950, self::utc('1950-01-01')],
            'identifier digits' => ['Box 3004 (1962)', 1962, self::utc('1962-01-01')],
        ];
    }

    #[DataProvider('originDates')]
    public function testResearchItemOriginDate(string $raw, int $year, int $epoch): void
    {
        $doc = $this->researchItem(['dcterms:issued' => [$this->literal($raw)]]);
        self::assertSame($year, $doc['year']);
        self::assertSame($epoch, $doc['date']);
    }

    public function testResearchItemDateFallsThroughUnusableValuesInPropertyOrder(): void
    {
        $doc = $this->researchItem([
            'dcterms:date' => [$this->literal('2001')],
            'dcterms:created' => [$this->literal('1975')],
            'dcterms:issued' => [$this->literal('undated'), $this->literal('')],
        ]);
        self::assertSame(1975, $doc['year'], 'Issued has no year; created comes before date.');

        $none = $this->researchItem(['dcterms:issued' => [$this->literal('n.d.')]]);
        self::assertArrayNotHasKey('year', $none);
        self::assertArrayNotHasKey('date', $none);
    }

    public function testResearchItemLiteralLabelsAreTrimmedAndCreatorsMergedOnce(): void
    {
        $doc = $this->researchItem([
            'dcterms:creator' => [$this->link(9, 'Doe, Jane'), $this->literal(' Roe, Rick ')],
            'marcrel:aut' => [$this->literal('Roe, Rick'), $this->literal('  ')],
            'dcterms:language' => [$this->literal(' Swahili'), $this->literal('Swahili')],
            'dcterms:spatial' => [$this->literal("\t")],
        ]);
        self::assertSame(['Doe, Jane', 'Roe, Rick'], $doc['creator_ss']);
        self::assertSame(['Swahili'], $doc['language_ss']);
        self::assertArrayNotHasKey('origin_ss', $doc, 'A whitespace-only place is no place.');
    }

    /**
     * AMIRA records a research item's people in MARC relator roles
     * (photographer, collector, interviewee, musician…), seldom in
     * dcterms:creator; institutional roles are not people.
     */
    public function testEveryPersonRoleIsACreatorAndNoInstitutionalOneIs(): void
    {
        $doc = $this->researchItem([
            'marcrel:pht' => [$this->link(1, 'Photographer, Pat')],
            'marcrel:ive' => [$this->link(2, 'Interviewee, Ira')],
            'marcrel:mus' => [$this->literal('Musician, Mo')],
            'marcrel:his' => [$this->link(3, 'University of Bayreuth')],
            'marcrel:rps' => [$this->link(4, 'Iwalewahaus')],
        ]);
        $creators = $doc['creator_ss'] ?? [];
        sort($creators);
        self::assertSame(['Interviewee, Ira', 'Musician, Mo', 'Photographer, Pat'], $creators);
    }

    /** The indexer reads only the terms the profile lists: each role must be listed. */
    public function testEveryCreatorRoleIsReadByTheIndexer(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        $read = $config['dre_search']['profiles']['research_items']['read_properties'];
        self::assertSame([], array_values(array_diff(\DRESearch\Indexer\ResearchItemMapper::CREATOR_TERMS, $read)));
    }

    public function testResearchItemKeysItsProjectByIdBesideTheTitle(): void
    {
        $doc = $this->researchItem(
            ['dcterms:isPartOf' => [$this->link(7, 'Another record'), $this->link(1797, 'Muslim Youth in Kenya')]],
            [1797 => 20],
        );
        self::assertSame('Muslim Youth in Kenya', $doc['project_s']);
        self::assertSame('1797', $doc['project_id_s'], 'The stable key of #45, a string like every filter value.');

        $none = $this->researchItem(['dcterms:isPartOf' => [$this->link(7, 'Another record')]]);
        self::assertArrayNotHasKey('project_s', $none, 'An isPartOf target outside the project set is no project.');
        self::assertArrayNotHasKey('project_id_s', $none);
    }

    public function testAResearchItemHeldElsewhereCarriesItsDoiAndHolderUrl(): void
    {
        $uri = static fn(string $uri, ?string $label = null): array => ['vrid' => null, 'value' => $label, 'uri' => $uri, 'title' => null];
        $doc = $this->researchItem([
            'bibo:doi' => [$uri('https://doi.org/10.5281/zenodo.123')],
            'fabio:hasURL' => [$uri('https://collections.uni-bayreuth.de/item/42', 'Collections@UBT')],
        ]);
        self::assertSame('https://doi.org/10.5281/zenodo.123', $doc['doi_s']);
        self::assertSame('https://collections.uni-bayreuth.de/item/42', $doc['url_s']);

        $here = $this->researchItem(['bibo:doi' => [['vrid' => null, 'value' => 'not a doi', 'uri' => null, 'title' => null]]]);
        self::assertArrayNotHasKey('doi_s', $here, 'A value that is no DOI is none, as on the record page.');
        self::assertArrayNotHasKey('url_s', $here);

        $config = require dirname(__DIR__, 2) . '/config/module.config.php';
        self::assertContains('bibo:doi', $config['dre_search']['profiles']['research_items']['read_properties']);
    }

    /**
     * @param array<string,list<array{vrid:?int,value:?string,uri:?string,title:?string}>> $values
     * @param array<int,int> $authorities authority item id => its item set
     */
    private function researchItem(array $values, array $authorities = []): array
    {
        $profile = $this->configProfile('research_items');
        // The resolver is never primed, so it never queries the (empty)
        // database; the authorities a test needs are seeded directly.
        $auth = new AuthorityResolver(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $profile);
        $byId = [];
        foreach ($authorities as $id => $setId) {
            $byId[$id] = ['title' => '', 'sets' => [$setId => true], 'typeItemId' => null, 'partOfId' => null];
        }
        (new \ReflectionProperty(AuthorityResolver::class, 'byId'))->setValue($auth, $byId);
        return (new ResearchItemMapper($auth, $profile))->map(['id' => 1, 'is_public' => true, 'title' => 'Item'], $values, null);
    }

    private static function utc(string $time): int
    {
        return (new \DateTimeImmutable($time, new \DateTimeZone('UTC')))->getTimestamp();
    }
}
