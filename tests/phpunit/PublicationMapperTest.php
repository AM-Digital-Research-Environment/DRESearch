<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\PublicationMapper;
use PHPUnit\Framework\TestCase;

/** Publications: full text, where it lives, and the flag that says it is available. */
final class PublicationMapperTest extends TestCase
{
    use ProfileFixture;

    public function testPublicationFullTextIsSearchableAndFacetFlagged(): void
    {
        $profile = $this->profile([
            'kind' => 'publication',
            'query_by' => 'title,fulltext',
            'display_fields' => [
                'fulltext' => [
                    'property' => 'bibo:content',
                    'type' => 'string',
                    'facet' => false,
                    'index' => true,
                    'search_only' => true,
                ],
            ],
            'facets' => [
                'has_fulltext' => ['property' => null, 'label' => 'Full text available', 'array' => false, 'derived' => true],
            ],
        ]);
        $doc = (new PublicationMapper($profile))->map(
            ['id' => 7, 'is_public' => true, 'title' => 'Publication'],
            ['bibo:content' => [['vrid' => null, 'value' => 'Complete text', 'uri' => null, 'title' => null]]],
            null,
        );
        self::assertSame('Complete text', $doc['fulltext']);
        self::assertSame('Yes', $doc['has_fulltext']);
    }

    /** The ICDL bibliography carries no type property: its records are typed by class. */
    public function testARecordWithoutATypePropertyIsTypedByItsClass(): void
    {
        $profile = $this->profile([
            'kind' => 'publication',
            'class_types' => ['bibo:Book' => 'Book', 'bibo:AcademicArticle' => 'Journal article'],
            'facets' => [
                'type_s' => ['property' => null, 'label' => 'Type', 'array' => false, 'derived' => true],
            ],
        ]);
        $mapper = new PublicationMapper($profile);
        $map = static fn (?string $class): array => $mapper->map(
            ['id' => 7, 'is_public' => true, 'title' => 'Publication', 'resource_class' => $class],
            [],
            null,
        );

        self::assertSame('Book', $map('bibo:Book')['type_s']);
        self::assertSame('Journal article', $map('bibo:AcademicArticle')['type_s']);
        self::assertArrayNotHasKey('type_s', $map('bibo:Thesis'), 'An unlisted class gives no type.');
        self::assertArrayNotHasKey('type_s', $map(null));
    }

    /** The GDO recordings: no abstract but a description, and a creation date where the events have a date. */
    public function testAbstractAndDateFallBackToTheProfilesSecondProperty(): void
    {
        $profile = $this->profile([
            'kind' => 'publication',
            'abstract_properties' => ['dcterms:abstract', 'dcterms:description'],
            'date' => ['mode' => 'single', 'property' => 'dcterms:date', 'fallback_property' => 'dcterms:created', 'label' => 'Date'],
            'display_fields' => [
                'date_s' => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
            ],
        ]);
        $mapper = new PublicationMapper($profile);
        $lit = static fn (string $v): array => ['vrid' => null, 'value' => $v, 'uri' => null, 'title' => null];
        $item = ['id' => 7, 'is_public' => true, 'title' => 'Roundtable'];

        $recording = $mapper->map($item, [
            'dcterms:description' => [$lit('A roundtable on decolonial feminism.')],
            'dcterms:created' => [$lit('2021-05-14T09:30')],
        ], null);
        self::assertSame('A roundtable on decolonial feminism.', $recording['abstract']);
        self::assertSame(2021, $recording['year']);
        self::assertSame('2021-05-14', $recording['date_s']);

        $event = $mapper->map($item, [
            'dcterms:abstract' => [$lit('Its abstract.')],
            'dcterms:description' => [$lit('Its description.')],
            'dcterms:date' => [$lit('2021-07-17T11/2021-07-17T13:00')],
            'dcterms:created' => [$lit('2020-01-01')],
        ], null);
        self::assertSame('Its abstract.', $event['abstract'], 'The first property that has an abstract wins.');
        self::assertSame('2021-07-17', $event['date_s'], 'The date property wins over the fallback; an interval gives its start.');

        $yearOnly = $mapper->map($item, ['dcterms:date' => [$lit('2019')]], null);
        self::assertSame(2019, $yearOnly['year']);
        self::assertArrayNotHasKey('date_s', $yearOnly, 'A bare year is no day.');
        self::assertContains('dcterms:created', $profile->readProperties());
        self::assertContains('dcterms:description', $profile->readProperties());
    }

    /** AMIRA's publications keep reading bibo:abstract, and no day without the date_s field. */
    public function testDefaultsAreUnchanged(): void
    {
        $profile = $this->profile(['kind' => 'publication', 'date' => ['mode' => 'single', 'property' => 'dcterms:date']]);
        $lit = static fn (string $v): array => ['vrid' => null, 'value' => $v, 'uri' => null, 'title' => null];
        $doc = (new PublicationMapper($profile))->map(['id' => 7, 'is_public' => true, 'title' => 'P'], [
            'bibo:abstract' => [$lit('English.'), $lit('Deutsch.')],
            'dcterms:abstract' => [$lit('Ignored.')],
            'dcterms:date' => [$lit('2021-07-17')],
        ], null);
        self::assertSame("English.\n\nDeutsch.", $doc['abstract']);
        self::assertArrayNotHasKey('date_s', $doc);
    }

    public function testFullTextSourceFlagsTheRepositoryRecordNotExtractedText(): void
    {
        $profile = $this->profile([
            'kind' => 'publication',
            'query_by' => 'title,fulltext',
            'display_fields' => [
                'fulltext' => ['property' => 'bibo:content', 'type' => 'string', 'index' => true, 'search_only' => true],
                'fulltext_url_s' => ['property' => null, 'type' => 'string', 'index' => false],
            ],
            'facets' => [
                'has_fulltext' => ['property' => null, 'label' => 'Full text available', 'array' => false, 'derived' => true],
            ],
            'fulltext_source' => ['property' => 'bibo:uri', 'url_prefix' => 'https://epub.uni-bayreuth.de/id/eprint/'],
        ]);
        self::assertContains('bibo:uri', $profile->readProperties());
        $uri = static fn (string $url): array => ['vrid' => null, 'value' => $url, 'uri' => $url, 'title' => null];
        $mapper = new PublicationMapper($profile);
        $base = ['id' => 29919, 'is_public' => true, 'title' => 'Publication'];

        // Cross-listed: the EPub permalink is found behind the ERef one.
        $epub = $mapper->map($base, ['bibo:uri' => [
            $uri('https://eref.uni-bayreuth.de/id/eprint/95983/'),
            $uri('https://epub.uni-bayreuth.de/id/eprint/9405/'),
            $uri('https://nbn-resolving.org/urn:nbn:de:bvb:703-epub-9405-4'),
        ]], null);
        self::assertSame('Yes', $epub['has_fulltext']);
        self::assertSame('https://epub.uni-bayreuth.de/id/eprint/9405/', $epub['fulltext_url_s']);
        self::assertArrayNotHasKey('fulltext', $epub);

        // ERef only: extracted text stays searchable but is not "available".
        $eref = $mapper->map($base, [
            'bibo:uri' => [$uri('https://eref.uni-bayreuth.de/id/eprint/95983/')],
            'bibo:content' => [['vrid' => null, 'value' => 'Complete text', 'uri' => null, 'title' => null]],
        ], null);
        self::assertSame('Complete text', $eref['fulltext']);
        self::assertArrayNotHasKey('has_fulltext', $eref);
        self::assertArrayNotHasKey('fulltext_url_s', $eref);
    }

    public function testFullTextSourceReadsTheLinkedIdentifierFirst(): void
    {
        $profile = $this->profile([
            'kind' => 'publication',
            'query_by' => 'title',
            'display_fields' => [
                'fulltext_url_s' => ['property' => null, 'type' => 'string', 'index' => false],
            ],
            'facets' => [
                'has_fulltext' => ['property' => null, 'label' => 'Full text available', 'array' => false, 'derived' => true],
            ],
            'fulltext_source' => [
                'property' => ['dcterms:identifier', 'bibo:uri'],
                'url_prefix' => 'https://epub.uni-bayreuth.de/id/eprint/',
            ],
        ]);
        self::assertContains('dcterms:identifier', $profile->readProperties());
        self::assertContains('bibo:uri', $profile->readProperties());
        $link = static fn (string $url, string $label): array => ['vrid' => null, 'value' => $label, 'uri' => $url, 'title' => null];
        $mapper = new PublicationMapper($profile);
        $base = ['id' => 30087, 'is_public' => true, 'title' => 'Publication'];

        // Since 27 October 2026 each source id labels its permalink link.
        $linked = $mapper->map($base, ['dcterms:identifier' => [
            $link('https://eref.uni-bayreuth.de/id/eprint/70514/', 'eref-70514'),
            $link('https://epub.uni-bayreuth.de/id/eprint/5720/', 'epub-5720'),
            $link('http://www.wikidata.org/entity/Q141722498', 'Q141722498'),
        ]], null);
        self::assertSame('https://epub.uni-bayreuth.de/id/eprint/5720/', $linked['fulltext_url_s']);

        // A record synced before still carries the permalink in bibo:uri.
        $older = $mapper->map($base, ['bibo:uri' => [
            $link('https://epub.uni-bayreuth.de/id/eprint/5720/', 'https://epub.uni-bayreuth.de/id/eprint/5720/'),
        ]], null);
        self::assertSame('Yes', $older['has_fulltext']);
    }

    public function testFullTextSourceNeedsAnHttpPrefix(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->profile([
            'kind' => 'publication',
            'fulltext_source' => ['property' => 'bibo:uri', 'url_prefix' => 'epub'],
        ]);
    }
}
