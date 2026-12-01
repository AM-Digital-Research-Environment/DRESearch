<?php

declare(strict_types=1);

namespace DRESearch\Site\ResourcePageBlockLayout;

use DRESearch\Search\Exception\RequestValidationException;
use DRESearch\Search\ResourceScopeResolver;
use DRESearch\Search\SearchProxy;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use DRESearch\Site\BlockLayout\SearchBlockSettings;
use DRESearch\View\BundleAssets;
use DRESearch\View\SurfaceBootstrap;
use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\AbstractResourceEntityRepresentation;
use Omeka\Api\Representation\ItemRepresentation;
use Omeka\Site\ResourcePageBlockLayout\ResourcePageBlockLayoutInterface;

/**
 * "Project records (DRE Search)": a research project's item page lists the
 * project's research records through the research-items search — query box,
 * facets, sort and paging — locked to that project.
 *
 * The block sends only the project's item id (`scope_item`); the server
 * rebuilds the `project_id_s` filter from the item it can read
 * ({@see ResourceScopeResolver}), so a visitor cannot widen the list.
 *
 * It renders nothing — leaving the page to Omeka's own Linked resources — when
 * the item is not a project, has no records, or search is unavailable.
 */
final class ProjectRecords implements ResourcePageBlockLayoutInterface
{
    /** The registered name, which the admin Resource pages screen stores. */
    public const NAME = 'dreSearchProjectRecords';
    public const TEMPLATE = 'common/resource-page-block-layout/dre-search-project-records';

    public function __construct(
        private readonly SearchProxy $proxy,
        private readonly ProfileRegistry $registry,
        /** Reads as the current user; without it no item has records. */
        private readonly ?ApiManager $api = null,
    ) {
    }

    public function getLabel(): string
    {
        return 'Project records (DRE Search)'; // @translate
    }

    public function getCompatibleResourceNames(): array
    {
        return ['items'];
    }

    public function render(PhpRenderer $view, AbstractResourceEntityRepresentation $resource): string
    {
        if (!$resource instanceof ItemRepresentation) {
            return '';
        }
        $itemId = (int) $resource->id();
        return $this->renderProject(
            $view,
            $itemId,
            $resource->resourceClass()?->term(),
            array_map('intval', array_keys($resource->itemSets())),
            fn(SearchProfile $profile): int => $this->countRecords($itemId, $profile),
        );
    }

    /**
     * The block for one item, from plain values (what {@see render()} reads
     * off the representation).
     *
     * @param list<int> $itemSetIds
     * @param \Closure(SearchProfile):int $countRecords the item's records as the
     *        current user may see them; called only for a project
     */
    public function renderProject(
        PhpRenderer $view,
        int $itemId,
        ?string $classTerm,
        array $itemSetIds,
        \Closure $countRecords,
    ): string {
        $profile = $this->registry->get(ResourceScopeResolver::PROFILE);
        if (
            $profile === null
            || $itemId < 1
            || !ResourceScopeResolver::isProject($classTerm, $itemSetIds, $profile->itemSet('project'))
            || $countRecords($profile) < 1
            || !$this->proxy->isAvailable()
        ) {
            return '';
        }

        $settings = new SearchBlockSettings([], $profile);
        // The list is locked to this project, so its Project facet would hold
        // one value.
        $facets = array_values(array_diff($settings->facets(), [ResourceScopeResolver::TITLE_FIELD]));
        try {
            // Shared through the cache like a page block's first page; the
            // project's scope (rebuilt from the item) is part of its key.
            $initial = $this->proxy->firstPage($profile->name(), [
                'q' => '',
                'page' => 1,
                'per_page' => $settings->perPage(),
                'sort' => $settings->defaultSort(),
                'facets' => $facets,
                'scope_item' => $itemId,
            ]);
        } catch (RequestValidationException) {
            // No usable scope: a private project, or not a project.
            return '';
        }
        $found = (int) ($initial['found'] ?? 0);
        if (empty($initial['available']) || $found < 1) {
            return '';
        }

        BundleAssets::inject($view, BundleAssets::SEARCH_BLOCK);
        return $view->partial(self::TEMPLATE, [
            'itemId' => $itemId,
            'found' => $found,
            'bootstrap' => $this->bootstrap($view, $profile, $itemId, $settings, $facets, $initial),
        ]);
    }

    /**
     * The heading's record count as the site's locale writes it ("1,234" on an
     * English site, "1.234" on a German one), as the client formats every
     * count. Omeka makes the site locale PHP's default when intl is loaded;
     * without intl, or for a locale ICU does not know, number_format() is the
     * fallback. The same rule as DRE-theme's FormatNumber helper.
     *
     * @param string|null $locale an ICU locale; the default is the site's
     */
    public static function formatCount(int $value, ?string $locale = null): string
    {
        if (class_exists(\NumberFormatter::class)) {
            try {
                $formatted = (new \NumberFormatter(self::icuLocale($locale), \NumberFormatter::DECIMAL))->format($value);
                if (is_string($formatted)) {
                    return $formatted;
                }
            } catch (\Throwable) {
                // number_format() below.
            }
        }
        return number_format($value);
    }

    /**
     * The locale to format in: the given one, else PHP's default. A POSIX or
     * root default (`en_US_POSIX` under `LANG=C`, as on CI runners and CLI
     * jobs) formats without grouping, so it reads as English, which is what a
     * site with no locale shows anyway.
     */
    private static function icuLocale(?string $locale): string
    {
        $locale = $locale ?? \Locale::getDefault();
        $plain = strtolower($locale);
        if (in_array($plain, ['', 'c', 'posix', 'root'], true) || str_contains($plain, 'posix')) {
            return 'en';
        }
        return $locale;
    }

    /**
     * The client bootstrap: the research items block's, with `scope_item` in
     * place of `block_id`.
     *
     * @param list<string> $facets
     * @param array<string,mixed> $initial
     * @return array<string,mixed>
     */
    public function bootstrap(
        PhpRenderer $view,
        SearchProfile $profile,
        int $itemId,
        SearchBlockSettings $settings,
        array $facets,
        array $initial,
    ): array {
        $surface = SurfaceBootstrap::forView($view, $this->proxy->popularEnabled());
        $corpus = $surface->corpus(
            $profile,
            $settings,
            $facets,
            $settings->showYear() ? $this->proxy->yearBounds($profile->name()) : null,
        );
        return $surface->embedded($corpus, $view->currentSite()?->slug() ?? '', null, $itemId)
            + ['initial_response' => $initial];
    }

    /**
     * Items of the corpus's template that link to the project through
     * `dcterms:isPartOf`, read as the current user: one cheap API count that
     * keeps the block (and its search request) off every project without
     * records.
     */
    private function countRecords(int $itemId, SearchProfile $profile): int
    {
        if ($this->api === null) {
            return 0;
        }
        $query = [
            // The property the profile reads projects from, as the indexer does.
            'property' => [['joiner' => 'and', 'property' => $profile->property(ResourceScopeResolver::TITLE_FIELD) ?? 'dcterms:isPartOf', 'type' => 'res', 'text' => (string) $itemId]],
            'limit' => 1,
        ];
        if ($profile->templateId() !== null) {
            $query['resource_template_id'] = $profile->templateId();
        }
        try {
            return (int) $this->api->search('items', $query, ['returnScalar' => 'id'])->getTotalResults();
        } catch (\Throwable) {
            return 0;
        }
    }
}
