<?php
declare(strict_types=1);

/**
 * DRESearch module configuration.
 *
 * Wires the public search proxy, the admin maintenance page, the search page
 * blocks, services, view templates, and the services behind incremental
 * indexing (Module::attachListeners() attaches the write listeners). Lean — no
 * browse tables, no scoped-key endpoints.
 */

namespace DRESearch;

return [
    'service_manager' => [
        'factories' => [
            Search\CorpusCounts::class => Service\CorpusCountsFactory::class,
            // Lazily builds the Typesense client from settings → env → config
            // defaults. Reports isConfigured(); getClient() returns null when
            // Typesense is not set up, so every consumer degrades gracefully.
            Search\TypesenseClientProvider::class => Service\TypesenseClientProviderFactory::class,
            // The key public searches run with: limited to documents:search on
            // the profiles' aliases (an operator's, or one minted once with the
            // admin key); the admin key stays for indexing and maintenance.
            Search\TypesenseSearchKeyProvider::class => Service\Search\TypesenseSearchKeyProviderFactory::class,
            // Server-side search: forwards queries to Typesense, forcing
            // is_public:=true, and normalises the response for the client.
            Search\SearchProxy::class => Service\SearchProxyFactory::class,
            Search\BlockScopeResolver::class => Service\Search\BlockScopeResolverFactory::class,
            Search\RateLimiter::class => Service\Search\RateLimiterFactory::class,
            // The search profiles (corpora) and their facet / index mapping,
            // built from the 'dre_search.profiles' config below. A reuser
            // overrides templates, item sets, facets, query fields, etc. via
            // config/local.config.php — no module source edits needed.
            Settings\ProfileRegistry::class => Service\ProfileRegistryFactory::class,
            // Incremental indexing: Omeka writes queue SQL work for the profiles
            // that hold each item; one background worker applies it
            // (Module::attachListeners, ItemEventListener, DrainSearchChanges).
            Indexer\IncrementalIndexer::class => Service\Indexer\IncrementalIndexerFactory::class,
            // Event-handler class that owns the api.*.post bodies, kept out of
            // Module.php so the listener logic stays testable.
            Indexer\ItemEventListener::class => Service\Indexer\ItemEventListenerFactory::class,
            Indexer\RebuildStateStore::class => Service\Indexer\RebuildStateStoreFactory::class,
            Indexer\ReindexOrchestrator::class => Service\Indexer\ReindexOrchestratorFactory::class,
        ],
    ],

    'controllers' => [
        'factories' => [
            Controller\SearchController::class            => Service\SearchControllerFactory::class,
            Controller\Admin\MaintenanceController::class => Service\Controller\MaintenanceControllerFactory::class,
        ],
    ],

    'form_elements' => [
        'invokables' => [
            Form\ConfigForm::class      => Form\ConfigForm::class,
            Form\MaintenanceForm::class => Form\MaintenanceForm::class,
        ],
    ],

    // Page blocks — let editors drop a faceted search surface onto any Site
    // page. One per corpus, all one class (Site\BlockLayout\SearchBlock) bound
    // by the factory to the profile Settings\BlockProfiles names for each
    // layout. Omeka's picker lists only names configured here, so each is
    // repeated as a literal (a class constant would autoload the class while
    // Omeka merges configs); a test keeps this list and BlockProfiles equal.
    // Pages store these names: they never change.
    'block_layouts' => [
        'factories' => [
            // Research items: keeps the original 'dreSearch' id so blocks
            // already placed on site pages keep working after the upgrade.
            'dreSearch'             => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchProjects'     => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchPublications' => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchPodcasts'     => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchVideos'       => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchChronicles'   => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchPeople'       => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchSections'     => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchOrganisations' => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchGenres'       => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchLanguages'    => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchLocations'    => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchSubjects'     => Service\BlockLayout\SearchBlockFactory::class,
            // The ICDL site's corpora (placed on pages of the icdl site only).
            'dreSearchIcdlBibliography' => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchIcdlGdoEvents'    => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchIcdlPeople'       => Service\BlockLayout\SearchBlockFactory::class,
            'dreSearchIcdlSubjects'     => Service\BlockLayout\SearchBlockFactory::class,
            // A site's own research items: the corpus of the site whose page
            // the block is on (ProfileRegistry::siteCorpus()), so one layout
            // serves every sub-site that enables one.
            'dreSearchSiteItems'        => Service\BlockLayout\SearchBlockFactory::class,
        ],
    ],

    // Resource page block: a research project's item page lists the project's
    // research records through the research-items search, locked to the
    // project server-side (scope_item). Renders nothing on any other item.
    'resource_page_block_layouts' => [
        'factories' => [
            'dreSearchProjectRecords' => Service\BlockLayout\ProjectRecordsFactory::class,
        ],
    ],
    // Used only by sites that never saved their Resource pages configuration
    // (core appends it to the theme's blocks); Module::install()/upgrade() add
    // it to saved configurations (Site\ResourcePagePlacement). A literal: a
    // class constant here would autoload the class while Omeka merges configs.
    'resource_page_blocks_default' => [
        'items' => [
            'main' => ['dreSearchProjectRecords'],
        ],
    ],

    'view_helpers' => [
        'invokables' => [
            // Serialises the per-block bootstrap blob with consistent,
            // injection-safe JSON flags (JSON_HEX_TAG).
            'dreBootstrapJson' => View\Helper\DreBootstrapJson::class,
            // Injects the Svelte bundle into <head>; the theme calls it early in
            // layout.phtml so the header search bar (layout chrome) gets the bundle.
            'dreSearchAssets'  => View\Helper\SearchAssets::class,
        ],
        'factories' => [
            // Theme header search bar (federated autocomplete). The theme calls
            // it guarded by getHelperPluginManager()->has('dreSearchBar'), so it
            // degrades to the core search form when this module is absent.
            'dreSearchBar'       => Service\View\Helper\SearchBarFactory::class,
            // The federated results page surface (one tab per corpus).
            'dreFederatedSearch' => Service\View\Helper\FederatedSearchFactory::class,
        ],
    ],

    'router' => [
        'routes' => [
            // Public JSON proxy — the page block's search + autocomplete calls.
            // Top-level (not site-scoped) so one block works on any site; the
            // block passes basePath()-resolved URLs to the client.
            'dre-search-api-search' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/search',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiSearch',
                    ],
                ],
            ],
            // One sidebar facet's values matching the text typed into its
            // search box, under the current query and the other filters.
            'dre-search-api-facet' => [
                'type' => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route' => '/dre-search/api/facet',
                    'defaults' => ['controller' => Controller\SearchController::class, 'action' => 'apiFacet'],
                ],
            ],
            // Bulk citation export of the current result set (txt/json/ris/bibtex
            // are serialized client-side from the returned documents).
            'dre-search-api-export' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/export',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiExport',
                    ],
                ],
            ],
            'dre-search-api-suggest' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/suggest',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiSuggest',
                    ],
                ],
            ],
            // Federated autocomplete across every corpus (the theme header bar).
            'dre-search-api-suggest-all' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/suggest-all',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiSuggestAll',
                    ],
                ],
            ],
            // Federated search (per-corpus counts + the focused corpus's results)
            // — backs the grouped-by-type results page.
            'dre-search-api-search-all' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/search-all',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiSearchAll',
                    ],
                ],
            ],
            // Typesense v30 union search: one relevance-ranked result stream
            // across the curated federated scope, still behind the server-held
            // key. Union results intentionally carry no facets.
            'dre-search-api-union' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/union',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiUnion',
                    ],
                ],
            ],
            // Location map payload: the same validated query/filter scope as
            // list search, paged server-side and reduced to geocoded documents.
            'dre-search-api-map' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/map',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiMap',
                    ],
                ],
            ],
            // A corpus's editor-approved popular searches, offered in the empty
            // search box (empty unless popular_searches.enabled).
            'dre-search-api-popular' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/popular',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiPopular',
                    ],
                ],
            ],

            // Monitoring probe (no secrets): Typesense reachability, corpus
            // states, queue age and worker liveness.
            'dre-search-api-health' => [
                'type'    => \Laminas\Router\Http\Literal::class,
                'options' => [
                    'route'    => '/dre-search/api/health',
                    'defaults' => [
                        'controller' => Controller\SearchController::class,
                        'action'     => 'apiHealth',
                    ],
                ],
            ],

            // Federated results page, site-scoped so Omeka wraps it in the active
            // theme layout and currentSite() resolves. Child of the core `site`
            // route → /s/{site-slug}/dre-search. Mirrors the admin child route
            // pattern below (own __NAMESPACE__ + FQCN controller); __SITE__ is
            // inherited from the parent route, so site context is preserved.
            'site' => [
                'child_routes' => [
                    'dre-search' => [
                        'type'    => \Laminas\Router\Http\Literal::class,
                        'options' => [
                            'route'    => '/dre-search',
                            'defaults' => [
                                '__NAMESPACE__' => 'DRESearch\Controller',
                                'controller'    => Controller\SearchController::class,
                                'action'        => 'results',
                            ],
                        ],
                    ],
                ],
            ],

            // Admin maintenance: connection status + reindex dispatch.
            'admin' => [
                'child_routes' => [
                    'dre-search' => [
                        'type'    => \Laminas\Router\Http\Literal::class,
                        'options' => [
                            'route'    => '/dre-search',
                            'defaults' => [
                                '__NAMESPACE__' => 'DRESearch\Controller\Admin',
                                'controller'    => Controller\Admin\MaintenanceController::class,
                                'action'        => 'index',
                            ],
                        ],
                        'may_terminate' => true,
                        'child_routes' => [
                            'reindex' => [
                                'type'    => \Laminas\Router\Http\Literal::class,
                                'options' => [
                                    'route'    => '/reindex',
                                    'defaults' => ['action' => 'reindex'],
                                ],
                            ],
                            // Approve / hide / revoke a popular-search candidate.
                            'moderate' => [
                                'type'    => \Laminas\Router\Http\Literal::class,
                                'options' => [
                                    'route'    => '/moderate',
                                    'defaults' => ['action' => 'moderate'],
                                ],
                            ],
                        ],
                    ],
                    'site' => [
                        'child_routes' => [
                            'slug' => [
                                'child_routes' => [
                                    'dre-search' => [
                                        'type'    => \Laminas\Router\Http\Literal::class,
                                        'options' => [
                                            'route'    => '/dre-search',
                                            'defaults' => [
                                                '__NAMESPACE__' => 'DRESearch\Controller\Admin',
                                                'controller'    => Controller\Admin\MaintenanceController::class,
                                                'action'        => 'site',
                                            ],
                                        ],
                                        'may_terminate' => true,
                                        'child_routes' => [
                                            'reindex' => [
                                                'type'    => \Laminas\Router\Http\Literal::class,
                                                'options' => [
                                                    'route'    => '/reindex',
                                                    'defaults' => ['action' => 'siteReindex'],
                                                ],
                                            ],
                                            'moderate' => [
                                                'type'    => \Laminas\Router\Http\Literal::class,
                                                'options' => [
                                                    'route'    => '/moderate',
                                                    'defaults' => ['action' => 'siteModerate'],
                                                ],
                                            ],
                                            'corpora' => [
                                                'type'    => \Laminas\Router\Http\Literal::class,
                                                'options' => [
                                                    'route'    => '/corpora',
                                                    'defaults' => ['action' => 'siteCorpora'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],

    'view_manager' => [
        'template_path_stack' => [
            __DIR__ . '/../view',
        ],
    ],

    // Gettext catalogues: language/<locale>.mo, built from language/template.pot
    // (scripts/build-translations.php). They also translate the client's UI
    // strings, which View\ClientStrings hands to the Svelte bundle.
    'translator' => [
        'translation_file_patterns' => [
            [
                'type'        => 'gettext',
                'base_dir'    => dirname(__DIR__) . '/language',
                'pattern'     => '%s.mo',
                'text_domain' => null,
            ],
        ],
    ],

    // A site-navigation link to the federated results page, so editors can put
    // "Search everything" in a site menu without a hand-typed URL.
    'navigation_links' => [
        'invokables' => [
            'dreSearchResults' => Site\Navigation\Link\FederatedSearch::class,
        ],
    ],

    // Sidebar entry under Omeka's "Modules" admin menu.
    'navigation' => [
        'AdminModule' => [
            [
                'label'    => 'DRE Search', // @translate
                'route'    => 'admin/dre-search',
                'resource' => Controller\Admin\MaintenanceController::class,
                // Without a privilege the ACL is asked about ALL privileges, which
                // editors and site admins (granted index/reindex) do not hold, so
                // the entry was hidden from them although the page opened.
                'privilege' => 'index',
                'class'    => 'o-icon-search',
                'pages'    => [
                    ['route' => 'admin/dre-search/reindex', 'visible' => false],
                    ['route' => 'admin/dre-search/moderate', 'visible' => false],
                ],
            ],
        ],
        'site' => [
            [
                'label'         => 'DRE Search', // @translate
                'route'         => 'admin/site/slug/dre-search',
                'action'        => 'site',
                'resource'      => Controller\Admin\MaintenanceController::class,
                'privilege'     => 'site',
                'useRouteMatch' => true,
                'pages'         => [
                    ['route' => 'admin/site/slug/dre-search/reindex', 'visible' => false],
                    ['route' => 'admin/site/slug/dre-search/moderate', 'visible' => false],
                    ['route' => 'admin/site/slug/dre-search/corpora', 'visible' => false],
                ],
            ],
        ],
    ],

    // ── Module configuration ────────────────────────────────────────────
    // Everything instance-specific lives here and is overridable, key by key,
    // via config/local.config.php — porting DRESearch to another Omeka instance
    // means a config override, not a source edit. The Typesense field names
    // (type_s, institution_ss, year_start, …) are the stable interface; what
    // backs each one on the Omeka side is what you change.
    //
    // Connection bits are additionally overridable by the admin settings form
    // and by environment variables (see TypesenseClientProviderFactory).
    'dre_search' => [
        'typesense' => [
            'host'     => 'typesense',
            'port'     => 8108,
            'protocol' => 'http',
            // Seconds. Public searches hold a PHP worker while a visitor waits,
            // so they give up sooner than background imports of full texts.
            'connect_timeout' => 2.0,
            'search_timeout'  => 5.0,
            'index_timeout'   => 60.0,
        ],
        'operations' => [
            // The live generation and one rollback target are always kept.
            // Older retired generations are deleted at the next promotion (0),
            // or after this many days: each one is a full corpus copy in
            // Typesense RAM and may hold metadata since made private.
            'retention_days' => 0,
            // Public search hides records with queued, not-yet-applied changes
            // (their indexed copy may be stale). Above this many per corpus it
            // pauses that corpus instead, until the worker catches up.
            'pending_exclusion_limit' => 250,
            // A rebuild that would shrink a corpus below this fraction of the
            // live generation is refused (0 disables); the maintenance page
            // can override it for an intended drop.
            'min_retained_ratio' => 0.5,
        ],
        // Requests per minute per client for each public endpoint group. Set
        // trusted_proxies (IPs or CIDRs of your reverse proxies) when PHP sees
        // the proxy as REMOTE_ADDR — otherwise every visitor shares one bucket.
        // The AMIRA stack's nginx already restores the client address.
        'rate_limits' => [
            'trusted_proxies' => [],
            'search' => 120,
            'facet' => 120,
            'export' => 10,
            'suggest' => 120,
            'federated' => 60,
            'union' => 60,
            'map' => 30,
            'health' => 30,
        ],
        // "Popular searches" in the empty search box, from Typesense's
        // popular-query analytics (Maintenance → Provision analytics). Off by
        // default: it shows visitors what other visitors typed. Queries typed
        // at least min_count times that found something, and not shaped like
        // personal data (an address, a URL, a long digit run), become
        // candidates; only those an editor approves on the maintenance page
        // are shown, because anyone can repeat a query until it counts.
        'popular_searches' => [
            'enabled' => false,
            'min_count' => 5,
            'limit' => 5,
        ],
        'federated' => [
            // Keep authority-only term corpora on their dedicated tabs so a
            // short query is not swamped by generic vocabulary matches. This
            // list is deliberately instance-overridable in local.config.php.
            'union_profiles' => [
                'research_items',
                'research_projects',
                'research_publications',
                'research_podcasts',
                'research_videos',
                'research_chronicles',
                'research_people',
                'research_organisations',
            ],
            // The merged stream of a site whose corpora name it (`sites`),
            // in place of union_profiles there. The ICDL site merges its
            // bibliography and events; its people and subject indexes keep
            // their own tabs. A site not listed merges union_profiles, less
            // any corpus that names other sites.
            'site_union_profiles' => [
                'icdl' => ['icdl_bibliography', 'icdl_gdo_events'],
            ],
        ],

        // A site's own corpus, enabled per site under Sites → {site} → DRE
        // Search ("This site's research items"): the `base` profile's mapping,
        // facets and source scope narrowed to the site's items (item_site),
        // generated as `site_items_<site id>` on `collection` with {site}
        // replaced by the site id. Set to null to offer no site corpora.
        // docs/site-corpora.md.
        'site_corpus' => [
            'base'       => 'research_items',
            'label'      => 'Research items', // @translate
            // Where the site lists the base corpus as well.
            'label_beside_base' => 'This site’s research items', // @translate
            'collection' => 'dre_site_{site}_items_current',
        ],

        // ── Search profiles (corpora) ───────────────────────────────────────
        // Each profile is an independent Typesense collection + facet/index
        // mapping. The first profile is the default (used when a request/block
        // omits a profile name). Add a corpus of an existing kind by adding a
        // profile here and a block layout (a Settings\BlockProfiles::LAYOUTS
        // row + its name under block_layouts above); a new kind also needs a
        // mapper (Indexer\MapperRegistry) and a card — no rewrite (see
        // docs/profile-configuration.md). Each profile's `kind` selects its
        // indexer mapper and its result card ('item' | 'project' |
        // 'publication' | 'podcast' | 'video' | 'chronicle' | 'person' | 'section' |
        // 'organisation' | 'term'). The
        // `term` kind (genres, languages, locations, subjects & tags) is the
        // generic authority-term corpus: a name + optional Type facet + reverse-
        // link counts, all driven by config (TermMapper + TermCard).
        //
        // The kind also picks the line under an autocomplete suggestion's
        // title (e.g. a project's section and years). A profile may set its
        // own with `suggest_subtitle`: a list of parts, each a field or
        // "a|b" alternatives (the first with a value wins; `year_range` gives
        // a range corpus's years), e.g.
        //     'suggest_subtitle' => ['author_ss|editor_ss|type_s', 'year'],
        // See SearchProfile::SUBTITLE_DEFAULTS for each kind's.
        'profiles' => [

            // Research items — resource template 10. Its facets are resolved from
            // linked authority items (three share a property and are split by
            // the target's dcterms:type / item set; see ResearchItemMapper).
            'research_items' => [
                'label'       => 'Research items', // @translate
                // Alias that always points at the live collection; the reindexer
                // builds dre_research_<timestamp> and swaps the alias atomically.
                'collection'  => 'dre_research_current',
                'kind'        => 'item',
                'template_id' => 10,
                'item_set_id' => null, // research items aren't confined to one set
                'query_by'    => 'title,abstract,description,subject_ss,tag_ss,creator_ss',
                // mode 'single' = one origin year; facet => a year range slider.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:issued', 'label' => 'Year', 'facet' => true],

                // Authority item sets backing the facets (DRE instance defaults).
                'authority_item_sets' => [
                    'type'     => 1,
                    'language' => 19,
                    'project'  => 20,
                    'location' => 1851,
                    'subject'  => 1852,
                    'audience' => 3169,
                    'digital'  => 7438,
                    'genre'    => 21, // also on dcterms:format — excluded from digitisation
                ],

                // dcterms:type discriminator target items, used to split the
                // shared-property facets (see ResearchItemMapper): a local tag
                // from an LCSH subject, a country from a city or region.
                'type_items' => [
                    'tag'          => 22199,
                    'country'      => 3168,
                ],

                // Facets: Typesense field => { Omeka property, UI label,
                // multi-valued? }. Order here is the display order.
                'facets' => [
                    'type_s'          => ['property' => 'dcterms:type',       'label' => 'Type',                'array' => false],
                    'project_s'       => ['property' => 'dcterms:isPartOf',   'label' => 'Project',             'array' => false],
                    // Geographic facets. Place of origin = the exact place recorded
                    // (dcterms:spatial, e.g. "Bayreuth"); Country = that rolled up to
                    // the parent country (e.g. "Germany") for broad browsing; Current
                    // location = where the item is held now (dcterms:provenance — a
                    // specific place OR repository institution). origin_ss & country_ss
                    // both read dcterms:spatial — the mapper fills both
                    // (ResearchItemMapper): origin_ss keeps the linked place verbatim,
                    // country_ss rolls a city/region up to its country.
                    'origin_ss'       => ['property' => 'dcterms:spatial',    'label' => 'Place of origin',     'array' => true],
                    'country_ss'      => ['property' => 'dcterms:spatial',    'label' => 'Country',             'array' => true],
                    'provenance_ss'   => ['property' => 'dcterms:provenance', 'label' => 'Current location',    'array' => true],
                    'language_ss'     => ['property' => 'dcterms:language',   'label' => 'Language',            'array' => true],
                    'subject_ss'      => ['property' => 'dcterms:subject',  'label' => 'Subject',             'array' => true],
                    'tag_ss'          => ['property' => 'dcterms:subject',  'label' => 'Tag',                 'array' => true],
                    'audience_ss'     => ['property' => 'dcterms:audience', 'label' => 'Target audience',     'array' => true],
                    'digitisation_ss' => ['property' => 'dcterms:format',   'label' => 'Digitisation method', 'array' => true],
                ],

                // creator_ss is populated by ResearchItemMapper from a union of
                // role properties (see read_properties); declared here only so
                // the schema knows the field. property = null (mapper-emitted).
                'display_fields' => [
                    'creator_ss' => ['property' => null, 'type' => 'string[]', 'facet' => true],
                    // The project_s project's item id: a filter key that survives
                    // a title change and tells same-titled projects apart, for
                    // links such as ?f.project_id_s=1797 (#45). Filterable, never
                    // a sidebar facet; the chip shows project_s.
                    'project_id_s' => ['property' => null, 'type' => 'string', 'facet' => true],
                    // Where a record published elsewhere is cited: its DOI,
                    // else the address its holder gives it (fabio:hasURL),
                    // else its page here — DRE SEO's rule for the record page
                    // (CitationData::buildWork), so an export cites the same
                    // place. Exported only, never searched or shown.
                    'doi_s' => ['property' => null,           'type' => 'string', 'facet' => false, 'index' => false],
                    'url_s' => ['property' => 'fabio:hasURL', 'type' => 'string', 'facet' => false, 'index' => false],
                ],

                // Extra property terms the reindexer must read beyond the facet
                // properties (display, dates, creator roles). The roles are
                // ResearchItemMapper::CREATOR_TERMS: every MARC relator a person
                // holds on template 10.
                'read_properties' => [
                    'dcterms:abstract', 'dcterms:description', 'bibo:doi',
                    'dcterms:issued', 'dcterms:created', 'dcterms:date',
                    'dcterms:creator', 'dcterms:contributor', 'marcrel:aut', 'marcrel:edt', 'marcrel:ctb', 'marcrel:cre',
                    'marcrel:pht', 'marcrel:col', 'marcrel:ive', 'marcrel:ivr', 'marcrel:pro', 'marcrel:drt',
                    'marcrel:cmp', 'marcrel:mus', 'marcrel:sng', 'marcrel:trl', 'marcrel:art', 'marcrel:cur',
                    'marcrel:act', 'marcrel:rcp', 'marcrel:arr', 'marcrel:ard', 'marcrel:asn', 'marcrel:cng',
                    'marcrel:com', 'marcrel:dtc', 'marcrel:fmd', 'marcrel:fmk', 'marcrel:mod', 'marcrel:nrt',
                    'marcrel:orm', 'marcrel:oth', 'marcrel:pan', 'marcrel:pat', 'marcrel:prn', 'marcrel:pbd',
                    'marcrel:rcd', 'marcrel:rpt', 'marcrel:rth', 'marcrel:rtm', 'marcrel:res', 'marcrel:aus',
                    'marcrel:sec', 'marcrel:sgn', 'marcrel:tld', 'marcrel:trc', 'marcrel:vdg', 'marcrel:voc',
                ],

                // Private full text approved for public discovery and limited
                // quotation, off until item_sets names a collection whose
                // rights allow it (e.g. [27724], ILAM's OCR text, in
                // local.config.php). A public record in one of these sets is
                // then found by a word of its PRIVATE `property` literal, and
                // its card shows one capped excerpt around the match; the text
                // itself is never returned. Rebuild the corpus after changing
                // the list (docs/profile-configuration.md).
                'restricted_fulltext' => [
                    'property'  => 'bibo:content',
                    'item_sets' => [],
                ],
            ],

            // Research projects — resource template 5, item set 20. Links are
            // unambiguous (frapo:isFundedBy = institution, dcterms:isPartOf =
            // research section, dcterms:creator = PI), so facets resolve straight
            // from the linked title (see ProjectMapper). A date *range* from
            // dcterms:temporal, and a reverse count of the research items that
            // belong to each project (the has_items facet + card figure).
            'research_projects' => [
                'label'       => 'Research projects', // @translate
                'collection'  => 'dre_projects_current',
                'kind'        => 'project',
                'template_id' => 5,
                'item_set_id' => 20,
                'query_by'    => 'title,abstract,pi_ss,member_ss,institution_ss,section_ss',
                // mode 'range' = start/end years; facet => a year range slider.
                'date'        => ['mode' => 'range', 'property' => 'dcterms:temporal', 'label' => 'Year', 'facet' => true],

                'facets' => [
                    'institution_ss' => ['property' => 'frapo:isFundedBy', 'label' => 'Institution',       'array' => true],
                    'section_ss'     => ['property' => 'dcterms:isPartOf',  'label' => 'Research section',   'array' => true],
                    // Derived (mapper-built): "Phase 1" / "Phase 2", the phase of
                    // the project's sections (SectionPhase: PIs = AM 1.0,
                    // spokesperson = AM 2.0). A list, in case a project spans both.
                    'phase_ss'       => ['property' => null, 'label' => 'Phase', 'array' => true, 'derived' => true],
                    // Derived (mapper-built) facet: union of PIs + members, so a
                    // project is findable by anyone associated with it.
                    'people_ss'      => ['property' => null, 'label' => 'Associated people', 'array' => true, 'derived' => true],
                    'has_items'      => ['property' => null, 'label' => 'Has research items', 'array' => false, 'derived' => true],
                ],

                // pi_ss / member_ss are linked-title fields the mapper fills from
                // their property; pi_ids carries the matching person item ids (so
                // the card can link each PI to its Omeka page); item_count is the
                // reverse-count figure.
                'display_fields' => [
                    'pi_ss'      => ['property' => 'dcterms:creator', 'type' => 'string[]', 'facet' => false],
                    'pi_ids'     => ['property' => null, 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'member_ss'  => ['property' => 'foaf:member',     'type' => 'string[]', 'facet' => false],
                    'item_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                'read_properties' => ['dcterms:abstract'],

                // has_items / item_count: count research items (template 10) that
                // link to each project via dcterms:isPartOf. Public items only.
                'item_link' => [
                    'from_template' => 10,
                    'property'      => 'dcterms:isPartOf',
                ],
            ],

            // Publications — the cluster bibliography (journal articles, books,
            // chapters, theses, …). These span some twenty type-specific templates but
            // share a single item set, so the corpus is defined by item_set_id
            // (template_id is null). Links are unambiguous: bibo:authorList =
            // authors, dcterms:isPartOf = journal/book title, dcterms:publisher =
            // publisher; keywords + language are linked subjects/languages (literal
            // fallback). The card shows a formatted bibliographic reference: authors
            // and editors are separate bylines (editors marked "(eds.)") but merged
            // into one "Author / Editor" facet (creator_ss); the mapper also emits
            // volume/issue, a page range, and a DOI link.
            'research_publications' => [
                'label'       => 'Publications', // @translate
                'collection'  => 'dre_publications_current',
                'kind'        => 'publication',
                'template_id' => null, // spans the publication-type templates (article, book, chapter, …)
                'item_set_id' => 29918, // the single "publications" item set holds them all
                'query_by'    => 'title,abstract,fulltext,author_ss,editor_ss,container_ss,publisher_ss,keyword_ss',
                // mode 'single' = one publication year; facet => a year range slider.
                // dcterms:date is a numeric:timestamp whose @value is the year.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:date', 'label' => 'Year', 'facet' => true],

                'facets' => [
                    // Derived single-value facet rendered as a compact quick
                    // toggle rather than a checkbox group, first so it sits
                    // under the year instead of below the long lists: "Yes"
                    // when fulltext_source (below) finds the record.
                    'has_fulltext' => ['property' => null,                'label' => 'Full text available', 'array' => false, 'derived' => true],
                    'type_s'       => ['property' => 'dcterms:type',      'label' => 'Type',            'array' => false],
                    // Person facet — the union of authors + editors, so one filter
                    // finds everything a person authored OR edited. Mapper-emitted
                    // (property null) from bibo:authorList ∪ bibo:editorList; the card
                    // filters on it when an author/editor byline name is clicked.
                    'creator_ss'   => ['property' => null,                'label' => 'Author / Editor', 'array' => true, 'derived' => true],
                    'container_ss' => ['property' => 'dcterms:isPartOf',  'label' => 'Journal / Book',  'array' => true],
                    'publisher_ss' => ['property' => 'dcterms:publisher', 'label' => 'Publisher',       'array' => true],
                    'keyword_ss'   => ['property' => 'dcterms:subject',   'label' => 'Keyword',         'array' => true],
                    'language_ss'  => ['property' => 'dcterms:language',  'label' => 'Language',        'array' => true],
                ],

                // Full text is available when EPub Bayreuth, the cluster's
                // open-access repository, holds the record: the publications
                // sync attaches EPub's PDF and links the record's epub-N
                // identifier to its permalink (dcterms:identifier; bibo:uri on
                // records synced before 27 October 2026). ERef is metadata-only.
                // The mapper flags has_fulltext and emits the permalink as
                // fulltext_url_s for the card's link.
                'fulltext_source' => [
                    'property'   => ['dcterms:identifier', 'bibo:uri'],
                    'url_prefix' => 'https://epub.uni-bayreuth.de/id/eprint/',
                ],

                // Display fields. author_ss / editor_ss keep the two roles apart for
                // the byline (the card marks editors "(eds.)"); both are indexed for
                // query_by and merged into the creator_ss facet above. volume/issue/
                // pages/doi are shown only, never searched/faceted.
                'display_fields' => [
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'author_ss'  => ['property' => 'bibo:authorList', 'type' => 'string[]', 'facet' => false],
                    'editor_ss'  => ['property' => 'bibo:editorList', 'type' => 'string[]', 'facet' => false],
                    'volume_s'   => ['property' => 'bibo:volume',     'type' => 'string', 'facet' => false, 'index' => false],
                    'issue_s'    => ['property' => 'bibo:issue',      'type' => 'string', 'facet' => false, 'index' => false],
                    'pages_s'    => ['property' => null,              'type' => 'string', 'facet' => false, 'index' => false],
                    'doi_s'      => ['property' => null,              'type' => 'string', 'facet' => false, 'index' => false],
                    'fulltext_url_s' => ['property' => null,          'type' => 'string', 'facet' => false, 'index' => false],
                    // Searchable extracted text, never returned in result
                    // documents. A centred highlight still identifies matches.
                    'fulltext'   => ['property' => 'bibo:content',     'type' => 'string', 'facet' => false, 'search_only' => true],
                ],

                // Properties read beyond the facet/display/date props: the abstract,
                // the page-family the mapper recombines, and the DOI URI value.
                'read_properties' => [
                    'bibo:abstract',
                    'bibo:pages', 'bibo:pageStart', 'bibo:pageEnd', 'bibo:numPages',
                    'bibo:doi',
                ],
            ],

            // Podcasts — resource template 21, item set 39095. The cluster's podcast
            // episodes, hand-curated in Omeka (NOT from the MongoDB2OmekaS pipeline),
            // so they get their own corpus rather than being folded into publications
            // (their fields differ: marcrel:hst/spk contributors, dcterms:abstract,
            // a series link, an episode number, a transcript). Each episode belongs to
            // a podcast SERIES (dcterms:isPartOf → a series authority item that carries
            // the series logo as its image); that logo is used as the episode's card
            // thumbnail, resolved by hopping through dcterms:isPartOf (the episode's
            // own media is the audio file) — see thumbnail_property + Reindexer.
            // Findable by title, abstract, transcript (the eventual full-text payoff),
            // and the people in each episode. Sorts by episode number (default) or date.
            'research_podcasts' => [
                'label'       => 'Podcasts', // @translate
                'placeholder' => 'Search podcasts…', // @translate
                'collection'  => 'dre_podcasts_current',
                'kind'        => 'podcast',
                'template_id' => 21,
                'item_set_id' => 39095,
                'query_by'    => 'title,abstract,transcript,host_ss,guest_ss',
                // A single publication date → newest/oldest sorts. No year slider:
                // the corpus is small and naturally ordered by episode number.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:date', 'label' => 'Year', 'facet' => false],

                // Series logo as the episode thumbnail: hop dcterms:isPartOf → the
                // series item and use ITS first thumbnailed media (the episode's own
                // media is the audio file). See OmekaSourceRepository::loadThumbnailsVia().
                'thumbnail_property' => 'dcterms:isPartOf',

                // Default to episode order (newest episode first); a date sort is also
                // offered. `sort_fields` is the generic "extra numeric sort" mechanism
                // (a sortable int32 field + a label) — see SearchProfile::sortFields().
                'default_sort' => 'episode',
                'sort_fields'  => [
                    'episode' => ['field' => 'episode', 'dir' => 'desc', 'label' => 'Episode number'], // @translate
                ],

                'facets' => [
                    // One episode → one series (single-valued). Two series so
                    // far; the facet grows with the corpus.
                    'series_s'    => ['property' => 'dcterms:isPartOf', 'label' => 'Series',   'array' => false],
                    // Derived union of hosts (marcrel:hst) + guests (marcrel:spk); the
                    // card still labels each person by their role. property = null.
                    'people_ss'   => ['property' => null,               'label' => 'People',   'array' => true, 'derived' => true],
                    'language_ss' => ['property' => 'dcterms:language',  'label' => 'Language', 'array' => true],
                ],

                // Display / search fields. host_ss/guest_ss are searchable (query_by)
                // and carry parallel *_ids so the card links each person to their page;
                // episode is the sortable episode number; url_s the external "Listen"
                // link; date_s the display date; series_id links the series; transcript
                // is the (currently sparse) full-text search payload.
                'display_fields' => [
                    'episode'        => ['property' => 'bibo:number',  'type' => 'int32',    'facet' => false, 'sort' => true],
                    'host_ss'        => ['property' => 'marcrel:hst',  'type' => 'string[]', 'facet' => false],
                    'host_ids'       => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'guest_ss'       => ['property' => 'marcrel:spk',  'type' => 'string[]', 'facet' => false],
                    'guest_ids'      => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    // Sound engineer (marcrel:sde) — an optional credit line on the
                    // card; display-only (not searched), with parallel person ids.
                    'engineer_ss'    => ['property' => 'marcrel:sde',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'engineer_ids'   => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'series_id'      => ['property' => null,           'type' => 'string',   'facet' => false, 'index' => false],
                    'url_s'          => ['property' => 'fabio:hasURL', 'type' => 'string',   'facet' => false, 'index' => false],
                    'date_s'         => ['property' => null,           'type' => 'string',   'facet' => false, 'index' => false],
                    // Whether the episode has a transcript — drives a "Transcript"
                    // badge on the card (the full text itself is search_only below,
                    // so the card can flag availability without shipping the text).
                    'has_transcript' => ['property' => null,           'type' => 'bool',     'facet' => false, 'index' => false],
                    // Transcript full text — indexed for query_by, but `search_only`:
                    // excluded from result payloads (a transcript can be huge), so
                    // it's never shipped to the client. Matches still surface as a
                    // highlighted snippet, which Typesense returns even for fields in
                    // exclude_fields (see QueryBuilder::search()).
                    'transcript'     => ['property' => 'bibo:content', 'type' => 'string',   'facet' => false, 'search_only' => true],
                ],

                // The abstract (dcterms:abstract) isn't a facet/display property, so
                // declare it for the reindexer to SELECT.
                'read_properties' => ['dcterms:abstract'],
            ],

            // YouTube videos — resource template 22, item set 39192. The cluster's
            // recorded talks, interviews, panels and screenings published on YouTube.
            // Structurally a near-twin of the podcasts corpus (see VideoMapper): each
            // video belongs to a YouTube PLAYLIST (dcterms:isPartOf → a playlist item,
            // alt-labelled "YouTube playlist"), credits SPEAKERS (marcrel:spk → Person
            // items — sparse today but growing), a language, and links out to YouTube
            // (fabio:hasURL). The bibo:content TRANSCRIPT is the full-text search payoff
            // (already populated). Unlike podcasts (whose own media is the audio file),
            // a video's own first media is its poster-frame thumbnail, so the card uses
            // the item's own thumbnail — no thumbnail_property hop. Findable by title,
            // abstract, transcript and speaker; a Year slider + newest/oldest sort.
            'research_videos' => [
                'label'       => 'YouTube videos', // @translate
                'placeholder' => 'Search YouTube videos…', // @translate
                'collection'  => 'dre_videos_current',
                'kind'        => 'video',
                'template_id' => 22,
                'item_set_id' => 39192,
                'query_by'    => 'title,abstract,transcript,speaker_ss',
                // A single publication date → newest/oldest sorts + a year slider.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:date', 'label' => 'Year', 'facet' => true],
                'default_sort' => 'newest',

                'facets' => [
                    // A video's playlists, from the linked playlist titles (e.g.
                    // "Cinema Africa 2024/25"). A list: some videos are in two
                    // or three. The name keeps its `_s` so saved blocks, locked
                    // filters and ?f.playlist_s= links made before still work.
                    'playlist_s'  => ['property' => 'dcterms:isPartOf', 'label' => 'Playlist', 'array' => true],
                    // Speakers (marcrel:spk). Searchable (query_by) and carrying
                    // parallel *_ids so the card links each person — see VideoMapper.
                    'speaker_ss'  => ['property' => 'marcrel:spk',     'label' => 'Speaker',  'array' => true],
                    'language_ss' => ['property' => 'dcterms:language', 'label' => 'Language', 'array' => true],
                ],

                // Display / search fields. speaker_ids parallels speaker_ss and
                // playlist_ids playlist_s, linking each chip; url_s the external "Watch" link; date_s the
                // display date; has_transcript flags the badge; transcript is the
                // (already populated) full-text search payload, search_only so it's
                // never shipped to the card.
                'display_fields' => [
                    'speaker_ids'    => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'playlist_ids'   => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'url_s'          => ['property' => 'fabio:hasURL', 'type' => 'string',   'facet' => false, 'index' => false],
                    'date_s'         => ['property' => null,           'type' => 'string',   'facet' => false, 'index' => false],
                    'has_transcript' => ['property' => null,           'type' => 'bool',     'facet' => false, 'index' => false],
                    'transcript'     => ['property' => 'bibo:content', 'type' => 'string',   'facet' => false, 'search_only' => true],
                ],

                // The abstract (dcterms:abstract) isn't a facet/display property, so
                // declare it for the reindexer to SELECT.
                'read_properties' => ['dcterms:abstract'],
            ],

            // Cluster Chronicles — resource template 34, item set 50105. The works
            // of the cluster's writers in residence, one item per work: essays,
            // poems, photographs and drawings, events and a video, each
            // dcterms:isPartOf the series item 50106. Hand-curated in Omeka. There
            // is no type property, so `class_types` labels the resource class as
            // the Type facet (see ChronicleMapper). A work credits people in
            // several roles, each kept with its person ids for the card and all
            // folded into the People facet with the people a photograph depicts.
            // bibo:content is the full text, often French and English in one
            // value with no language tag, so it is searched with the default
            // tokeniser; search_only, like the transcripts. The abstract is
            // AI-written (a dre:generatedBy annotation on the value).
            'research_chronicles' => [
                'label'       => 'Cluster Chronicles', // @translate
                'placeholder' => 'Search the Cluster Chronicles…', // @translate
                'collection'  => 'dre_chronicles_current',
                'kind'        => 'chronicle',
                'template_id' => 34,
                'item_set_id' => 50105,
                'query_by'    => 'title,alternative_s,people_ss,abstract,subject_ss,place_ss,content',
                // dcterms:date holds a year, a year and month, or a day.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:date', 'label' => 'Year', 'facet' => true],
                'default_sort' => 'newest',

                'class_types' => [
                    'fabio:Essay'              => 'Essay',
                    'fabio:Poem'               => 'Poem',
                    'fabio:StillImage'         => 'Image',
                    'bibo:Event'               => 'Event',
                    'bibo:AudioVisualDocument' => 'Video',
                ],

                'facets' => [
                    'type_s'      => ['property' => null,              'label' => 'Type',     'array' => false, 'derived' => true],
                    // Every person credited, in any role, and the people depicted.
                    'people_ss'   => ['property' => null,              'label' => 'People',   'array' => true,  'derived' => true],
                    // Linked subjects and places mixed with literals: the label
                    // either way (ValueBag::labels()).
                    'subject_ss'  => ['property' => 'dcterms:subject',  'label' => 'Subject',  'array' => true],
                    'place_ss'    => ['property' => 'dcterms:spatial',  'label' => 'Place',    'array' => true],
                    'language_ss' => ['property' => 'dcterms:language', 'label' => 'Language', 'array' => true],
                ],

                // The people by role (display only: people_ss is what is
                // searched), each with parallel person ids; the translated title;
                // the number in the writer's sequence; the work on the cluster's
                // website; the full text (search_only) and its flag.
                'display_fields' => [
                    'alternative_s'    => ['property' => 'dcterms:alternative', 'type' => 'string', 'facet' => false],
                    'author_ss'        => ['property' => 'marcrel:aut',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'author_ids'       => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'photographer_ss'  => ['property' => 'marcrel:pht',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'photographer_ids' => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'artist_ss'        => ['property' => 'marcrel:art',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'artist_ids'       => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'translator_ss'    => ['property' => 'marcrel:trl',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'translator_ids'   => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'speaker_ss'       => ['property' => 'marcrel:spk',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'speaker_ids'      => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'moderator_ss'     => ['property' => 'marcrel:mod',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'moderator_ids'    => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'curator_ss'       => ['property' => 'marcrel:cur',  'type' => 'string[]', 'facet' => false, 'index' => false],
                    'curator_ids'      => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'depicted_ss'      => ['property' => 'foaf:depicts', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'depicted_ids'     => ['property' => null,           'type' => 'string[]', 'facet' => false, 'index' => false],
                    'number'           => ['property' => 'bibo:number',  'type' => 'int32',    'facet' => false, 'index' => false],
                    'url_s'            => ['property' => 'fabio:hasURL', 'type' => 'string',   'facet' => false, 'index' => false],
                    'date_s'           => ['property' => null,           'type' => 'string',   'facet' => false, 'index' => false],
                    'has_content'      => ['property' => null,           'type' => 'bool',     'facet' => false, 'index' => false],
                    'content'          => ['property' => 'bibo:content', 'type' => 'string',   'facet' => false, 'search_only' => true],
                ],

                'read_properties' => ['dcterms:abstract'],
            ],

            // People — resource template 4, item set 18. A person record carries
            // only a name + affiliation (dcterms:isPartOf → linked Institution);
            // everything else lives in the *reverse* direction. `person_links`
            // tells the reindexer how to count the records that reference each
            // person (research items, publications) and which relationships to
            // surface as roles. No date — the corpus sorts by name.
            'research_people' => [
                'label'       => 'People', // @translate
                'collection'  => 'dre_people_current',
                'kind'        => 'person',
                'template_id' => 4,
                'item_set_id' => 18,
                'query_by'    => 'title,alternative_ss,affiliation_ss,roles_ss',
                'date'        => ['mode' => 'none'],

                'facets' => [
                    'affiliation_ss' => ['property' => 'dcterms:isPartOf', 'label' => 'Affiliation', 'array' => true],
                    // Derived from the reverse relationships below.
                    'roles_ss'       => ['property' => null, 'label' => 'Role', 'array' => true, 'derived' => true],
                ],

                // Card figures — association counts (mapper-emitted, sortable).
                'display_fields' => [
                    // Name variants, acronyms and translations (dcterms:alternative):
                    // searchable, so "CNRST" finds the institute it stands for.
                    'alternative_ss' => ['property' => 'dcterms:alternative', 'type' => 'string[]', 'facet' => false],
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'item_count'        => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'publication_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                // Reverse links: how many records reference each person, and the
                // roles they earn. Counts = DISTINCT public records of that corpus
                // referencing the person (any property). Roles = presence of a
                // reference via the given properties: a fixed label per rule, or —
                // with `per_property` — one label per distinct property the person
                // is referenced by, taken from that property's template alternate
                // label. Public only. (The same generic mechanism powers the
                // organisations corpus.)
                'reverse_links' => [
                    'counts' => [
                        'item_count'        => ['from_template' => 10],
                        'publication_count' => ['from_item_set' => 29918],
                    ],
                    'roles' => [
                        ['label' => 'Principal investigator', 'from_template' => 5,     'properties' => ['dcterms:creator']],
                        ['label' => 'Project member',         'from_template' => 5,     'properties' => ['foaf:member']],
                        ['label' => 'Author',                 'from_item_set' => 29918, 'properties' => ['bibo:authorList']],
                        ['label' => 'Editor',                 'from_item_set' => 29918, 'properties' => ['bibo:editorList']],
                        // Every specific contributor role a person holds on a research
                        // item, as its own facet value — one per marcrel:* relator in
                        // use (Author, Photographer, Interviewee, Translator, Collector,
                        // …), labelled by that role's template-10 alternate label. This
                        // `per_property` rule expands the whole marcrel vocabulary in a
                        // single query, replacing the former catch-all "Research
                        // contributor" bucket that hid which role each person played.
                        ['per_property' => true, 'from_template' => 10, 'vocabulary' => 'marcrel'],
                        // The corpora beyond research items and publications, so a
                        // person who appears only there (a podcast guest, a section
                        // spokesperson, a writer in residence) has a role to find
                        // them by. Chronicles' roles are per relator, as above.
                        ['label' => 'Section principal investigator', 'from_template' => 7, 'properties' => ['dcterms:creator']],
                        ['label' => 'Section spokesperson', 'from_template' => 7,  'properties' => ['marcrel:spk']],
                        ['label' => 'Section member',       'from_template' => 7,  'properties' => ['foaf:member']],
                        ['label' => 'Podcast host',         'from_template' => 21, 'properties' => ['marcrel:hst', 'marcrel:sht']],
                        ['label' => 'Podcast guest',        'from_template' => 21, 'properties' => ['marcrel:spk']],
                        ['label' => 'Video speaker',        'from_template' => 22, 'properties' => ['marcrel:spk']],
                        ['per_property' => true, 'from_template' => 34, 'vocabulary' => 'marcrel'],
                    ],
                ],
            ],

            // Research sections — resource template 7, item set 17 (the cluster's
            // 13 thematic sections incl. the synthetic "External"). A section names
            // its leaders + members and an abstract; the project count is the
            // reverse count of projects (template 5) linking via dcterms:isPartOf
            // (the same `item_link` mechanism the projects corpus uses). Phase is
            // *not* stored — it's derived from which leadership property is present
            // (PIs = Phase 1, spokesperson = Phase 2; External has neither).
            'research_sections' => [
                'label'       => 'Research sections', // @translate
                'collection'  => 'dre_sections_current',
                'kind'        => 'section',
                'template_id' => 7,
                'item_set_id' => 17,
                'query_by'    => 'title,abstract,pi_ss,spokesperson_ss,people_ss',
                'date'        => ['mode' => 'none'],

                'facets' => [
                    // Derived (mapper-built): "Phase 1" (has PIs) / "Phase 2" (has
                    // spokesperson); External has neither, so no phase value.
                    'phase_s'   => ['property' => null, 'label' => 'Phase', 'array' => false, 'derived' => true],
                    // Derived union of PIs + spokesperson + members.
                    'people_ss' => ['property' => null, 'label' => 'Associated persons', 'array' => true, 'derived' => true],
                ],

                // Leaders (linked person titles) + the two card figures. member_count
                // is counted from foaf:member; project_count comes from item_link.
                'display_fields' => [
                    'pi_ss'           => ['property' => 'dcterms:creator', 'type' => 'string[]', 'facet' => false],
                    'spokesperson_ss' => ['property' => 'marcrel:spk',    'type' => 'string[]', 'facet' => false],
                    'member_count'    => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'project_count'   => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                'read_properties' => ['dcterms:abstract', 'foaf:member', 'dcterms:creator', 'marcrel:spk'],

                // project_count: count public projects (template 5) that link to
                // each section via dcterms:isPartOf.
                'item_link' => [
                    'from_template' => 5,
                    'property'      => 'dcterms:isPartOf',
                ],
            ],

            // Organisations — resource template 2 (foaf:Organization), item set 110.
            // This single corpus holds BOTH institutions and groups (bands, choirs,
            // archives, …): the pipeline stores them as the same Organisation item
            // and tells them apart with dcterms:type ("Institution" / "Group"), so
            // the Type facet splits the corpus. An organisation record itself carries
            // only a name + type; everything else is in the *reverse* direction, so —
            // exactly like the people corpus — `reverse_links` counts the records that
            // reference each organisation (projects it funds, research items crediting
            // it, people affiliated with it) and derives the roles it plays. No date —
            // the corpus sorts by name.
            'research_organisations' => [
                'label'       => 'Organisations', // @translate
                'collection'  => 'dre_organisations_current',
                'kind'        => 'organisation',
                'template_id' => 2,
                'item_set_id' => 110,
                'query_by'    => 'title,alternative_ss',
                'date'        => ['mode' => 'none'],

                'facets' => [
                    // Institution vs Group, straight from dcterms:type (linked
                    // type item → its title). Single-valued.
                    'type_s'   => ['property' => 'dcterms:type', 'label' => 'Type', 'array' => false],
                    // Derived from the reverse relationships below — how the
                    // organisation participates in the research data.
                    'roles_ss' => ['property' => null, 'label' => 'Role', 'array' => true, 'derived' => true],
                ],

                // Card figures — association counts (mapper-emitted, sortable). The
                // card shows only the non-zero ones, so groups read as "N research
                // items" while institutions read as "N projects · N people".
                'display_fields' => [
                    // Name variants, acronyms and translations (dcterms:alternative):
                    // searchable, so "CNRST" finds the institute it stands for.
                    'alternative_ss' => ['property' => 'dcterms:alternative', 'type' => 'string[]', 'facet' => false],
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'project_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'item_count'    => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'people_count'  => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                // Reverse links (the same mechanism as the people corpus). Counts =
                // DISTINCT public records referencing the organisation via the rule;
                // roles = presence of any such reference. Public only.
                'reverse_links' => [
                    'counts' => [
                        // Projects funded by this institution (frapo:isFundedBy).
                        'project_count' => ['from_template' => 5,  'properties' => ['frapo:isFundedBy']],
                        // Research items crediting this organisation in a role
                        // (marcrel:*) — the "contributed items" figure groups have.
                        // Not any link: an item names an organisation as its
                        // subject (dcterms:subject), funder or current location
                        // (dcterms:provenance) without the organisation having
                        // contributed to it.
                        'item_count'    => ['from_template' => 10, 'vocabulary' => 'marcrel'],
                        // People who name this organisation as their affiliation.
                        'people_count'  => ['from_template' => 4,  'properties' => ['dcterms:isPartOf']],
                    ],
                    'roles' => [
                        ['label' => 'Funder',           'from_template' => 5,  'properties' => ['frapo:isFundedBy']],
                        ['label' => 'Contributor',      'from_template' => 10, 'vocabulary' => 'marcrel'],
                        ['label' => 'Host institution', 'from_template' => 4,  'properties' => ['dcterms:isPartOf']],
                    ],
                ],
            ],

            // ── Authority-term corpora ──────────────────────────────────────────
            // Genres, languages, locations, and subjects & tags. Each indexes one
            // curated authority item set and — exactly like the people and
            // organisations corpora — derives its substance from the *reverse*
            // direction: how many public records reference each term. They share
            // the generic `term` kind (TermMapper + TermCard): a name, an optional
            // Type facet straight from the term's own dcterms:type, and reverse-link
            // association counts. Scoped by item set alone (template_id null), since
            // the authority set is the definitive grouping. No date — sort by name.
            // The linking properties below are the same ones the working
            // research-items / publications facets already use, so the reverse counts
            // line up with those corpora.

            // Genres — item set 21. A research item links to a genre via
            // dcterms:format (the same property as the digitisation method, but
            // genres live in set 21, not the technical set 7438). One reverse count:
            // the public research items in each genre. No sub-type → no facets.
            'research_genres' => [
                'label'       => 'Genres', // @translate
                'placeholder' => 'Search genres…', // @translate
                'collection'  => 'dre_genres_current',
                'kind'        => 'term',
                'template_id' => null,
                'item_set_id' => 21,
                'query_by'    => 'title',
                'date'        => ['mode' => 'none'],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'item_count',
                    'label' => 'Most research items', // @translate
                ],

                'facets' => [],

                'display_fields' => [
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'item_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                'reverse_links' => [
                    'counts' => [
                        'item_count' => ['from_template' => 10, 'properties' => ['dcterms:format']],
                    ],
                ],
            ],

            // Languages — item set 19. Research items, publications and Cluster
            // Chronicles (template 34) link to a language via dcterms:language,
            // so three reverse counts. No sub-type → no facets.
            'research_languages' => [
                'label'       => 'Languages', // @translate
                'placeholder' => 'Search languages…', // @translate
                'collection'  => 'dre_languages_current',
                'kind'        => 'term',
                'template_id' => null,
                'item_set_id' => 19,
                'query_by'    => 'title',
                'date'        => ['mode' => 'none'],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'item_count',
                    'label' => 'Most research items', // @translate
                ],

                'facets' => [],

                'display_fields' => [
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'item_count'        => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'publication_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'chronicle_count'   => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                'reverse_links' => [
                    'counts' => [
                        'item_count'        => ['from_template' => 10,    'properties' => ['dcterms:language']],
                        'publication_count' => ['from_item_set' => 29918, 'properties' => ['dcterms:language']],
                        'chronicle_count'   => ['from_template' => 34,    'properties' => ['dcterms:language']],
                    ],
                ],
            ],

            // Locations — item set 1851. Two facets: the place's own dcterms:type
            // (Country vs geographic location / city), and a derived Relationship
            // facet for HOW records reference the place — Place of origin
            // (dcterms:spatial, from location.origin) vs Current location
            // (dcterms:provenance, from location.current). item_count counts the
            // research items referencing the place either way. Unlike the
            // research-items Country facet, this corpus does NOT roll cities up to
            // their country — each place term shows its own direct mention count, so
            // both "Nigeria" and "Lagos" are findable. dcterms:provenance also
            // targets repository institutions; the geocoded ones (template 2 with
            // geo:lat/geo:long) are folded in via extra_sources below, surfacing as
            // a new Type "Institution" with a "Current location" relationship.
            'research_locations' => [
                'label'       => 'Locations', // @translate
                'placeholder' => 'Search locations…', // @translate
                'collection'  => 'dre_locations_current',
                'kind'        => 'term',
                'template_id' => null,
                'item_set_id' => 1851,
                'query_by'    => 'title,alternative_ss',
                'date'        => ['mode' => 'none'],

                // Fold geocoded organisations (template 2, set 110) into this
                // corpus alongside the place authority: the repository institutions
                // used as a research item's Current Location (dcterms:provenance)
                // that now carry geo:lat/geo:long. require_property keeps it to the
                // geocoded ones; their own dcterms:type ("Institution") flows into
                // the Type facet, and the dcterms:provenance reverse-link below
                // gives each its held-items count + "Current location" role.
                'extra_sources' => [
                    [
                        'template_id'      => 2,
                        'item_set_id'      => 110,
                        'require_property' => 'geo:lat',
                    ],
                ],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'item_count',
                    'label' => 'Most research items', // @translate
                ],

                'facets' => [
                    'type_s'   => ['property' => 'dcterms:type', 'label' => 'Type', 'array' => false],
                    // Derived from the reverse relationships below.
                    'roles_ss' => ['property' => null, 'label' => 'Relationship', 'array' => true, 'derived' => true],
                ],

                'display_fields' => [
                    // Name variants, acronyms and translations (dcterms:alternative):
                    // searchable, so "CNRST" finds the institute it stands for.
                    'alternative_ss' => ['property' => 'dcterms:alternative', 'type' => 'string[]', 'facet' => false],
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'item_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'chronicle_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    // Typesense geopoints use [lat, lng]. Both fields are
                    // mapper-derived from geo:lat / geo:long and optional.
                    'geo'        => ['property' => null, 'type' => 'geopoint', 'facet' => false],
                    'has_coords' => ['property' => null, 'type' => 'bool', 'facet' => true],
                ],

                'read_properties' => ['geo:lat', 'geo:long'],

                'reverse_links' => [
                    'counts' => [
                        // Research items referencing the place as origin OR current
                        // location (deduped — an item counted once even if both).
                        'item_count' => ['from_template' => 10, 'properties' => ['dcterms:spatial', 'dcterms:provenance']],
                        // Cluster Chronicles (template 34) set in the place. Their
                        // literal places cannot be counted.
                        'chronicle_count' => ['from_template' => 34, 'properties' => ['dcterms:spatial']],
                    ],
                    'roles' => [
                        ['label' => 'Place of origin',  'from_template' => 10, 'properties' => ['dcterms:spatial']],
                        ['label' => 'Current location', 'from_template' => 10, 'properties' => ['dcterms:provenance']],
                    ],
                ],
            ],

            // Subjects & tags — item set 1852, the same set the research-items
            // Subject / Tag facets read. A term's own dcterms:type (LCSH heading vs
            // tag) drives the Type facet, so this one corpus covers both. Research
            // items, publications and Cluster Chronicles (template 34) all
            // reference them via dcterms:subject; three reverse counts. Chronicle
            // subjects that are literals rather than links cannot be counted.
            //
            // dcterms:subject also links people (set 18), organisations (110) and
            // places (1851) — Wilhelmine von Bayreuth, the Royal African Company,
            // Zimbabwe. Those named as a subject by a public research item,
            // publication or chronicle are folded in (`require_linked_by`, the same links the
            // counts read, so none has a zero count) and typed by class: Person,
            // Organisation, Place. They stay out of the home banner's
            // Subjects & tags figure (`corpus_count`), being counted as people,
            // organisations and places already.
            'research_subjects' => [
                'label'       => 'Subjects & tags', // @translate
                'placeholder' => 'Search subjects & tags…', // @translate
                'collection'  => 'dre_subjects_current',
                'kind'        => 'term',
                'template_id' => null,
                'item_set_id' => 1852,
                'extra_sources' => array_map(
                    static fn(int $set): array => [
                        'item_set_id'       => $set,
                        'require_linked_by' => [
                            ['properties' => ['dcterms:subject'], 'from_template' => 10],
                            ['properties' => ['dcterms:subject'], 'from_item_set' => 29918],
                            ['properties' => ['dcterms:subject'], 'from_template' => 34],
                        ],
                        'corpus_count'      => false,
                    ],
                    [18, 110, 1851],
                ),
                // Subjects and tags (fabio:AuthorityFile) keep their dcterms:type.
                'class_types' => [
                    'foaf:Person'       => 'Person',
                    'foaf:Organization' => 'Organisation',
                    'dcterms:Location'  => 'Place',
                ],
                'query_by'    => 'title,alternative_ss',
                'date'        => ['mode' => 'none'],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'item_count',
                    'label' => 'Most research items', // @translate
                ],

                'facets' => [
                    'type_s' => ['property' => 'dcterms:type', 'label' => 'Type', 'array' => false],
                ],

                'display_fields' => [
                    // Name variants, acronyms and translations (dcterms:alternative):
                    // searchable, so "CNRST" finds the institute it stands for.
                    'alternative_ss' => ['property' => 'dcterms:alternative', 'type' => 'string[]', 'facet' => false],
                    // Reconciled identifiers (ORCID, Wikidata, GND, LCSH): the URIs only, shown as marked links.
                    'same_as_ss' => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'item_count'        => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'publication_count' => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                    'chronicle_count'   => ['property' => null, 'type' => 'int32', 'facet' => false, 'sort' => true],
                ],

                'reverse_links' => [
                    'counts' => [
                        'item_count'        => ['from_template' => 10,    'properties' => ['dcterms:subject']],
                        'publication_count' => ['from_item_set' => 29918, 'properties' => ['dcterms:subject']],
                        'chronicle_count'   => ['from_template' => 34,    'properties' => ['dcterms:subject']],
                    ],
                ],
            ],

            // ── The ICDL site (/s/icdl) ─────────────────────────────────────
            // The ICDL bibliography, a separate site on the AMIRA instance
            // (MongoDB2OmekaS issue 50): about 3,000 records copied from the
            // University Library's Omeka, in their own item sets and one
            // resource template, assigned to the icdl site only. Creators and
            // subjects are plain strings, not AMIRA authorities.
            //
            // `sites => ['icdl']` keeps these corpora on the ICDL site's
            // federated surfaces (header bar, results page, merged stream)
            // and off AMIRA's (ProfileRegistry::forSite()); they are never in
            // the home banner's counts (CorpusCounts names AMIRA's corpora).
            //
            // Scoped by the two item sets the import created (51693, 51694);
            // the people and subject indexes take the bibliography's scope.

            // ICDL bibliography — every record of "ICDL Bibliographic
            // Database". Replaces the old site's faceted browse ("ICDL
            // Bibliographic Collection"): type (the resource class), author,
            // subject, language and year.
            'icdl_bibliography' => [
                'label'       => 'ICDL bibliography', // @translate
                'placeholder' => 'Search the ICDL bibliography…', // @translate
                'collection'  => 'icdl_bibliography_current',
                'kind'        => 'publication',
                'sites'       => ['icdl'],
                'template_id' => null,
                'item_set_id' => 51693, // ICDL Bibliographic Database
                'query_by'    => 'title,abstract,author_ss,editor_ss,keyword_ss,container_ss,publisher_ss',
                // dcterms:date is a literal ("2019", "2019-05"): its first year.
                'date'        => ['mode' => 'single', 'property' => 'dcterms:date', 'label' => 'Year', 'facet' => true],
                'default_sort' => 'relevance',
                // The ICDL records keep their abstract on dcterms:abstract.
                'abstract_properties' => ['dcterms:abstract'],

                // The records carry no dcterms:type: the class is the type.
                'class_types' => [
                    'bibo:AcademicArticle'     => 'Academic article',
                    'bibo:Article'             => 'Article',
                    'bibo:Book'                => 'Book',
                    'bibo:BookSection'         => 'Book section',
                    'bibo:Webpage'             => 'Web page',
                    'bibo:Document'            => 'Document',
                    'bibo:AudioVisualDocument' => 'Audio-visual document',
                    'bibo:Report'              => 'Report',
                    'bibo:Thesis'              => 'Thesis',
                    'bibo:Interview'           => 'Interview',
                    'dctype:Event'             => 'Event',
                    'fabio:Work'               => 'Work',
                ],

                'facets' => [
                    'type_s'       => ['property' => null,               'label' => 'Type',     'array' => false, 'derived' => true],
                    // Authors ∪ editors (PublicationMapper), as on Publications;
                    // icdl_people's hits filter on it.
                    'creator_ss'   => ['property' => null,               'label' => 'Author / Editor','array' => true,  'derived' => true],
                    // icdl_subjects' hits filter on it.
                    'keyword_ss'   => ['property' => 'dcterms:subject',  'label' => 'Subject',  'array' => true],
                    'language_ss'  => ['property' => 'dcterms:language', 'label' => 'Language', 'array' => true],
                ],

                // The Wikidata reconciliation writes names, venues, publishers
                // and languages as URI values labelled with the record's text:
                // the fields below read the label, as they read a literal.
                'display_fields' => [
                    // The work's Wikidata item (a public URI value; the record's
                    // own `icdl:<id>` is a private literal, never read), shown
                    // as the card's marked Wikidata link.
                    'same_as_ss'   => ['property' => 'dcterms:identifier', 'type' => 'string[]', 'facet' => false, 'index' => false],
                    'author_ss'    => ['property' => 'dcterms:creator',  'type' => 'string[]', 'facet' => false],
                    'editor_ss'    => ['property' => 'bibo:editor',      'type' => 'string[]', 'facet' => false],
                    'container_ss' => ['property' => 'dcterms:isPartOf', 'type' => 'string[]', 'facet' => false],
                    'publisher_ss' => ['property' => 'dcterms:publisher', 'type' => 'string[]', 'facet' => false],
                    'volume_s'     => ['property' => 'bibo:volume',      'type' => 'string', 'facet' => false, 'index' => false],
                    'issue_s'      => ['property' => 'bibo:issue',       'type' => 'string', 'facet' => false, 'index' => false],
                    'pages_s'      => ['property' => null,               'type' => 'string', 'facet' => false, 'index' => false],
                    'doi_s'        => ['property' => null,               'type' => 'string', 'facet' => false, 'index' => false],
                ],

                'read_properties' => [
                    'dcterms:abstract',
                    'bibo:pages', 'bibo:pageStart', 'bibo:pageEnd', 'bibo:numPages',
                    'bibo:doi',
                ],
            ],

            // GDO roundtables and symposia — "GDO Roundtables and Symposia",
            // the Gender and Diversity Office's events. Replaces the old
            // faceted browse of the same name: class, creator, contributor,
            // newest first.
            'icdl_gdo_events' => [
                'label'       => 'GDO roundtables and symposia', // @translate
                'placeholder' => 'Search GDO roundtables and symposia…', // @translate
                'collection'  => 'icdl_gdo_events_current',
                'kind'        => 'publication',
                'sites'       => ['icdl'],
                'template_id' => null,
                'item_set_id' => 51694, // GDO Roundtables and Symposia
                'query_by'    => 'title,abstract,author_ss,contributor_ss',
                // The events carry their date as dcterms:date (an interval);
                // the recordings and transcripts only dcterms:created. The card
                // shows the day (date_s below), not just the year.
                'date'        => [
                    'mode' => 'single', 'property' => 'dcterms:date', 'fallback_property' => 'dcterms:created',
                    'label' => 'Date', 'facet' => false,
                ],
                'default_sort' => 'newest',
                // No record has an abstract: their description stands in for it.
                'abstract_properties' => ['dcterms:abstract', 'dcterms:description'],

                'class_types' => [
                    'dctype:Event'             => 'Event',
                    'bibo:AudioVisualDocument' => 'Audio-visual document',
                    'bibo:Document'            => 'Document',
                    'bibo:Webpage'             => 'Web page',
                ],

                'facets' => [
                    'type_s'         => ['property' => null,                  'label' => 'Type',        'array' => false, 'derived' => true],
                    // The creators (author_ss below), as PublicationMapper merges them.
                    'creator_ss'     => ['property' => null,                  'label' => 'Creator',     'array' => true,  'derived' => true],
                    'contributor_ss' => ['property' => 'dcterms:contributor', 'label' => 'Contributor', 'array' => true],
                ],

                'display_fields' => [
                    'author_ss' => ['property' => 'dcterms:creator', 'type' => 'string[]', 'facet' => false],
                    // The event or creation day, ISO, from the date above.
                    'date_s'    => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
                ],

                'read_properties' => ['dcterms:abstract'],
            ],

            // ICDL creators and authors — every distinct dcterms:creator string
            // of the bibliography, with the number of records that carry it.
            // A `value` corpus (ValueCorpusSource): no name pages; a hit opens
            // the bibliography filtered on the name. Replaces the old site's
            // Creators/Authors page. Rebuilt whole: reindex it after the
            // bibliography changes.
            'icdl_people' => [
                'label'       => 'ICDL creators and authors', // @translate
                'placeholder' => 'Search creators and authors…', // @translate
                'collection'  => 'icdl_people_current',
                'kind'        => 'value',
                'sites'       => ['icdl'],
                'values_of'   => [
                    'profile'    => 'icdl_bibliography',
                    'property'   => 'dcterms:creator',
                    'properties' => ['dcterms:creator', 'bibo:editor'],
                    'facet'      => 'creator_ss',
                ],
                'query_by'    => 'title',
                'date'        => ['mode' => 'none'],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'record_count',
                    'label' => 'Most records', // @translate
                ],
                'display_fields' => [
                    'key_s'            => ['property' => null, 'type' => 'string', 'facet' => false, 'sort' => true],
                    'record_count'     => ['property' => null, 'type' => 'int32',  'facet' => false, 'sort' => true],
                    'filter_profile_s' => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
                    'filter_field_s'   => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
                ],
            ],

            // ICDL subject terms — every distinct dcterms:subject string of the
            // bibliography (about 4,000, some differing only by case or
            // spacing: each opens the records filed under it). Replaces the
            // old site's Subject terms page.
            'icdl_subjects' => [
                'label'       => 'ICDL subject terms', // @translate
                'placeholder' => 'Search subject terms…', // @translate
                'collection'  => 'icdl_subjects_current',
                'kind'        => 'value',
                'sites'       => ['icdl'],
                'values_of'   => ['profile' => 'icdl_bibliography', 'property' => 'dcterms:subject', 'facet' => 'keyword_ss'],
                'query_by'    => 'title',
                'date'        => ['mode' => 'none'],
                'default_sort' => 'count',
                'sort_count'  => [
                    'field' => 'record_count',
                    'label' => 'Most records', // @translate
                ],
                'display_fields' => [
                    'key_s'            => ['property' => null, 'type' => 'string', 'facet' => false, 'sort' => true],
                    'record_count'     => ['property' => null, 'type' => 'int32',  'facet' => false, 'sort' => true],
                    'filter_profile_s' => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
                    'filter_field_s'   => ['property' => null, 'type' => 'string', 'facet' => false, 'index' => false],
                ],
            ],
        ],
    ],
];
