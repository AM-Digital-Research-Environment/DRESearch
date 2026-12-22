<?php

declare(strict_types=1);

namespace DRESearch\Test;

use Laminas\Form\Element\Hidden;
use Laminas\Form\Form;
use Laminas\View\Renderer\PhpRenderer;
use Laminas\View\Resolver\TemplatePathStack;
use PHPUnit\Framework\TestCase;

/** What the maintenance page shows for each corpus, and the form its buttons submit. */
final class MaintenanceViewTest extends TestCase
{
    use SiteViewFixture;

    protected function setUp(): void
    {
        if (!class_exists(PhpRenderer::class) || !class_exists(Form::class)) {
            self::markTestSkipped('Requires Omeka core (Laminas View and Form).');
        }
    }

    public function testEachRowReindexesItsCorpusThroughTheOneForm(): void
    {
        $xpath = $this->render([
            $this->corpus('research_items', 'Research items'),
            $this->corpus('site_items_4', 'Research items'),
        ]);
        $forms = $this->elements($xpath, '//form[@id="dre-search-maintenance"]');
        self::assertCount(1, $forms);
        self::assertSame('/omeka/admin/dre-search/reindex', $forms[0]->getAttribute('action'));

        $labels = [];
        foreach ($this->elements($xpath, '//tr//button[@form="dre-search-maintenance"][@name="profile"]') as $button) {
            $labels[$button->getAttribute('value')] = $button->getAttribute('aria-label');
        }
        self::assertSame([
            'research_items' => 'Reindex: Research items (Default site)',
            'site_items_4' => 'Reindex: Research items (Site: wm2w)',
        ], $labels, 'Two corpora of the same name are told apart.');
        self::assertCount(1, $this->elements($xpath, '//input[@name="allow_shrink"]'));
        self::assertCount(0, $this->elements($xpath, '//*[contains(concat(" ", @class, " "), " warning ")]'), 'Omeka\'s .warning is unreadable on white.');
    }

    public function testStatesAreSpelledOut(): void
    {
        $text = $this->render([
            $this->corpus('research_items', 'Research items', ['public' => 'hiding', 'pending' => 3]),
            $this->corpus('icdl_people', 'People', ['public' => 'paused', 'pending' => 1, 'is_value' => true]),
        ])->document->textContent;
        self::assertStringContainsString('3 records hidden from public search', $text);
        self::assertStringContainsString('1 pending changes. A name cannot be hidden record by record', $text);
        self::assertStringContainsString('Names read from another corpus', $text);
    }

    public function testWithoutAConnectionNothingCanBeReindexed(): void
    {
        $xpath = $this->render([$this->corpus('research_items', 'Research items')], false);
        self::assertCount(0, $this->elements($xpath, '//button[@name="profile" or @name="reindex_all" or @name="reindex_site"]'));
        self::assertStringContainsString('Configure the Typesense connection before reindexing.', $xpath->document->textContent);
    }

    /** @return list<\DOMElement> */
    private function elements(\DOMXPath $xpath, string $query): array
    {
        $found = [];
        foreach ($xpath->query($query) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $found[] = $node;
            }
        }
        return $found;
    }

    /**
     * @param array<string,mixed> $with
     * @return array<string,mixed>
     */
    private function corpus(string $name, string $label, array $with = []): array
    {
        return $with + [
            'name' => $name, 'label' => $label, 'collection' => $name . '_current', 'sites' => [], 'is_value' => false,
            'reachable' => true, 'documents' => 12, 'error' => null, 'state' => ['status' => 'live'], 'pending' => 0,
            'oldest_pending' => null, 'public' => 'live', 'rejected' => [],
        ];
    }

    /** @param array{0:array<string,mixed>, 1?:array<string,mixed>} $corpora the first on the default site, the second on wm2w */
    private function render(array $corpora, bool $configured = true): \DOMXPath
    {
        $view = new PhpRenderer();
        $view->setResolver(new TemplatePathStack(['script_paths' => [dirname(__DIR__, 2) . '/view']]));
        $helpers = $view->getHelperPluginManager();
        $this->stubSiteHelpers($view, null);
        $echo = new class {
            public function __invoke(mixed $value = ''): string
            {
                return is_string($value) ? $value : '';
            }
        };
        foreach (['translate', 'pageTitle', 'assetUrl'] as $name) {
            $helpers->setService($name, $echo);
        }
        (new \Laminas\Form\ConfigProvider())->getViewHelperConfig();
        $helpers->configure((new \Laminas\Form\ConfigProvider())->getViewHelperConfig());

        $form = new Form('maintenance');
        $form->add(new Hidden('csrf'));
        $groups = [['key' => 'default', 'slug' => null, 'label' => 'Default site', 'profiles' => [$corpora[0]]]];
        if (isset($corpora[1])) {
            $groups[] = ['key' => 'wm2w', 'slug' => 'wm2w', 'label' => 'Site: wm2w', 'profiles' => [$corpora[1]]];
        }
        $html = $view->render('dre-search/admin/maintenance/index', [
            'site' => null, 'site_groups' => $groups, 'configured' => $configured, 'server' => ['reachable' => $configured, 'error' => null],
            'profiles' => $corpora, 'form' => $form, 'worker' => null, 'search_key' => null, 'corpora' => null, 'min_retained_ratio' => 0.5,
            'analytics' => ['enabled' => false, 'rows' => []],
            'popular' => ['enabled' => true, 'store' => true, 'analytics' => false, 'min_count' => 5, 'limit' => 5, 'profiles' => []],
        ]);
        $document = new \DOMDocument();
        self::assertTrue($document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR));
        return new \DOMXPath($document);
    }
}
