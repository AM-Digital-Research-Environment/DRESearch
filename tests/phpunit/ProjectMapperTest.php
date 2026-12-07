<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Indexer\ProjectMapper;
use DRESearch\Indexer\SectionPhase;
use DRESearch\Test\Support\MapperFixtures;
use PHPUnit\Framework\TestCase;

/** Research projects: linked-title facets, the people on them, a year range and a count. */
final class ProjectMapperTest extends TestCase
{
    use MapperFixtures;

    public function testProjectDocument(): void
    {
        $mapper = new ProjectMapper($this->configProfile('research_projects'));
        $doc = $mapper->map(
            $this->record(5, 'Mobile religion', ['item_count' => 3]),
            [
                'dcterms:abstract' => [$this->literal('  '), $this->literal(' On the move. ')],
                'frapo:isFundedBy' => [$this->link(30, 'DFG'), $this->literal('DFG'), $this->literal(' Volkswagen Foundation ')],
                'dcterms:isPartOf' => [$this->link(17, 'Knowledges')],
                'dcterms:creator' => [$this->link(12, 'Doe, Jane'), $this->literal('Roe, Rick')],
                'foaf:member' => [$this->link(13, 'Poe, Ann'), $this->link(12, 'Doe, Jane')],
                'dcterms:temporal' => [$this->literal('2020-01-01/2023-12-31')],
            ],
            '/files/medium/project.jpg',
        );

        self::assertSame([
            'id' => '5',
            'is_public' => true,
            'title' => 'Mobile religion',
            'abstract' => 'On the move.',
            'institution_ss' => ['DFG', 'Volkswagen Foundation'],
            'section_ss' => ['Knowledges'],
            // A PI without a person record keeps an empty id, so the lists stay parallel.
            'pi_ss' => ['Doe, Jane', 'Roe, Rick'],
            'pi_ids' => ['12', ''],
            'member_ss' => ['Poe, Ann', 'Doe, Jane'],
            'people_ss' => ['Doe, Jane', 'Roe, Rick', 'Poe, Ann'],
            'year_start' => 2020,
            'year_end' => 2023,
            'item_count' => 3,
            'has_items' => 'Yes',
            'thumbnail_url' => '/files/medium/project.jpg',
        ], $doc);
    }

    public function testAnOpenEndedUntitledProjectWithoutItems(): void
    {
        $doc = (new ProjectMapper($this->configProfile('research_projects')))->map(
            $this->record(6, ''),
            ['dcterms:temporal' => [$this->literal('2021')]],
            null,
        );
        self::assertSame('[Untitled #6]', $doc['title']);
        self::assertSame(2021, $doc['year_start']);
        self::assertSame(2021, $doc['year_end'], 'A start alone is a one-year range.');
        self::assertSame(0, $doc['item_count']);
        self::assertSame('No', $doc['has_items']);
        foreach (['abstract', 'institution_ss', 'pi_ss', 'pi_ids', 'member_ss', 'people_ss', 'thumbnail_url'] as $absent) {
            self::assertArrayNotHasKey($absent, $doc);
        }

        $undated = (new ProjectMapper($this->configProfile('research_projects')))->map($this->record(7, 'P'), [], null);
        self::assertArrayNotHasKey('year_start', $undated);
        self::assertArrayNotHasKey('year_end', $undated);
    }

    public function testThePhaseComesFromTheProjectsSections(): void
    {
        $asked = [];
        $mapper = new ProjectMapper(
            $this->configProfile('research_projects'),
            static function (array $ids) use (&$asked): array {
                $asked[] = $ids;
                return [17 => SectionPhase::PHASE_1, 40 => SectionPhase::PHASE_2];
            },
        );
        $batch = [
            1 => ['dcterms:isPartOf' => [$this->link(40, 'Ecologies')]],
            2 => ['dcterms:isPartOf' => [$this->link(17, 'Knowledges'), $this->link(40, 'Ecologies'), $this->link(17, 'Knowledges')]],
            3 => ['dcterms:isPartOf' => [$this->link(50, 'External'), $this->literal('Learning')]],
        ];
        $mapper->prepare($batch);
        self::assertSame([[40, 17, 50]], $asked, 'Every linked section of the batch is looked up once.');

        self::assertSame(['Phase 2'], $mapper->map($this->record(1, 'A'), $batch[1], null)['phase_ss']);
        self::assertSame(['Phase 1', 'Phase 2'], $mapper->map($this->record(2, 'B'), $batch[2], null)['phase_ss'], 'A project in both phases lists each once.');
        self::assertArrayNotHasKey('phase_ss', $mapper->map($this->record(3, 'C'), $batch[3], null), 'External and unlinked sections give no phase.');
        self::assertArrayNotHasKey('phase_ss', $mapper->map($this->record(4, 'D'), [], null));
    }

    public function testWithoutALookupThereIsNoPhase(): void
    {
        $mapper = new ProjectMapper($this->configProfile('research_projects'));
        $values = ['dcterms:isPartOf' => [$this->link(17, 'Knowledges')]];
        $mapper->prepare([5 => $values]);
        self::assertArrayNotHasKey('phase_ss', $mapper->map($this->record(5, 'P'), $values, null));
    }

    /** SectionPhase cannot read the sections profile; its terms must stay the ones that profile shows. */
    public function testThePhaseRuleReadsTheSectionsLeadershipProperties(): void
    {
        $fields = $this->configProfile('research_sections')->displayFields();
        self::assertSame(SectionPhase::PI_TERM, $fields['pi_ss']['property']);
        self::assertSame(SectionPhase::SPOKESPERSON_TERM, $fields['spokesperson_ss']['property']);
    }
}
