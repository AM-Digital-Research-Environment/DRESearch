# Changelog

All notable changes to DRE Search are documented here. The project follows
[Semantic Versioning](https://semver.org/).

## [Unreleased]

**Upgrade:** nothing to reindex and no database change.

### Fixed

- **Suggestions also know the other names of people, institutions, places and subjects.** Typing an abbreviation or another spelling, such as "CNRST", suggested nothing, although a search for it found the record. Suggestions now match the same names a search does.

## [1.52.2] - 2026-12-28

**Upgrade:** nothing to reindex and no database change.

### Changed

- **Svelte 5.62, without its deprecated syntax.** The client no longer uses `class:`, `use:` or `{@const}`, which Svelte 5.62 warns about on every build. Nothing changes on the page.

## [1.52.1] - 2026-12-23

**Upgrade:** nothing to reindex and no database change.

### Fixed

- **In French, editors and publishers have different names.** The publications search offered "Auteur / Éditeur" for people beside "Éditeur" for publishing houses. The people are now "Responsable d’édition", as in DRE Visualizations and in the glossary the modules share.
- **The merged “All” list offers a way on when nothing matches**, as each corpus tab does: a hint to search more broadly, and a button that clears the search.
- **The focus halo's fallback values** follow DRE-theme's token table, where the halo now changes with the light and dark toggle.

## [1.52.0] - 2026-12-22

**Upgrade:** no database change. Reindex **ICDL people** and **ICDL subjects** once: changes made before this version did not reach them, and a name whose last public record was hidden may still be listed. Reindex the other corpora when convenient, to pick up primary media as thumbnails.

### Added

- **Long bylines are collapsed.** A publication or research item with more than ten names shows ten, any name the search matched, and a **Show all** button.
- **The merged “All” list says when a corpus is missing from it** because it is being updated.
- **`cut_off` in search responses** when Typesense stopped at its time limit, so `found` is a lower bound. Such an answer is no longer cached.

### Changed

- **Omeka S 4.3.0 is tested.** The module already installed on it (`^4.2.1`); CI now runs the whole PHP suite and PHPStan on 4.2.1 and 4.3.0. An upgrade from 4.2.1 with the module active keeps it active and its indexes in place. 4.3.0 no longer caches a private value as a record's title, but titles saved before it can still hold one, so the indexer keeps reading titles from public values.
- **The search shortcut is Alt + /** instead of a bare `/`, which could not be switched off and fired on speech input (WCAG 2.1.4).
- **The maintenance page is one table**, with a **Reindex** button on each corpus's row that names its site, and collection names folded away. The notice that records are hidden is readable; it was pale orange on white.
- **Thumbnails use an item's primary media** when it has one, as Omeka does, else the first.
- **A site that lists both its own corpus and the one it narrows** shows each record once in the merged list, and the two tabs have different names.
- **Rebuilding a corpus also rebuilds the value corpora read from it.**

### Fixed

- **A name could stay searchable after its last record was made private.** The ICDL people and subjects corpora were only rebuilt whole, by hand. Saving, hiding or deleting a record now updates them within seconds, and public search pauses them until it has.
- **The results page could show one corpus's results under another's tab** when switching back and forth.
- **One paused corpus made the whole results page fail.** Its tab says it is unavailable; the others work.
- **One slow search no longer turns search off for everyone.** The circuit breaker opens on a refused connection, or after three timeouts in a row.
- **A link with a filter the corpus does not have**, or an overlong query, loses that part instead of failing with “temporarily unavailable”. A failed search with filters offers to clear them, and no longer says there are no filter options.
- **Keyboard:** Escape closes the suggestions without emptying the box; focus moves to the results when a card's filter or a corpus label removes the card that was pressed; the highlighted suggestion has an outline.
- **Phones:** the Cite menu stays on screen, long words and project titles wrap inside their card, a record without an image has no empty band above its title, and iOS does not zoom into the sort menu or the search fields.
- **Highlighted words in muted text** have enough contrast.
- **Without JavaScript**, the loading placeholders are gone and the message stands alone.
- **Copy buttons say so when copying failed**; they always read “Copied”.
- **BibTeX:** an organisation with both a comma and “and” in its name is one author, and `^` and `~` are escaped. “Available at” follows the page's language.
- **The map** offers a retry when its background cannot be loaded, instead of loading for ever.
- **Records linking to an item set** follow its title and visibility, and a project's phase follows a change to its section's leaders.
- **A site's selection of corpora is saved only once its new corpus is paused**, so an outdated index is never shown in between.
- **Rate limiting** treats an IPv4 address written as IPv6 (`::ffff:…`) as the IPv4 address. Behind such a server every visitor shared one allowance.

## [1.51.1] - 2026-12-22

### Fixed

- **Search pages print as designed.** The module’s stylesheets were linked for screens only, so a printed or saved page lost the print rules and styles of the header bar and the search shell.

## [1.51.0] - 2026-12-22

**Upgrade:** nothing to reindex and no database change. If you duplicated a site that has _This site’s research items_ ticked, the copy has a corpus of its own to build: reindex it, or choose **Use the module’s default** on the copy to follow the original.

### Added

- **French interface.** `language/fr.po` and its compiled `fr.mo` translate every string of the module: corpus, facet and sort labels, the search client, the block forms and the admin pages. A site whose language is French shows them; record metadata and facet values stay as recorded. `npm run i18n` compiles the catalogue, `npm run lint:i18n` checks that it is complete, keeps its placeholders and follows French typography, and the release refuses a zip without `fr.mo`. See [Translations](docs/operations.md#translations).
- **Translated sites search what their original searches.** A site that the Internationalisation module groups with another follows that site's corpora: its header bar, results page and merged results, unless it has a selection of its own. Without that module nothing changes. See [docs/site-corpora.md](docs/site-corpora.md).

### Changed

- **The stopword set stays English.** It is one set for every site, and common French words such as _un_, _au_, _du_ and _la_ would also be taken out of English queries for the UN, the AU, Du Bois or LA.

### Fixed

- **Corpus names in the header bar's suggestions and on merged results** are in the language of the site that asks. They came in the installation's language, whatever the site's.
- **Strings that could not be translated** now can: the “Most research items” sort, short words such as “results” and “ed.”, the colon after a label, the errors of a block's locked filter and the states on the maintenance page.
- **A long sort label no longer pushes the results toolbar off a narrow screen.** The view switch moves to its own row when the two do not fit.

## [1.50.0] - 2026-12-21

**Upgrade:** no rebuild and no database change: every site keeps the corpora it searches until an administrator saves a selection for it. A site's own corpus is built by reindexing it after turning it on. An operator-configured search-only key (`TYPESENSE_SEARCH_API_KEY` or the config form) is not re-scoped: extend it to each `dre_site_<site id>_items_current` alias you enable. A minted key follows by itself.

### Added

- **Corpora per site, from the admin.** Sites → _{site}_ → DRE Search has a **Corpora on this site** form: keep the module's default, or choose the corpora the site's results page, header bar and merged stream cover. The choice is a site setting (`dre_search_corpora`), keyed by site id, so a new sub-site needs no config entry and no release; the config's `sites` stays the default for every site nobody configured. A value corpus is listed only beside its source corpus. See [docs/site-corpora.md](docs/site-corpora.md).
- **A site's own research items.** Ticking _This site’s research items_ generates the corpus `site_items_<site id>` (alias `dre_site_<site id>_items_current`): the research-item mapping, facets and template, narrowed to the items assigned to the site (`item_site.site_id`). It is paused until its first rebuild, and again whenever it is turned back on, since no write queued work for it while it was off. It never inherits the base corpus's restricted full text. `dre_search.site_corpus` sets the base, label and alias pattern (`null` turns it off).
- **Block “This site’s research items search”** (`dreSearchSiteItems`): searches the corpus of the site its page belongs to, so one block serves every sub-site; it renders nothing on a site without one, and its saved scope resolves only for that site's corpus.

### Changed

- **Item links come from Omeka's router** (`site/resource`), not `/s/{slug}/item` built by hand, so result cards, suggestions and exports follow DRE Site URLs (a site on its own host links to that host). Typesense documents already stored ids, never page URLs: nothing to reindex.
- **The header bar and the results page send their site's slug from every site** (`?site=…`). A site with no corpora of its own still answers with AMIRA's; the header bar no longer reads the profile config to decide.
- **A claiming site's merged stream** leaves out the AMIRA corpora that `federated.union_profiles` does not merge on AMIRA either (the authority-term corpora keep their tabs), when a site's selection includes them.
- **Blocks of a site-specific corpus** (the ICDL ones) also render on the sites whose selection includes that corpus.

## [1.49.0] - 2026-12-18

**Upgrade:** rebuild the ICDL corpora (`bin/dre-search reindex --site=icdl`, or **Reindex icdl corpora** in Admin → DRE Search): `icdl_bibliography`'s schema gains `same_as_ss`, and the bibliography's Wikidata reconciliation rewrote its records. No database change.

### Added

- **Wikidata links on ICDL bibliography cards.** A reconciled record's Wikidata item (its public `dcterms:identifier` URI) appears in the card's action row with the Wikidata mark, as on Publications, and travels in the JSON export. The record's private ICDL identifier is never read. Names, venues, publishers and languages reconciled as Wikidata URI values are indexed by their label, as before, so the facets, the Author / Editor filter and the creators index keep working.

## [1.48.0] - 2026-12-15

**Upgrade:** rebuild Subjects & tags, Languages and Locations (`research_subjects`, `research_languages`, `research_locations`): their schemas gain `chronicle_count`. No database change.

### Added

- **Cluster Chronicles counts on term cards (#72).** Subjects & tags, Languages and Locations count the chronicles (template 34) that link a term through `dcterms:subject`, `dcterms:language` or `dcterms:spatial`, shown as "{n} chronicles" beside the research-item and publication counts and as a third sparkline bar. A person, organisation or place named as a subject only by a chronicle is now listed in Subjects & tags. Chronicle subjects and places entered as literals rather than links cannot be counted. "Most research items" stays the only count sort.
- **Stylelint (#58).** `npm run lint:styles`, part of `npm run lint`, checks the stylesheets and every component's `<style>` with DRE-theme's bug-catching rules (unknown properties, units and selectors, invalid colours, duplicate declarations, `outline: none`).
- **Tests for the remaining boundaries (#58):** the admin maintenance POST actions, the five jobs, the reindex orchestrator and `bin/dre-search` in PHPUnit; the year slider's thumbs and the mobile filters toggle in Vitest and Playwright.

### Fixed

- **A reindex naming no corpus no longer rebuilds the first one.** `ProfileRegistry::get('')` answers the default profile, so an `IndexSearchProfile` job without a profile, or an admin POST with neither a button nor a corpus (an instance-wide button posted from a site page), rebuilt the first configured corpus. Both are now refused as an unknown search profile.
- **`bin/dre-search help` lists `--site=<slug>`**, which `reindex` has accepted since 1.47.0.

## [1.47.0] - 2026-12-11

**Upgrade:** rebuild `icdl_bibliography` and `icdl_people` (`bin/dre-search reindex --site=icdl`, or the new per-site reindex button in Admin → DRE Search) so ICDL venue/publisher fields and editors enter Typesense. No database change.

### Added

- **Per-site admin maintenance and reindexing.** Admin → DRE Search now groups status tables, popular-search moderation and reindex controls by site, with a single-click **Reindex `<site>` corpora** button (`reindex_site`) and CLI support (`bin/dre-search reindex --site=<slug>`), rebuilding record corpora before dependent `value` corpora. Each Omeka site also receives a **Sites → {site} → DRE Search** admin screen scoped strictly to that site's corpora.
- **Optional `item_site` SQL scoping (`site_id`).** A profile can pin `site_id` so indexing and incremental matching restrict results to records assigned to that Omeka site, preventing cross-site leakage when sites share resource templates.
- **Multi-property `value` corpora (`values_of.properties`).** `icdl_people` now indexes both `dcterms:creator` and `bibo:editor`, matching the `creator_ss` facet it filters on.

### Changed

- **Generic count wording on `value` cards.** `ValueCard` now displays `{n} record` / `{n} records` instead of hard-coding `publications`, making `value` corpora reusable across non-bibliographic sub-sites.
- **Batched popular-analytics reads.** `PopularAnalytics::fetchMany()` fetches page 1 of every profile's popular and zero-result collections in one `multi_search` call instead of one HTTP round trip per corpus.

### Fixed

- **ICDL venue (`container_ss`) and publisher (`publisher_ss`) indexing and card links.** `PublicationMapper` now populates `container_ss` and `publisher_ss` when declared in `display_fields`, and `FilterLink` renders plain text whenever a field is not filterable on the active corpus instead of triggering HTTP 400 `invalid_filter`.
- **Value-corpus autocomplete and export links.** Autocomplete suggestions (`SearchBar`, `SearchBox`) and exports (`.txt`, `.ris`, `.bib`) for `value` corpora (`icdl_people`, `icdl_subjects`) now link to the filtered search URL (`valueSearchUrl`) instead of broken `/item/<sha1>` 404 URLs.
- **Multi-site merged stream (`unionNames`) and cross-site guards.** A claiming site without a `federated.site_union_profiles` entry now merges its own non-value corpora instead of returning HTTP 400 `empty_union_scope`; `SearchProxy::searchAll()` rejects profiles outside the requested site; `SearchBlock::render()` renders nothing if placed on a site outside its profile's `sites` list; and `Reindexer` records `BatchImportException` counts on `value` corpora as on record corpora.

## [1.46.0] - 2026-12-11

**Upgrade:** rebuild `icdl_bibliography` and `icdl_gdo_events`. No database change.

### Added

- **A publication corpus chooses where its abstract comes from.** The new profile key `abstract_properties` lists properties to try in order; the first one that has a literal supplies the abstract. The default is `bibo:abstract`, so AMIRA's publications are unchanged. The ICDL bibliography reads `dcterms:abstract`, and its cards now show the abstract that 1,831 records carry. The GDO roundtables and symposia read `dcterms:abstract`, then `dcterms:description`: none of the 15 records has an abstract, and 14 have a description.
- **A date can fall back to a second property** (`date.fallback_property`). If the profile also declares a `date_s` display field, the card shows the full day in place of the bare year. The GDO events carry `dcterms:date` (an interval, whose start day is shown), while their recordings and transcripts carry only `dcterms:created`. Their cards now show the event or creation day, and _Newest_ sorts every record.

## [1.45.1] - 2026-12-11

**Upgrade:** rebuild the four ICDL corpora (`icdl_bibliography`, `icdl_gdo_events`, `icdl_people`, `icdl_subjects`) once the ICDL records are imported, and place their blocks on pages of the `icdl` site. No `local.config.php` entry is needed any more. No database change.

### Changed

- **The ICDL corpora are configured out of the box.** The ICDL import created its item sets on AMIRA, so `icdl_bibliography` now ships scoped by item set 51693 (_ICDL Bibliographic Database_) and `icdl_gdo_events` by 51694 (_GDO Roundtables and Symposia_); `icdl_people` and `icdl_subjects` follow the bibliography. They are no longer dormant: they index, offer blocks and answer on the `icdl` site, and still never appear on AMIRA's. The `optional` mechanism stays for profiles whose source does not exist yet.

## [1.45.0] - 2026-12-11

**Upgrade:** nothing to do for AMIRA: the new ICDL corpora ship dormant and AMIRA's search is unchanged. Once the ICDL import has created its item sets, name them in `local.config.php` (`dre_search.profiles.icdl_bibliography.item_set_id` and `icdl_gdo_events.item_set_id`), then rebuild the four ICDL corpora (in any order: each reads Omeka directly) and place their blocks on pages of the ICDL site. No database change.

### Added

- **Corpora that belong to one site.** A profile may name its sites (`sites`); a site some profile names searches only those profiles, on its federated page, in its header bar, in its tab counts and in its merged stream, and every other site searches the profiles that name none. The cross-corpus endpoints (`suggest-all`, `search-all`, `union`) take the site as `?site=`, which the page writes into their URLs. A site's merged stream is `federated.site_union_profiles[slug]` when set; `federated.union_profiles` is now limited to the corpora of the site asking.
- **Dormant profiles.** A profile marked `optional` with neither `template_id` nor `item_set_id` is left out of the registry until an operator names one; its site still counts as claimed, so that site searches nothing rather than another site's corpora.
- **The ICDL bibliography's search**, for the ICDL site only (MongoDB2OmekaS issue 50): `icdl_bibliography` (publications, with Type from the resource class, Author / Editor, Subject, Language and Year facets), `icdl_gdo_events` (the GDO roundtables and symposia: Type, Creator, Contributor, newest first), and two indexes of names, `icdl_people` and `icdl_subjects`. Four block layouts go with them.
- **The `value` kind**: a corpus of the distinct values of one property across another corpus (`values_of`), for values stored as plain strings rather than records, such as ICDL's creators and subjects. Each document holds the value, how many public records carry it and a normalised key that sorts spellings together; its card opens the source corpus filtered on the value. Built whole at each rebuild (`Indexer\ValueCorpusSource`).
- A publication profile may type its records by resource class (`class_types`), as chronicles already could.

### Security

- Guzzle, which the release zip bundles for the Typesense client, moves from 8.6.0 to 8.7.0 (and guzzlehttp/psr7 from 3.6.0 to 3.6.1), past two low-severity advisories: GHSA-q8xj-qg45-4pvq (response header lines misread as separate headers) and GHSA-fhrc-5gm6-wm85 (proxy credentials disclosed to tunnelled origins by the stream handler, which DRE Search does not use: it talks to Typesense directly, without a proxy).

## [1.44.0] - 2026-12-09

### Changed

- **The header search bar puts the best match first.** Its groups used to follow the corpora's configured order whatever they found, and a corpus with no full match filled its group with hits on a single word that Typesense kept after dropping the rest of the query: a pasted publication title came fourth, under three groups of one-word matches. The groups are now ordered by how many words their best hit matched (equal groups keep the configured order, so a short query looks as before), and when any corpus matched every word, hits that did not are left out. New `Search\SuggestionRanking`, read from Typesense's `text_match_info`; no reindex needed.
- The MapLibre CDN fallback is pinned to 6.20.0 (was 6.16.0), the version DRE Visualizations now vendors, with new Subresource Integrity hashes.

## [1.43.0] - 2026-12-07

**Upgrade:** rebuild Research projects (`research_projects`): the new `phase_ss` field needs the new schema. Then tick **Phase** in the facet list of each saved Research projects block (the research-projects page among them): saved blocks keep their own list, so the facet stays hidden until an editor adds it. No database change.

### Added

- **Research projects can be filtered by phase.** A Phase facet sorts projects into Phase 1 (AM 1.0, 2019–2025) and Phase 2 (AM 2.0, 2026–2032). Omeka stores no phase: it is the phase of the project's research sections, by the rule the Research sections corpus already uses (a section with PIs is Phase 1, one with a spokesperson Phase 2), now shared in `Indexer\SectionPhase`. Projects in the External section or in no section have no phase; a project in sections of both phases would list both. A change to a section's leaders reaches its projects at the next rebuild of the corpus, not incrementally.

### Security

- Development tooling only: the npm `overrides` pin of `minimatch` moves from 11.0.7 to 11.0.10, past GHSA-c859-jr93-m5j4 (`minimatch.escape()` output matching more or less than its input, fixed in 11.0.8) and GHSA-3924-r96c-gp9w (proto keys in the shared matcher cache, fixed in 11.0.10). minimatch reaches the tree only through eslint, typescript-eslint and Lighthouse's Sentry plugin. Nothing in the release zip changes.

## [1.42.0] - 2026-12-02

**Upgrade:** rebuild Research items (`research_items`): its Typesense schema gains `doi_s` and `url_s`. Until it is rebuilt, research-item exports cite the AMIRA page as before. No database change.

### Fixed

- **A research item held elsewhere is exported where its record page cites it.** DRE SEO cites such an item at the address its holder gives it (`fabio:hasURL`), else at its DOI, and only otherwise at its AMIRA page; the search export always cited the AMIRA page, so the same record had two citations depending on where it was cited from. Some 1,280 public research items carry a holder's address and some 1,070 a DOI. RIS, BibTeX and plain-text exports now follow the record page and keep the AMIRA page as a second link (`UR`, BibTeX `note`), and the DOI goes in its own field.
- **An export or a map is refused when Typesense stopped searching early.** A search past its time budget returns what it had found, and its `found` then counts only that, so a partial result whose hits matched its count was exported as complete or drawn as the full map. A `search_cutoff` on any page now fails the pull, which the visitor sees as "could not complete", as for any other short pull.
- **BibTeX keeps each thesis's degree.** Bachelor's, master's and doctoral theses and habilitations all exported as `@phdthesis`. A master's or bachelor's thesis is now `@mastersthesis`, a doctoral thesis or habilitation `@phdthesis`, each with `type` naming the degree as AMIRA records it; RIS keeps `THES` and adds the degree as `M3`.
- **Podcast guests and Chronicle translators are no longer exported as editors.** Translators go to BibTeX `translator` and RIS `A4`; guests, for whom neither format has a field, to a labelled note.
- **The location map frames results that arrive before it has loaded.** The camera fit ran only when the data changed after the map was ready, so a fast response left matching places off-screen on the default view.
- **One failed property lookup no longer stops later indexing in the same process.** The property resolver remembered a lookup as "no such property" before its query ran, so after one database error a long-running import skipped the dependants of every later write. It now remembers only answers it read. A failed lookup during dependency capture is also handled like a failed capture: the affected corpora are marked stale instead of the error escaping the write listener.
- **Deleting the research-item template removes the people, organisations and places it alone qualified from Subjects & tags.** Since 1.41.0 a research item naming a person as its subject brings that person into the corpus; deleting the template un-scoped the item but left the person's document, because only the items' own former scope was captured before the deletion. Item-set deletion already captured the linked records too.
- **Concurrent requests no longer discard a newly minted search key.** Two requests refused with the same old key both cleared its settings slot; the later one erased the replacement the first had prompted, which stayed on Typesense with no record to revoke it by, and a third was minted. The slot is now cleared only while it still holds the refused key, read under the minting lock.

## [1.41.2] - 2026-12-02

### Internal

- The design-token lint and its token table are re-vendored from DRE-theme. The rule set's comment stripper no longer reads a `//` comment that names a glob such as `*.svg` as the start of an unclosed block comment, which left the lint blind to the rest of such a file; the token table gains the five `--panel-*` tokens and the theme's darker masthead field borders. The lint is still clean. Development tooling only: nothing in the release zip changes.
- Development tooling only: `ws` moves to 8.23.1 (GHSA-37g9-w4hg-h9qr, memory exhaustion through unbounded automatic pong responses), which Lighthouse pulls in through `puppeteer-core`. The same lockfile refresh takes Lighthouse's Sentry packages to 11.22.0 and ESLint to 10.16.0, all within the declared ranges. Nothing in the release zip changes.

## [1.41.1] - 2026-12-01

### Changed

- **Active filters show once.** Each active filter appeared twice, as a chip under the Filters heading and again beside the result count. Only the chips beside the count remain; the Filters panel keeps its "Clear all filters" link.

## [1.41.0] - 2026-12-01

**Upgrade:** rebuild Subjects & tags (`research_subjects`). No database change; the Typesense schema is unchanged.

### Added

- **People, organisations and places named as subjects appear in Subjects & tags.** A research item or publication can name a person (Wilhelmine von Bayreuth), an organisation (the Royal African Company) or a place (Zimbabwe) as its subject, but the corpus indexed only the subject item set, so some 150 such records were missing from the page. They are now folded in while at least one public research item or publication names them, typed Person, Organisation or Place in the Type facet, with counts of the records that name them as a subject. Saved Subjects & tags blocks already show the Type facet. The home banner's Subjects & tags figure is unchanged: those records are counted as people, organisations and places.
- Profiles: an `extra_sources` entry can require that a public record links to the item (`require_linked_by`, rules shaped like `reverse_links` counts) and can stay out of the public corpus count (`corpus_count: false`); the `term` kind honours `class_types` as a type override. Saving or deleting the record that holds the last such link queues the linked item, so it leaves the corpus without a rebuild.

## [1.40.0] - 2026-12-01

### Added

- **Remove a recent search.** Each row under _Recent searches_ in the search box has a × that drops it from the list; with the keyboard, highlight it and press Delete, as in a browser's address bar. The × is pointer-only and outside the accessibility tree, since an option's children are presentational and a button there would be nested-interactive.

### Changed

- The issue number now sits a space after the volume on publication cards: "vol. 11 (1)", not "vol. 11(1)".

### Fixed

- **The filter column no longer leaves a header-sized gap above it** once the DRE theme's header slides away while scrolling down. It pins at the theme's new `--sticky-top` (DRE theme 2.56), which drops to the bare gap while the header is hidden, and follows the header back down when it returns. With an older theme it falls back to the header's default height.

## [1.39.0] - 2026-12-01

### Added

- **OpenAlex identifiers on person and publication cards.** An `openalex.org` link in a record's identifiers (authors `A…`, works `W…`, which the publication and person syncs now write) appears among the card's register links with OpenAlex's own mark, after Wikidata, GND and the Library of Congress; until now the host was unknown and the link was dropped. The mark is OpenAlex's favicon (public domain), the same path as the DRE theme's, drawn in `--ink-strong` so it survives dark mode. No reindex: `same_as_ss` already carries every identifier URI.

### Changed

- Development tooling only: the `glob` override moves from 14.0.4 to 14.0.7, past an advisory on unbounded brace expansion in `ignore` patterns (fixed in 14.0.6). Nothing in the release zip changes.

## [1.38.1] - 2026-12-01

**Upgrade:** as 1.38.0, which was tagged but not published (its release checks failed); install 1.38.1 instead.

### Fixed

- The maintenance page's popular-search section works again: 1.38.0 gave its lookup a required argument that one caller did not pass.

### Changed

- The development toolchain's `cross-spawn` moves to 7.1.2 for a command-injection advisory affecting Windows (GHSA-ghv9-86vm-4v8m); the module ships none of it.
- The Lighthouse baseline is re-measured on the CI runner: the block and federated pages load about 10% more script and stylesheet than when it was taken (Svelte 5.59, and this release's accessibility, print and data-model additions), with the same requests.

## [1.38.0] - 2026-12-01

**Upgrade:** rebuild Research items (`research_items`), Organisations (`research_organisations`), People (`research_people`), Locations (`research_locations`), Subjects (`research_subjects`), Publications (`research_publications`), YouTube videos (`research_videos`) and Cluster Chronicles (`research_chronicles`). Each gains or changes fields, so rebuild rather than wait for edits. Research items must have been rebuilt on 1.35.0 or later (for `project_id_s`), as that release required. No database change, no new table; the Typesense schemas change, which the rebuilds apply.

### Changed

- The last off-scale lengths move onto the theme's scale, which the design-token lint now checks on every logical longhand (`margin-inline-end` and the like): the gap after a card's small-caps label ("Matched in", "PI", "Leaders") is `--space-1` everywhere (it was 0.15–0.35 rem), the sort menu's chevron sits `--space-3` from the edge (0.7 rem), the record-link icon's nudge is 2 px (0.1 rem), and the year slider's track is 0.25 rem (4 px). Each moves by at most two pixels.

- Colours follow the theme's roles. Small (13 px) secondary text uses `--ink-light` instead of `--muted`, which the theme keeps for 15 px and larger; link-coloured text uses `--primary-text`, so it stays readable when an administrator changes the brand colour; resting chip and notice tints use `--primary-muted`, `--accent-muted` and `--error-bg`, which the theme calibrates per mode, with hover and pressed states mixed onto them; and every remaining tint mixes in OKLab, as the theme's do. The full-text toggle's border is the form-field border.
- The placeholders shown before search mounts shimmer as the mounted ones do, instead of pulsing, and the header bar's placeholder has the input's height and pill shape, so it no longer grows and rounds on mount.
- Counts use tabular numerals throughout, and the last raw radii and timing use the theme's tokens.

### Security

- A search request scoped to a page block (`block_id`) is refused unless the caller can see the block's page: a visitor only on a public page of a public site, an editor wherever Omeka lets them read the page. Before, any visitor could name the id of a block on a draft or private page and search under its locked filter, and the answers told which block ids existed. A block whose saved filter is unusable now gets the same answer as an absent one.
- A malformed range in `rate_limits.trusted_proxies` (`10.0.0.1/`, `10.0.0.1/abc`, a negative or oversized prefix) now matches no address. It was read as `/0`, which trusted every address, so any visitor could name themselves in `X-Forwarded-For` and escape the rate limit.
- The health probe (`/dre-search/api/health`) asks which key public search uses only after Typesense has answered. It resolved the key first, which can create one: probed during a Typesense restart, the attempt failed and public search ran on the admin key for the next five minutes, however soon Typesense came back.
- The maintenance page flags a search-only key that may search collections other than the module's aliases (a configured key scoped to `*`, say, which reaches the analytics collections). It checked only the key's actions.

### Fixed

- Research items are found by, and list, all the people who made them. The people field read only `dcterms:creator`, `dcterms:contributor`, author and editor, but AMIRA records contributors in MARC relator roles: collectors (395 items), musicians (345), interviewees (125), photographers and the rest were missing. Every role a person holds now counts; institutional roles (host institution, sponsor, repository, publisher, owner) do not. Rebuild Research items.
- An organisation's research-item count and its "Contributor" role count only items that credit it in a role. Any link counted, so an organisation named as an item's subject (Iwalewahaus) or as its current location was counted and labelled a contributor. Rebuild Organisations.
- A research item's date is read from a free-standing year, not the first four digits in the value ("MS 12345, 1950" is 1950), and a full date is read in UTC on every server, as a year alone already was; a server west of Greenwich could sort it a day out. A blank literal country is no longer indexed, and an authority with two types or two parent places resolves to the first, the same on every rebuild.
- A publication with an abstract in two languages is found by words of either; only the first was indexed. A one-page item's reference reads "42", not "42–42", and a page count already written "250 pp." is no longer shown as "250 pp. pp.". Rebuild Publications.
- A YouTube video in several playlists is listed and filterable under each of them; only the first was indexed (15 of the 142 videos are in more than one). The field keeps its name, `playlist_s`, so saved blocks, locked filters and `f.playlist_s` links work unchanged, and cards read an index built before until it is rebuilt. Rebuild YouTube videos.
- People, Organisations, Locations and Subjects are found by their other names: acronyms, variant spellings and translations (`dcterms:alternative`), so "CNRST" or "INSS" finds the institute it stands for. 365 organisations, 95 people, 41 places and 239 subjects carry such names.
- People who appear only as a podcast host or guest, a video speaker, a Cluster Chronicles contributor, or a research section's principal investigator, spokesperson or member now have that role, and can be found by it. Rebuild People.
- The Project records block on a project's item page selects records by the project's item id (`project_id_s`) instead of its title. Two projects with the same title showed each other's records; a project whose title Typesense cannot match literally (a backtick, a trailing `*`) showed no block; and a renamed project lost its records until they were reindexed. Each request also saves a database query. It needs a research-items index built by 1.35.0 or later.

- Cluster Chronicles records are indexed with their type again. The indexer read each record's class (Essay, Poem, Image, Event, Video) but did not hand it to the mapper, so every record lacked `type_s`: the Type facet, the type chip on cards and the type line in autocomplete were empty. Rebuild the corpus to fill them.
- Typing in a facet's search box sends one request, not one every quarter-second. Each answer re-ran the search, so a filled box kept requesting values from the server until it was cleared, the visitor left or the rate limit answered 429.
- A facet's search box stays on screen while it holds text. When a narrower search left the facet eight values or fewer, the box disappeared with its text still filtering the list, and nothing could clear it.
- The filter sidebar no longer slides under the DRE theme's sticky header while the results scroll. It sticks below the header, as the theme's own record sidebar does.
- Map popups are legible in dark mode. MapLibre painted them white whatever the mode, under the page's light dark-mode text; they now take the theme's surface, text colour and shadow, as DRE Visualizations' maps do.
- The Wikidata mark's light tile in dark mode uses the theme's fixed light plaque colour. It borrowed the strong text colour, which turned the tile dark wherever the theme's tokens were absent.
- Printed results keep their active filters and, on the federated "All" tab, each hit's corpus label. The DRE theme's print stylesheet drops every button not marked as content, and both are buttons; the chip's remove cross still drops.
- Ctrl-, Cmd- or Shift-clicking a suggestion in a search box or the header search bar opens the record in a new tab or window. The click was cancelled and the current page navigated instead.
- The search boxes' combobox follows the ARIA pattern more closely: the input names its list (`aria-controls`) and the highlighted option only while the list is shown, the highlight is cleared when the list closes, and suggestion links are out of the Tab order, so Tab no longer lands on an option a moment before the list disappears.
- Keyboard focus no longer falls to the top of the page when the control holding it goes away: clearing the federated page's search box keeps focus in the box; Try again and paging the "All" tab move it to the results; removing an active-filter chip in the sidebar moves it to the next chip, or to the Filters heading after the last.
- Pressing Enter to confirm a character in an input method (Chinese, Japanese, accented letters) no longer searches on the federated page, as it already did not in the other boxes.
- The client starts on a page whose language tag uses an underscore (`de_DE`) or is not a valid tag. Number formatting threw on it, and no search block mounted.
- A year-slider change still waiting out its short delay is dropped when the slider is removed, instead of firing into a search that has moved on.
- When the map's locations cannot be loaded, the map no longer also announces "No matching locations have coordinates" under the error, and the previous search's markers are cleared rather than left on it.
- The map follows the theme when it is switched while the map is still loading, and its camera jumps instead of gliding (cluster zoom, fitting the results) for visitors who ask for reduced motion. Loading MapLibre from the CDN no longer keeps a spare megabyte-sized copy of its code in memory.
- BibTeX and RIS exports cite a "Book Section" as a chapter in its book (`@incollection` with `booktitle`), not as a book, and a conference paper with its proceedings as `booktitle` and its publisher. An export's header names each filter as its chip does ("Project", not `project_id_s` or "In"), and describes the filters that were active when the export was asked for, even if they changed while it downloaded. The sidebar's chips name a filter added from a card the same way.
- In Windows High Contrast and other forced-colour modes, the current view (list, gallery, map), the selected corpus tab, the highlighted suggestion and the year slider's range stay visible: each was marked by a fill or shadow alone, which those modes remove. The Project records chevron keeps the summary's colour where browsers allow it.
- The Clear all filters link, the facet and year headings, the full-text toggle and the map's list of places show a focus ring when reached from the keyboard. The full-text toggle has a control's border and height, facet checkboxes keep the brand colour without the theme, and on touch screens the map's zoom, compass and popup-close buttons are 44 px.
- A podcast episode with a thumbnail but no episode number no longer shows a stray "·" before its date. A publication card's language label is styled as the other cards' labels, and the "All" tab's corpus label reacts to hover.
- The maintenance page escapes every translated string it shows, states the refusal threshold for a shrinking rebuild from `operations.min_retained_ratio` instead of always saying "half", and its connection labels and the "Not built" state can be translated. The message shown when search fails to load, and a monograph's page count, are translatable too.
- The rest of a printed search drops its screen-only parts: the "All" tab's hint about opening a corpus tab, the Project records chevron, and the loading placeholders of a block that never mounted.
- Headings follow their order. On the federated page, the "All" tab's result titles (h3) now sit under a visually hidden "Search results" h2, as each corpus tab's do, instead of directly under the page's h1. The Project records block's h2 no longer sits inside a `<span>` in the disclosure's `<summary>`, which HTML does not allow and screen readers flatten: as in the theme's Linked resources, a visually hidden h2 comes before the disclosure and the summary shows the title at the same size.
- A search block saved with every facet unticked keeps an empty sidebar. The form posted nothing for the facets, and a block with no facet list reads as one saved before the setting existed, which shows them all.
- Saving the module's configuration no longer sets the Typesense protocol to http. The protocol list had no empty choice, so it showed "http" when nothing was saved, and saving the form for any other field stored http, overriding an https `TYPESENSE_PROTOCOL`. Its new first choice, "From the environment or default", stores nothing. On an install where the form was saved while the environment sets https, choose it once and save.
- The configuration form trims the Typesense host and port, and refuses a port that is not a number from 1 to 65535. Its "Connection values in effect" list now counts overrides from `config/local.config.php` as defaults.
- Uninstalling a deactivated module revokes the search keys it created even when the Typesense host comes from the module's own default (`typesense`). Omeka leaves an inactive module's configuration out, so no host was found, the revocation was skipped, and the keys stayed in Typesense. Uninstalling also takes Project records out of each site's saved item-page blocks.
- The federated results page opens with no query when its `q` parameter is not text (`?q[]=x`), instead of searching for "Array" and logging a PHP warning.
- A search block's introduction keeps all its text when the pasted HTML has an unmatched closing tag; a stray `</div>` dropped everything after it. Links to `//other.host` or `/\other.host` are no longer kept as site-relative, and HTML comments are dropped.
- An import reply line from Typesense that cannot be read now fails its own record. It was skipped, which shifted every later reply onto the wrong record: the unread one counted as indexed, and a valid one was treated as rejected.
- The year slider's range leaves out records hidden while their change is queued, so a record just made private no longer sets it for the next five minutes. Its query ships no document to PHP; it carried a whole record, full text included, only to read the range.
- A filtered search during a Typesense outage fails once. It tried the filter recount, then the plain search, waiting out two connection timeouts and logging the outage twice.
- After Typesense refuses the search-only key, the plain search that follows in the same request uses a newly created key instead of the refused one.
- The federated page's tab counts are cached only when every corpus answered. One failed count used to leave its tab blank for half a minute.
- Saving a widely linked record (a university, a research section) no longer queues every record linked to anything linked to it. The second step of that lookup now follows only the path documents read through, a record's place and that place's country, so saving a university no longer reaches the records of every person affiliated with it, and such a save stays under the pending limit instead of pausing search until the worker caught up.
- While a rebuild runs, the background worker no longer locks and checks every corpus every five seconds; it visits only corpora with queued changes.
- The maintenance page reads every corpus's document count in two Typesense calls instead of one per corpus, skips the popular-search lookups when no analytics collection exists, and stops asking once Typesense stops answering, instead of waiting out a timeout per corpus.
- The maintenance page's list of records Typesense rejected keeps every one still out of search, and drops a record once it is indexed. Each drain replaced the list, and a drain that failed part-way lost the rejections of the batches before.
- A request for the background worker can no longer be lost when the worker table's first row is created at the same moment.
- A corpus whose queue grows past the pending limit between two reads pauses, as it would have at the first read, instead of sending Typesense an oversized exclusion list.

## [1.37.2] - 2026-11-30

### Changed

- Svelte 5.59. Its new custom renderer API adds about 4 KB gzipped to the shared runtime chunk loaded on every page; the bundle budget for that chunk is raised to match. The Svelte files are reformatted for prettier-plugin-svelte 4.2.
- Component spacing that matched the spacing scale (0.25, 0.5, 1, 1.25 and 3 rem) now reads the theme's `--space-*` tokens, with the same values as fallbacks; nothing moves on screen. The few sub-scale optical nudges (0.1–0.375 rem) stay literal. The server-rendered shell stylesheet, `asset/css/dre-search.css`, is formatted and checked by Prettier like the client's styles (#58).

## [1.37.1] - 2026-11-20

**Upgrade:** no schema change, no new table, and no reindex needed, except: rebuild any corpus whose resource template's title property was changed since its items were last saved (see Security).

### Security

- A filter value containing a backtick is refused (`400 invalid_filter_values`). The check for values Typesense would reinterpret (a trailing `*` or `\`) ran before the query builder stripped backticks, so `Book\` followed by a backtick passed and reached Typesense as the escaped closing quote the check exists to refuse. The builder now refuses such a value instead of rewriting it. No facet value contains a backtick.
- The rate limiter keeps its rows for five minutes instead of a day. Each row is a one-minute window keyed by an unsalted hash of the endpoint, the visitor's address and the minute, from which an IPv4 address can be recovered; a day of rows was a day's log of who searched what, and nothing reads a window once it has ended.
- The indexer no longer keeps a title taken from a private value. A record with no value for its template's current title property used Omeka's cached title, which Omeka takes from the title property whatever its visibility and recomputes only when the item is saved: after a template's title property changed, an item could keep a private former title. That fallback is now dropped when a private value of the record carries the same text. Rebuild the corpora whose template's title property was ever changed.

### Fixed

- Saving a resource template no longer pauses search when nothing the index reads from it changed. Every template save queued all the items using it and the records they link (for template 10, some 3,800 research items and their people, places and subjects), which paused each corpus over 250 queued records ("search unavailable") until the worker drained them. An update now queues them only when the template's title property or an alternate label changed; a deletion still queues them.
- A rebuild requested while the background worker drains a long queue (after a large sync, for one) no longer fails after a minute with "A rebuild of … is already active". The worker held the corpus's lock for its whole queue; it now releases it between batches of 100, so the rebuild takes over and drains the rest itself.
- The "Matched in" line agrees with what each card shows. Gallery tiles hide it, as intended (the rule targeted a class the line never had). A publication's publisher match is marked in the reference line instead of repeated below it; a keyword match beyond the eight chips shown now comes first among them instead of disappearing. A chronicle's translated title and places are marked where the card shows them instead of repeated.
- A block rendered as a list on the server no longer switches to the gallery under the visitor after their first search or filter. The gallery suggestion ignored the server-rendered first page and fired on the first fetch instead; the server-rendered page now settles it, and the block stays on the list (opening it on the gallery would load the gallery's larger images on every page view). A shared link whose results are fetched in the browser is still suggested the gallery, as before.
- In Windows High Contrast (forced colours), the current page in the pager, a pressed research-section phase toggle and the active full-text toggle are outlined, and the Project records caret stays visible. Their state was drawn only with a fill or a shadow, which forced colours repaint.
- After an export fails or finds nothing, keyboard focus returns to the format that was chosen. The button was disabled while the export ran, which dropped focus to the page.
- The federated results page no longer shows a corpus tab's results for other filters. The tab cache was keyed by corpus and page only, so a card chip's hand-off from the All list (or Back to a tab with different filters) painted the response cached on an earlier visit under the new filter chips. The key now includes the state the URL asks for.
- A Cluster Chronicles search that matched inside a work's text no longer prints the whole essay or poem under the card ("Matched in: Full text"). The full text was highlighted in full because the list of fields that are only ever snippeted named transcripts and full texts by name; it is now every profile's search-only fields, so the text is shown as a short window around the match, like a transcript.
- Exports cite a monograph's page count correctly. A count ("370 pp.") was written as RIS `SP  - 370 pp.` and BibTeX `pages = {370 pp.}`, which reference managers read as a start page; RIS now leaves it out and BibTeX writes `pagetotal = {370}`. Page ranges are unchanged.
- BibTeX keeps a corporate creator whole. A name such as "Ministry of Health and Public Hygiene" was split by BibTeX into two people at the "and"; a name without a comma (people are stored "Surname, Forename") is now wrapped in braces.
- On the federated results page, removing a corpus tab's "Search: …" chip (or taking "Did you mean") now changes the page's query. It changed only the tab's own copy, so the tab showed the whole corpus while the address bar, the search box and the tab counts kept the old query.

### Changed

- The card for each kind is chosen from one map (`src/svelte/components/cards.ts`), read by the corpus results list and the federated merged list. They were two copies of the same if-chain that fell back silently to the research-item card; a kind without a card now fails the type check.

## [1.37.0] - 2026-11-16

### Added

- **Cluster Chronicles search**: the thirteenth corpus (`research_chronicles`, kind `chronicle`, block layout `dreSearchChronicles`), for the works of the cluster's writers in residence: item set 50105, resource template 34, 60 works on 16 November 2026 (#64). The type is the resource class, labelled through a new optional profile key, `class_types` (Essay, Poem, Image, Event, Video). The reindexer reads the class only for a profile that sets it. A work's people are kept by role (author, photographer, artist, translator, speaker, moderator, curator) with their person ids, plus the people a photograph depicts; all of them make the People facet. Subject, place and language facets, a year slider, the translated title and the full text (`bibo:content`, search-only) are searched. The card (`ChronicleCard`) shows the number and date, the type chip, a line per role, the abstract, the places and languages, a "Full text" badge and a link to the work on the cluster's website. The corpus joins the federated results. **Reindex** it after updating, then place its block on the `cluster-chronicles` page.
- `CorpusCounts` emits `clusterChronicles` after `youtube`, the eleventh metric. The DRE theme's masthead (2.50.0) links it to `/page/cluster-chronicles`.

### Security

- Development tooling only: npm `overrides` lift `minimatch` to 11.0.7 (GHSA-g3hv-75wg-m249, ReDoS in 10.x) and, with it, `glob` to 14.0.4, the first release built on minimatch 11. eslint 10.14.0 and Lighthouse's Sentry bundler plugins still ask for minimatch 10 and glob 13; both only call `new Minimatch().match()`, `minimatch()` and `glob()`, which minimatch 11 and glob 14 keep. eslint lints the same files as before. Drop the overrides once eslint and Sentry depend on these versions themselves. Nothing in the release zip changes.

## [1.36.0] - 2026-11-11

### Added

- `GET /dre-search/api/health` reports which key public searches use: `search_key` is `search_only`, or `admin` when no search-only key is configured and minting one failed (#57). It does not change `ok` or the status code, since search still works; a monitor should alert on `admin`.

- The header search bar has a documented styling surface: custom properties on `.dre-search-bar` for its position, field height and radius, the suggestions dropdown's offset, edges and width, and the collapsible bar's expanded field (#59). Their defaults are today's look; the README lists them under "Styling the header search bar". A theme should set them instead of overriding `.dre-search-bar__input-wrap` or `.dre-search-bar__suggest`, which are internal; those rules keep working for now.

### Changed

- The visually hidden rule is defined once, in `styles/a11y.css` (`.dre-sr-only`, and `.dre-sr-only-narrow` for labels only phones hide), instead of eleven times under five class names (#58). The rendered results are the same.
- The Project records heading groups its count in the site's locale ("1,234"), as the client formats every other count (#58).

- The mappers share one document skeleton (`AbstractMapper`: id, visibility, title, abstract, property-backed facets, people with their ids, the derived People facet, the thumbnail), and podcasts and videos their link, date and transcript (`MediaMapper`) (#56). Fields read their property from the profile only; the mappers no longer repeat vocabulary terms as fallbacks, so a field a profile does not declare is not emitted. A snapshot test pins every shipped profile's documents, which are unchanged: no reindex is needed.
- The module's tables are defined once (`Module::TABLES`); install creates and uninstall drops exactly those (#57). The statements are unchanged.
- Browser tests run in WebKit as well as Chromium (#58). New tests cover the public controller (methods, body limits, content type, rate limit, outage and health answers), the circuit breaker, the export menu and the view toggle; Prettier now checks the shared stylesheets in `src/svelte/styles/`.
- `ROADMAP.md` and the client entry's header comment caught up with the code (#57).
- The client's list of kinds is `CARD_KINDS`, and `npm run lint:schema` fails unless it names exactly the kinds `MapperRegistry` registers (#56). It used to check only that each profile's kind appeared somewhere in the union.
- The result views a surface offers (list, grid, map) now come from the server in each bootstrap (`views`), derived from the profile: the grid for item cards, the map for any corpus that indexes `geo` and `has_coords` (#55). The client used to decide from the names `research_items` and `research_locations`, so a renamed or added geo corpus had a map endpoint and no Map button. The shipped corpora offer the same views as before.

## [1.35.0] - 2026-11-06

**Upgrade:** reindex Research items, so its collection gains `project_id_s`. Until then a search that filters on it fails, so update the theme's project links to it only afterwards.

### Added

- Research items carry `project_id_s`, their project's item id, beside the title in `project_s` (#45). A link can filter on it (`?profile=research_items&f.project_id_s=1797`) and keep working when the project's title changes, and two projects with one title no longer share a filter. It is not a sidebar facet; its chip shows the project's title, taken from the results, and the id only until a result names it. The Project facet and links by title work as before.

## [1.34.0] - 2026-11-01

**Upgrade:** reindex Research items once, so its collection gains the `restricted_text` field before anyone enables the policy below; until then the policy must stay off, or that corpus's searches fail. Nothing changes for visitors while it is off.

### Added

- Research items can be found through a private full text they cannot read (#51). A profile's `restricted_fulltext` policy names the item sets whose texts are approved for public discovery and short quotation; it ships with none, so it is off. For a public record in one of those sets, the indexer reads its first private `bibo:content` literal, the search matches it after every metadata field (in corpus search, blocks, the project records block and federated search), and the card shows one excerpt of at most 200 characters, cut on the server, under **Matched in restricted full text**, with a note that the complete text is not publicly accessible. The text never leaves the server whole: every query drops the field from documents, exports and map points, autocomplete stays on titles, and a browse shows no excerpt. Excerpts can be stitched together by repeated queries; docs/profile-configuration.md says what that means for choosing a collection, and how naming or removing a set takes effect.

## [1.33.0] - 2026-11-01

**Upgrade:** no schema change, no new table. Reindex the people, organisations, research items and the four term corpora when convenient: labels are now trimmed, so blank facet values already indexed disappear. The first public search after the upgrade mints a search-only Typesense key with the admin key; to supply your own instead, set it in the module's configuration or in `TYPESENSE_SEARCH_API_KEY`.

### Security

- Public searches run with a Typesense key limited to `documents:search` on the module's own aliases. The admin key is kept for indexing, health, maintenance and popular searches, which read the analytics collections. The key is the operator's if one is configured, otherwise minted once under a lock and cached; if minting fails, search falls back to the admin key, logs it and retries after five minutes. The maintenance page has a new "Public search key" section showing which key is in use and what it may do, and uninstall revokes a minted key.
- A locked filter containing a backslash is refused: inside a backtick-quoted value Typesense may read it as escaping the closing quote. A block already saved with one renders "unavailable".

### Added

- A rebuild refuses promotion with `source_count_mismatch` when a public, in-scope record is missing from the new generation and no change for it is queued.
- A "Skip to results" link in blocks that have facets.
- Without JavaScript, every search surface links to Omeka's item browse.
- Profiles can set `suggest_subtitle`; each kind keeps its default.

### Changed

- A block's server-rendered first page is cached for two minutes and shared between visitors, and is not rendered at all when the link already carries the block's state. The federated page fetches every corpus's year range in one request, and the header bar no longer builds the search proxy on every page.
- The live region announces only settled results, after a short pause, and never "Loading…".
- Result counts follow the page locale's plural rules ("0 résultat" in French).
- Back undoes a typed search: a burst of typing is one history step.
- Filter values on result cards are labelled toggles ("Filter by …" / "Remove filter …") with a pressed state; pressing an active value removes its filter. Values without a facet label read "Journal / Book", "Type" and "Phase" instead of "In" or a raw field name, in the active-filter chips too.
- Requests time out (15 s; 30 s for export and map) with the usual error and "Try again" instead of loading for ever.
- Label values (affiliation, type, language, places, creators…) are trimmed when indexed; a value that is only whitespace is no longer indexed, nor taken as an organisation's type.
- The rebuild log gives Typesense's reason for a rejected document, carries the profile, job and collection as context, and reports failures as warnings or errors instead of info. Property ids are looked up once per run, and the authority lookup can use indexes.
- The twelve search block classes are one data-driven class; stored layout names are unchanged. A block whose corpus is no longer configured renders nothing.
- Development: `npm run bump` is the only version writer; the build checks gzip budgets; `npm audit` allows only documented exceptions; Lighthouse budgets for a block page and the federated page; a weekly check keeps the MapLibre pin in step with DRE Visualizations; the release splits building from publishing, and its tag must be on `main`; stacked PHP docblocks fail the lint; PHPUnit runs in random order and fails risky tests; the client tests run west of Greenwich and are named by module; touch targets are measured in the browser; new `CLAUDE.md`, code map and data model documents.

### Fixed

- A numeric label such as "1990" was indexed as a number.
- A blank abstract no longer hides the description as a card's snippet.
- Focus returning to a search box within 150 ms keeps its suggestions open.

## [1.32.2] - 2026-10-27

### Fixed

- The identifier pills on result cards (Wikidata, ORCID, GND, Library of Congress) now line up with the pills beside them. Each sat in a list item whose line took the page's body line-height, so on publication cards the Wikidata pill rode 1.6px above the DOI and Cite pills.

## [1.32.1] - 2026-10-27

### Fixed

- The search page no longer jumps while it loads. The footer used to paint in view under the short loading placeholder, then got pushed off screen once the results appeared (a layout shift of 0.22 on phones and 0.15 on desktop, above Lighthouse's 0.1 limit). The results area now reserves at least the height of the screen, so the footer starts below the fold. A search with no results therefore leaves blank space above the footer.

## [1.32.0] - 2026-10-26

**Upgrade:** the module now requires **PHP 8.4** or newer (was 8.3). On an older PHP it does not install, and an existing install reports search unavailable instead of failing the site. Production AMIRA runs PHP 8.5.

### Changed

- PHP 8.4 minimum; CI tests PHP 8.4 and 8.5, and the release archive's `vendor/` is resolved for 8.4.
- Guzzle 8.3.1; `symfony/options-resolver` 8.0 (through the Typesense client).
- The MapLibre CDN fallback is pinned to 6.16.0 (was 6.13.0), the version DRE Visualizations vendors, with new Subresource Integrity hashes.
- Development: PHPUnit 12.5 (13 needs PHP 8.4.1, above the declared 8.4 floor), PHPStan 2.3.2, prettier-plugin-svelte 4, and minor and patch updates of Playwright, Vite, Vitest, ESLint and typescript-eslint. TypeScript stays on 6.0: typescript-eslint and svelte-check do not support 7 yet. Monolog stays on 2.x (core's PSR Log 1).
- GitHub Actions: setup-php and CodeQL pins updated.

## [1.31.0] - 2026-10-23

**Upgrade:** run a full **Reindex** of People, Organisations, Subjects, Locations, Languages, Genres and Publications. Their schema gains a field, so the cards show identifiers only once those corpora are rebuilt.

### Added

- **Reconciled identifiers on result cards.** People, organisation, subject, place, language and genre cards end with the registers the record is reconciled with: the register's mark and the identifier (ORCID, Wikidata, GND, Library of Congress…), each linking to the record there. A publication's Wikidata item joins its action row, and the DOI pill now carries the DOI mark. The indexer stores the `dcterms:identifier` URIs as a new display-only field, `same_as_ss`, on every profile that declares it; the card names the register from the host.

## [1.30.0] - 2026-10-16

### Changed

- **Project records open and close like the sections around them.** "Records of this project" is now a disclosure, open by default, in the same style as the theme's _Linked resources_ and DRE Visualizations' _Visualisations_: the theme's section heading, the record count beside it, and a chevron. Click the heading bar to collapse the list. The block's root class, `dre-search-project-records`, is now on a `<details>` element instead of a `<section>`.

## [1.29.0] - 2026-10-15

**Upgrade:** run the Omeka module upgrade. It adds the new Project records block to every site's item pages; no reindex is needed.

### Added

- **A research project's page lists its records through Search.** On a project's item page (for example a project with 487 research records), the records used to appear as Omeka's plain Linked resources list. The new **Project records (DRE Search)** item-page block shows them through the research items search instead, under "Records of this project" and the record count: the search box, the facets, sorting, paging, export and the year slider all work, and the list stays locked to the project. The Project facet is left out, since it would hold one value.
  - The block appears only on a project: an item of class `foaf:Project`, or one in the research items profile's project item set. On other items, on a project without records, and while search is unavailable it renders nothing, so the page keeps its Linked resources.
  - It needs no admin work. The install and the upgrade add it to every site whose Resource pages configuration was saved, right before Linked resources (else after the last record block, else last), without moving or removing anything else, and only where it is not already placed. Sites that never saved that screen get it from the module's default. To opt a site out, remove the block under its Theme → Configure resource pages.
  - Its search state is kept in the address under its own `r<item id>.` prefix, so it never clashes with the item page's own parameters, and a search can be shared as a link.
  - Themes can style it through its root class, `dre-search-project-records`.

### Security

- **The project scope is enforced by the server.** The block sends only the project's item id, as the new `scope_item` parameter of the search, facet, export, map and suggest endpoints. The server reads that item as the current visitor, so a private project is not found; requires it to be a project; accepts it only for the research items corpus; and filters on the project's title exactly as the index stores it. A title that Typesense could not match literally, such as one containing a backtick, gives no scope rather than a wider one. Every refusal gives the same `invalid_block_scope` answer as an unusable block scope, so the endpoint does not reveal which items exist. A request may not combine `block_id` and `scope_item`: it is refused with `conflicting_scope`. See `docs/public-api.md`.

## [1.28.1] - 2026-10-12

### Fixed

- **Copy link and Export are back in reach on phones.** Below 768px the two actions were hidden behind a "Share and export" button. It cost a tap to reach two buttons, and opening it moved the button onto a line of its own, with Copy link and Export appearing under it. On the research items page it already wrapped onto a second line while closed. The disclosure is gone:
  - On a narrow results column, Copy link and Export sit at the end of the result count's row, and sort and view take the row below, with the view switch under the two actions. On phones they show only their icons, as the view switch already did: a link, which turns into a check once copied, and a download. Their names stay available to screen readers.
  - The toolbar folds by the width of the results column, not the screen. Beside the filter rail at 768px the column is 432px wide, and the single row used to stack Copy link above Export there.
  - Copy link gets the Lucide link icon on wide screens too, beside Export's download icon.
- **The toolbar's controls are all 44px tall.** The view switch's border sat outside its 44px buttons, so it stood 2px taller than the sort select beside it. Its outline now matches the secondary buttons that share its row, not the lighter separator colour.

## [1.28.0] - 2026-10-11

### Added

- **Research items without an image show their type's icon.** Most research items have no media: 2,374 of 3,793 on the live site. Each of their cards showed an empty box with a diagonal gradient, which looked like an image still loading. The box now shows the line icon of the item's type, for example a film for Moving image, a waveform for Audio, a scroll for Manuscript, a database for Dataset and a map for Cartographic. The icons are Lucide, the theme's icon set. A type without its own icon gets a plain file. All types share one neutral tile, because the theme reserves colour for entity types. The icon is muted until the card is hovered, and the box links to the record as an image thumbnail does. This applies to the list and gallery views.

## [1.27.0] - 2026-10-09

**Reindex the Publications corpus after upgrading**, then tick **Full text available** in the Publications block's facet list: a block saved before the toggle existed keeps its saved facet list, so it never showed the toggle.

### Added

- **Publications say whether their full text is available, and link to it.** A publication has full text when EPub Bayreuth, the cluster's open-access repository, holds it. The publications sync attaches EPub's PDF and writes the EPub permalink to `bibo:uri`; ERef is metadata-only. The new profile key `fulltext_source` (`property` + `url_prefix`) names that permalink.
  - Each such card gets a **Full text ↗** pill that opens the EPub record, next to **DOI ↗**.
  - The **Full text available** toggle now filters on the EPub record, not on whether text has been extracted from the PDF into `bibo:content`. Today the two sets match (60 of 555 publications), but a new EPub deposit now counts as soon as it syncs, before text extraction runs. Extracted text is still searched.
  - The toggle moves to the top of the filter rail, under the year. It used to sit below the long Keyword and Language lists.
  - A profile without `fulltext_source` keeps the old behaviour: any record with extracted text is flagged.

### Fixed

- **Cite sits with the other card actions.** It was a bare text link on its own line under the DOI pill. It is now a pill in the card footer, beside Full text and DOI and aligned to the end. Its Copy BibTeX / Copy RIS / Download .ris panel floats over the cards below instead of making the card taller, and Cite is hidden when printing.
- **A monograph's page count reads once.** A reference with a total page count read "vol. 1, pp. 370 pp.. Publisher"; it now reads "vol. 1, 370 pp. Publisher".

## [1.26.4] - 2026-10-08

### Fixed

- **The result toolbar lines up.** The active-filter chips sat 4px above the result count, the Sort label and the controls beside them. The theme's prose list rhythm (`ul li { margin-bottom: 0.5rem }`) reached every list inside Search: filter chips, facet values, results and card chips. Search's shell stylesheet now resets list margins inside its own surfaces, where every list already spaces itself with a flex gap. As a result, result cards are 16px apart, as designed, instead of 24px.
- **Facet counts are no longer cut off by the scrollbar.** Overlay scrollbars (Firefox on Windows 11, macOS) take no layout space, so the scrollbar of a long facet list drew over the right-aligned counts ("229" read "22"). The list now keeps an end padding and a stable scrollbar gutter, and both scrolling areas use the theme's thin, `--border-strong` scrollbar.
- The dark-mode browser test waits for the buttons' 200ms colour transition before its axe scan. It used to fail about one run in four.

## [1.26.3] - 2026-10-08

### Fixed

- Ships the 1.26.1 Mirador fix. Neither 1.26.1 nor 1.26.2 was packaged: PHPStan rejected first the undeclared `inlineScript()` helper, then the `InlineScript` class its declaration names. The Omeka stub now declares both, `InlineScript` as the `HeadScript` subclass it is in laminas-view. There is no runtime change from 1.26.1.

## [1.26.2] - 2026-10-08

### Fixed

- Ships the 1.26.1 Mirador fix. 1.26.1 was tagged but never packaged: its release stopped at static analysis because PHPStan's Omeka stub did not declare the `inlineScript()` view helper the fix uses. The stub now declares it. There is no runtime change from 1.26.1.

## [1.26.1] - 2026-10-08

### Fixed

- **Mirador works again in Firefox.** Since 1.24.0 the bundle's `<link rel="modulepreload">` hints, and its entry `<script type="module">`, sat in the page head. Firefox discards every import map that follows a module load or a modulepreload. Mirador mounts through an import map (`import … from "mirador"`), so every viewer on a page with the search bar stayed blank, with "Import maps are not allowed after a module load or preload has started". Chromium and WebKit accept late import maps, which is why this went unnoticed.
  - The hints are now `<link rel="preload" as="script" crossorigin="anonymous">`. They start no module load, and the module fetch still reuses them.
  - The entry script is printed at the end of `<body>` through `inlineScript()`, after every import map in the head. It is preloaded from the head, so it does not start later.
  - `BundleAssetsTest` pins that nothing in the head starts a module load.

## [1.26.0] - 2026-10-08

### Fixed

- **The map always has a basemap.** The shared `window.RV_MAP_CONFIG` was read with `??`, so the empty `lightStyle` / `darkStyle` that DRE-Visualizations used to emit became the style URL and the map drew points on a blank canvas. Every step now uses `||` and falls back to the next style.
- **The facet value list is a list again.** It carried `role="group"` on the `<ul>` itself, which stripped the list semantics from its items (axe "listitem"); the group now wraps the list.
- **Map controls keep their focus ring in forced-colours mode.** MapLibre draws it as a box-shadow, which Windows High Contrast drops; the controls now take an inset outline, as DRE Visualizations' maps do.

### Changed

This release brings the client onto DRE-theme's shared interaction contract (`docs/DESIGN-INTEGRATION.md`), so search behaves like the theme and DRE Visualizations rather than beside them.

- **Errors can be retried, and stay readable.** A failed search, federated search or map request shows a translated message and a **Try again** button that reruns it. The HTTP status, request id and raw server message, which used to be printed on the page, now go to the browser console.
- **One status node per surface.** The results, the federated panel and the map each keep exactly one persistent `role="status"` node, which announces "Loading…", the result count, the empty message or the failure. The skeleton is `aria-hidden`, and `aria-busy` is set on the results only while they load.
- **Shared wording.** "Loading…", "Try again", "Copied", "Clear all filters", "No records match that search.", "Search is temporarily unavailable.", "The map could not be loaded.", and "View as" for the layout switch, whose gallery option is now called **Grid** (`?view=gallery` links still work).
- **Translated map controls.** The map's zoom buttons, attribution toggle and "Use Ctrl + scroll to zoom" hints follow the site's language. The navigation control drops the compass, matching DRE Visualizations.
- **Focus that survives high-contrast mode.** Text fields no longer combine their focus ring with `outline: none`, which left no focus indicator at all under Windows High Contrast. The sort chevron and the transcript badge stay visible there too, and the focusable federated tab panel now shows focus.
- **Controls drawn like the theme's.** Fields and selects use the theme's field border. The pager, Export, Copy link, Cite, the mobile Filters toggle and the empty-state actions are the theme's secondary button. Chips are fully rounded, and an organisation's or term's type tag takes the colour of its entity type (location, subject, genre, language, organisation), as in the charts and maps.
- **Cards fit their column, not the screen.** A thumbnail sits beside the text only while the card itself is at least 28rem wide, so cards in a narrow column on a wide screen stack instead of squeezing their titles. People and organisations keep their small portrait beside the name.
- **Menus close like menus.** Escape closes the Cite menu, the Export menu and the mobile "Share and export" panel and returns focus to the button that opened it; a click elsewhere closes them.
- **Copy feedback.** "Copy link" and the Cite buttons read "Copied" for two seconds and announce it through the theme's shared status region, or the results' own status node without the theme.
- **Headings nest under a block title.** A Search block with a title (an `h2`) renders "Search results" and "Filters" as `h3` and its card titles as `h4`. Untitled blocks and the federated page keep `h2` and `h3`.
- **Printing.** A printed search keeps its results and drops the facets, sort, view, share, export, paging and map controls; the federated page prints which corpus the results come from. Project, role, keyword and series chips are `<button>`s, so they carry `data-print` to stay visible under the theme's print sheet, which hides every other button. A search block now prints under these rules instead of being dropped by the theme.
- The federated tab panel is named by its tab, the skeleton shimmer follows the theme's surface colour and timing, and the export menu uses the theme's shadow. Spacing, radii, letter-spacing and breakpoints are taken from the theme's scales.

### Packaging and tooling

- **Real-browser tests.** `npm run test:browser` drives the built bundle in Chromium with Playwright and axe: mounting, autocomplete, facets, corpus tabs, the empty and error states, heading levels, dark mode, no serious or critical axe violations, and no horizontal scroll at 320px. CI runs it in a new `browser` job.
- GitHub Actions are pinned to commit SHAs; Dependabot runs weekly with a five-day cooldown, like the theme's; `ci.yml` can be started by hand.
- The version check also reads `package-lock.json`. ESLint also lints `scripts/` and declares `svelte-eslint-parser` directly; jsdom moves to 30 and ESLint to 10.12. `.nvmrc` and `engines.node` pin Node 24, and an `.editorconfig` follows the theme's.
- `module.ini` declares `php_version_constraint = ">=8.3"` and requires Omeka S `^4.2.1`.

**Upgrade:** requires Omeka S 4.2.1 or newer. No reindex is needed.

## [1.25.0] - 2026-10-07

### Security

- **Popular searches are moderated.** Anyone could put any text in the public "Popular searches" list. A `search` request with `record_query: true` and a fresh `analytics_id` counts once, so a query sent `min_count` times within the rate limit was enough. A query that matches one of its words still finds something, so it passed the no-hit check too. The automatic checks now only pick candidates: a query is shown to visitors once an editor approves it. The new **Popular searches** section of the maintenance page lists each corpus's candidates with how often they ran, and offers **Approve**, **Hide** and **Revoke** (a CSRF-protected POST, open to editors and above). Case and spacing variants share one decision. Every decision clears the server's ten-minute cache of the list. Without the moderation table nothing is shown. The list now reads every recorded query (up to 1,000 per corpus), not just the top few, so repeated spam cannot push an approved query out of reach.
- `SECURITY.md` and `docs/public-api.md` now say that the analytics counts can be inflated by anyone, and that `is_public:=true` is defense in depth: search keeps private data out by indexing only public records and hiding records with pending changes.

### Changed

- **PHP 8.3 is the minimum** (was 8.2, whose security support ends on 2026-12-31). Dependencies are resolved for PHP 8.3 (`config.platform`) and CI tests 8.3–8.5. On an older PHP the module no longer loads its `vendor/` autoloader, whose Composer platform check would otherwise fail every request on the site: a fresh install is refused with a message naming the required version, an existing install reports search unavailable (the maintenance page says why), and `bin/dre-search` exits with an error. The code still parses on PHP 8.2 so that this degrade works; syntax newer than 8.2 waits for the next raise.

### Fixed

- A research item dated with a bare year ("1950") or a decade ("1890s") was indexed with today's date and time in its `date` field, because PHP's `strtotime()` reads a four-digit number as a clock time. Only a complete, valid date is now parsed as such; a year, decade, range or approximate date counts as 1 January of its first year. The `year` facet and sorting were not affected. Rebuild the research items corpus to correct existing documents.

### Packaging and tooling

- PHPStan also analyses `tests/` at level 8, ESLint uses type-aware rules (`no-floating-promises`, `no-misused-promises`, `await-thenable`), and CI checks that `Psr\Log\LoggerInterface` resolves from Omeka core rather than the module's `vendor/`. The integration tests build their database from Omeka's own install schema, and new tests cover media and item-set deletion, the authority resolver, and the indexers' dates, section phases and episode numbers.

**Upgrade:** requires PHP 8.3 or newer. Run Omeka's module upgrade. It creates the empty `dre_search_popular_moderation` table, so popular searches stay empty until an editor approves some. Then rebuild the research items corpus once, to correct the stored dates of items dated with a bare year or a decade (see Fixed).

## [1.24.0] - 2026-10-07

### Changed

- **The search client loads in one round trip instead of three.** The page used to find the bundle one request at a time: the entry, then the shared runtime chunk it imports, then — once the entry had run — the page chunk and its stylesheet. The build now writes `asset/dist/manifest.json`, and the head announces those files up front: a `modulepreload` for the shared chunk on every page, plus the search block's or federated page's own chunk and a stylesheet `preload` on those pages (`View\BundleAssets`, shared by the block, the header bar and the federated page). Measured on the dev site with a cold cache at 150 ms RTT and 1.6 Mbps, median of five interleaved runs, from the entry request: the research-items block's chunk is ready after 1.17 s instead of 2.32 s and the first card renders after 1.61 s instead of 2.35 s; on the federated page the chunks are ready after 1.27 s instead of 2.24 s and the search request leaves 0.53 s sooner; on a page with only the header bar, the shared chunk arrives 1.16 s sooner. Deploy `manifest.json` with the rest of `asset/dist`; without it the bundle loads as before, minus the hints. The release check now fails if the archive lacks a file the manifest names.
- **The result cards share one stylesheet.** The nine card components repeated the same frame, thumbnail, title, byline, chip and footer rules; they now live once in `styles/card.css` (`dre-shell__*` classes) and each card keeps only its differences. The search-block stylesheet shrinks from 67.7 kB to 42.8 kB (8.0 to 6.7 kB gzipped). A computed-style comparison of 3,822 rendered elements — all twelve corpora, the gallery and the federated page, light and dark, desktop and phone, hovered and keyboard-focused — found no difference.
- **One pager.** The search block and the federated "All" list drew pagers from two implementations; both now use `Pagination.svelte`, with 44 px targets, the 250-page clamp and a hover that a host theme's button fill cannot override. The "All" list's pager gains the focus ring and matches the block's.
- **Thumbnails come from one helper.** Every card takes its image through `CardThumb` and `thumbnailFor`. People and organisations use Omeka's `square` derivative, a centre crop that fills their round or square box at full resolution; gallery cards add `srcset`/`sizes` over the medium (200 px) and large (800 px) derivatives, and the first gallery row still loads eagerly. At today's gallery widths (about 310 px) the browser still picks the 800 px file: Omeka makes no size in between.

### Fixed

- **The map loads without DRE-Visualizations again.** MapLibre 6 ships only ES modules, so the jsDelivr fallback's `dist/maplibre-gl.js` was a 404, and a vendored 6.x copy published through `RV_LIBS` was loaded as a classic script and failed. Every copy is now imported as a module. The CDN copy moves to **MapLibre 6.13.0** (from 6.1.0, matching DRE-Visualizations) and is pinned with Subresource Integrity: the stylesheet carries `integrity`, and the entry and worker modules are fetched with their sha384 hashes and run from `blob:` URLs, because an `import()` cannot carry a hash. A build that splits its modules again is refused with a clear error. A host whose Content Security Policy forbids `blob:` scripts should serve the vendored copy.

## [1.23.0] - 2026-10-07

### Added

- **Place-name synonyms.** "Ivory Coast" finds "Côte d'Ivoire", "Swaziland" finds "Eswatini", and so on for twelve countries named differently in English, French, German and older usage (`data/synonyms.json`, a Typesense 30 synonym set). Searches reference the set per query, so editing it needs no rebuild; a Typesense without the set answers as before. "Sync stopwords and synonyms" on the maintenance page, `bin/dre-search sync-stopwords` and every full reindex upload it.
- **Cite a single publication.** Publication cards have a "Cite" disclosure: copy BibTeX, copy RIS or download a `.ris` file for that record, using the export serializers.
- **Open the linked record from a filter value.** A principal investigator on a project card, a podcast's series and a video's playlist filter the results when clicked; a small arrow beside them now opens that person's, series' or playlist's own page.
- **Typed years.** The year facet has two number fields beside the slider: an exact year no longer means dragging across five centuries one step at a time. Entries are clamped to the corpus's range and kept in order.
- **Shareable "All results" pages.** The federated page's merged tab keeps its page number in the address bar (`?page=3`), so a shared or reloaded link opens the same page; a link past the last page lands on the last one.
- **Popular searches (opt-in).** With `popular_searches.enabled`, the empty search box lists the corpus's most-run searches below the visitor's recent ones, read from the popular-query analytics (Maintenance → Provision analytics). Off by default, because it shows visitors what others typed: a query must have been run at least `min_count` times (5) and have found something, and anything shaped like personal data — an e-mail address, a URL, a run of five or more digits, control characters — is never shown. Cached ten minutes; `GET /dre-search/api/popular?profile=…`.

### Changed

- **One edit no longer takes all search offline.** Every Omeka write used to queue work for all twelve corpora, and any queued row made that corpus — and the header autocomplete and the federated page — answer "unavailable" until a background job finished; a MongoDB2OmekaS sync kept search down for its whole run. Now work is queued only for the corpora whose scope holds each item, and public search hides just the records whose changes are pending (`id:!=[…]`), pausing a corpus only beyond 250 pending records (`pending_exclusion_limit`) or when it needs a full rebuild. Federated search, union results and autocomplete leave a paused corpus out instead of failing.
- **One background worker instead of one job per request.** A single `dre_search_worker` lease coordinates draining: a write dispatches a job only when no worker is alive, and the worker loops while new writes arrive. A sync of N items no longer spawns N processes. Long-running imports wake the worker every 30 seconds. A failed pass backs off for two minutes instead of retrying on every save.
- **Stranded queues heal themselves.** When the oldest pending change is more than two minutes old and no worker is alive, the next search request starts one.
- **A rejected document cannot block a corpus.** A record Typesense refuses during an incremental update is removed from the live index, acknowledged and listed on the maintenance page with a link to the item; the rest of the queue continues. An integer field outside int32 (e.g. an episode number typo) is now treated as absent rather than rejecting the document.
- **Rebuilds refuse to empty a corpus by mistake.** Promotion is refused when the new generation keeps less than half of the live documents (`min_retained_ratio`); the maintenance page offers "Allow a smaller corpus" for an intended drop. Rebuilds wait up to 60 seconds for a running drain and up to two minutes for a Typesense that is still loading, instead of failing at once.
- Retired generations are deleted at the next promotion (`retention_days` now defaults to 0); the live and rollback generations are always kept.
- The maintenance page distinguishes live, "records hidden" and "public search paused" states, shows the oldest pending change and the worker's state, and its menu entry is visible to editors and site admins.

### Fixed

- Typesense rejects GET query strings over 4,000 bytes, so a long non-Latin query (450 Amharic characters) returned "unavailable". All searches now travel as POST.
- A block's saved locked filter could escape its parentheses (Typesense gives `&&` and `||` equal precedence) and must now balance; it may not mention `is_public`. Unknown and mismatched block scopes share one error code.
- Item-set edits, which cannot change any document, no longer re-queue every member synchronously; batch edits no longer process each item twice; resource-template changes now refresh the items using the template.
- A "not found" check matched any message containing "404", which a timeout on a generated collection name could; cleanup now relies on Typesense's typed not-found error.
- Incremental batches resolve only the authorities they link to instead of reloading every tracked authority per 100 items.
- The internal `is_public` flag is no longer sent with every search hit, and the merged "All" results translate their corpus badges.
- A selected facet value outside the top 100 recounted values showed a false "(0)"; its count is now unknown (`null`) and the sidebar shows no number. While typing in a facet's search box, only matching values are listed.
- Filter values Typesense would reinterpret inside a quoted list (a trailing `*` or `\`, or a value wrapped in double quotes) are refused instead of silently matching something else. Invalid UTF-8 in a request is rejected, and a malformed `?q=` no longer empties the federated page's bootstrap.
- Unexpected server errors return `500 internal_error` instead of `503`, so monitoring no longer mistakes a bug for an outage.

### Search interface

- **Ticking a value in a searched facet list no longer empties the list.** The facet search was rebuilt on every filter change, so the list turned into "Loading results" and focus fell to the page; it now re-counts in place, keeping the value focused and checked.
- **Back works after changing view.** Returning from gallery or map restored the old view and wrote it back into the address bar; the automatic gallery switch no longer adds a history step of its own; a hand-edited `?sort=` is ignored instead of failing the search; a `#footnote` link no longer refetches every block.
- **Paging keeps the results on screen.** The previous page stays visible, dimmed, while the next one loads, focus moves to the results heading instead of the page body, and the facet counts are not recomputed for a page-only change. Clearing filters or removing a chip returns focus there too.
- **Screen readers hear "45 results".** One atomic status line per block replaces a live region that covered the sort, export and copy-link controls.
- **Autocomplete follows the combobox pattern.** Recent searches and "See all results" join the arrow-key options, the highlighted option scrolls into view, Enter waits for an IME composition, Escape on the mobile header returns focus to its toggle, and clearing the box keeps focus in it.
- **The federated page sends fewer requests.** A deep link with corpus filters, or a card chip's hand-off to a corpus, used to search twice; arrow keys across the corpus tabs now move focus and Enter selects, instead of pushing a history step and a search per key press.
- **Visible keyboard focus.** Buttons, chips, links and tabs draw a solid primary outline (about 6:1 in dark mode) in addition to the soft halo, which alone was about 1.6:1.
- Facet checkbox lists are named after their facet, each block is a landmark named after its title or corpus, the search fields are `search` landmarks, and the export panel is a plain disclosure that returns focus to its button.
- The map shows how many matching locations have coordinates and offers the mapped places as a list for keyboard and screen-reader users; it waits for typing to pause, asks the list endpoint for a single hit, and its errors no longer linger after switching back to the list.
- The pager reaches the 250th page the server serves (it stopped at 100); recent searches keep "colonial" instead of also "colon" and "col"; affiliations on person cards are filter links, listed once; the first gallery row loads eagerly; a failed bundle load shows a reload link instead of a silent skeleton.
- BibTeX keeps DOIs and URLs verbatim, and a line break in a title can no longer start a forged record in the plain-text export.

### Omeka integration

- **Translatable.** A gettext template (`language/template.pot`, generated by `npm run i18n` and checked by lint) covers the PHP strings, every corpus and facet label, and the search client's interface, which now receives its strings in the site's language from Omeka's translator (`window.dreSearchTranslations`, emitted only where a translation exists).
- **Search blocks are validated on save** — through the page editor and the REST API. An unsafe locked filter is refused there, results per page, default sort and facets are normalised; a block with a bad saved scope renders its "unavailable" state instead of failing the page.
- Search blocks support Omeka 4.2 **block templates** (`common/block-template/<name>` from a theme's `block_templates`), load their assets in `prepareRender()`, and contribute their title and intro to Omeka's own site-page search.
- A **"DRE Search: all results"** link type for site navigation; the federated results page is `noindex,follow`.
- **Monitoring and CLI:** `GET /dre-search/api/health` (Typesense reachability, corpus states, queue age, worker liveness; no secrets) and `bin/dre-search status | drain | reindex | sync-stopwords`, which runs through Omeka's bootstrap and suits a cron fallback.
- The configuration form lists where each connection value in effect comes from (saved setting, environment variable or default) — a saved key silently shadowed a rotated `TYPESENSE_API_KEY`.
- Event listeners are built on the first write instead of on every page view, and a failure to build them is logged instead of silently disabling incremental indexing. Uninstalling logs the Typesense collections the module created before it drops the table that recorded them.
- The public ACL allow-list is a constant checked by a test against the controller's actions and routes.

### Robustness

- **Rate limits per visitor behind a proxy.** `X-Forwarded-For` is honoured when the direct peer is in `rate_limits.trusted_proxies` (read from the right, skipping trusted hops); IPv6 clients are bucketed by /64; a `429` carries `Retry-After`; federated searches with counts and cross-corpus suggestions weigh more than one request. Limits are configurable under `dre_search.rate_limits`.
- **Time budgets.** Public searches use a 5-second transport deadline and a 2-second Typesense `search_cutoff_ms`; rebuilds, drains and provisioning use a separate 60-second client (`typesense.search_timeout` / `index_timeout`).
- **A dead Typesense costs one timeout, not one per block.** After a connection failure the proxy stops calling Typesense for the rest of the request, and for 30 seconds across requests when APCu is available.
- Count-only and facet-recount queries ask for zero hits.

### Packaging and tooling

- **Guzzle 8.** The Typesense transport is a plain PSR-18 Guzzle 8 client; `php-http/guzzle7-adapter`, `http-interop/http-factory-guzzle` and `ralouphie/getallheaders` — leftovers that held Guzzle at 7 — are gone. No other module in the AMIRA deployment bundles Guzzle.
- **Reproducible releases.** `composer.lock` is committed and resolved for PHP 8.2 (`config.platform`), so CI tests on PHP 8.2–8.5 exactly the dependency set the archive ships; `composer audit` runs in CI and before packaging.
- **Releases wait for CI.** A tag runs the full suite before `DRESearch.zip` is built, the archive must contain its page chunks, translations and CLI, and it carries a build-provenance attestation.
- **`asset/dist/` is no longer tracked.** It is built by CI and by the release workflow, so Svelte, Vite and other frontend dependency updates no longer fail CI for want of a hand-rebuilt bundle. Dependabot groups routine updates and never proposes Monolog 3 or a new `psr/*` major, which would collide with Omeka core's PSR Log 1.
- CI cancels superseded PR runs, caches Composer, verifies the Omeka download's checksum, waits for Typesense to be healthy, fails if any test is skipped, and runs `npm audit`; CodeQL scans the TypeScript and the workflows.
- PHPStan runs at level 8 (from 5) and TypeScript checks indexed access; the findings were fixed, among them possible null dereferences in the block renderer and the readiness gate.

**Upgrade:** run Omeka's module upgrade. No reindex is needed; press "Sync stopwords and synonyms" once (or run `bin/dre-search sync-stopwords`) to load the synonym set.

## [1.22.1] - 2026-10-07

### Fixed

- **Omeka's module upgrade from 1.21.x failed.** The 1.22.0 migration asked the service manager for this module's own services, which Omeka does not register while a module is awaiting its upgrade. The upgrade aborted after its table changes, the module stayed inactive and every retry failed the same way. The migration now builds what it needs from core services and still marks every profile, including `local.config.php` additions, for rebuild.
- **A missing `vendor/` directory no longer takes down the whole site.** Omeka loads every active module's `Module.php` on each request; an unguarded autoloader include turned a source checkout without `composer install` into a site-wide fatal error. The module's own classes now load regardless, search reports itself unavailable, installation is refused with an explanation, and the admin page shows the cause.
- **Matches in list fields were never highlighted.** Typesense returns a `string[]` field's highlight as one entry per element, which the proxy ignored, so author, editor, subject, tag, PI and keyword matches produced no "Matched in" line or highlighted chip. Title and abstract highlights were unaffected.

### Internal

- Tests now load Omeka's `bootstrap.php`, as production does, so PHP 8.5 runs Omeka's patched Laminas classes; this removes the two `SplPriorityQueue` deprecations the PHP 8.5 CI job reported. PHPUnit now fails on deprecations, notices and warnings raised by module code.
- Integration tests accept `DRE_TEST_MYSQL_PORT`. The upgrade test runs with core services only.

**Upgrade:** install the complete DRESearch.zip, run Omeka's module upgrade, then **Reindex all corpora** (required when coming from 1.21.x, as described for 1.22.0). No reindex is needed when coming from a working 1.22.0.

## [1.22.0] - 2026-10-05

- Enforce public resource, value, linked authority and media visibility throughout indexing.
- Queue and batch incremental updates durably, capture former dependencies, replay changes across rebuilds and protect live aliases after ambiguous promotion responses.
- Fix contributor filters, full-text snippets, stale federated tab responses and long-tail facet search.
- Align stopwords across result modes; disable internal analytics, add anonymous deliberate-query capture, shared cache invalidation, bounded HTTP timeouts and recovery controls.
- Expand lifecycle and Typesense regression coverage and enforce PHP style in CI.
- Preserve Omeka's PSR Log compatibility with Monolog 2, append the module autoloader after core, and update PHP_CodeSniffer to its patched release.
- Update Vitest and affected build/test transitive dependencies within their existing major versions; the npm dependency audit is clean.

**Upgrade:** run Omeka's module upgrade, then **Reindex all corpora**. Search pauses
until the new visibility rules have been applied. See [the operations runbook](docs/operations.md#upgrading-to-1220).

## [1.21.3] - 2026-09-07

### Fixed

- Show available languages on publication result cards below the bibliographic reference. Each language applies the existing Language filter, including keyboard activation. Records without language metadata omit the row.
- Uses the already indexed language field; no reindex or visualization regeneration is needed.

## [1.21.2] - 2026-09-07

### Fixed

- Keep result view toggles at least 44 by 44 pixels when mobile layouts hide their text labels. Centre the existing icons without enlarging them.
- Verified keyboard corpus selection, filtered and empty-result recovery, secondary-action disclosure, light/dark layouts at 320/390/1280 pixels, and 200% text reflow with long labels against real Omeka markup using local asset overrides.

## [1.21.1] - 2026-09-07

### Fixed

- Fix blank search results under Omeka's versioned script URL. Page chunks imported shared Svelte state from the unversioned entry, while Omeka loaded that entry with a version query. Browsers treated these as separate modules and raised effect_orphan during mounting. Shared state now lives in a separate hashed chunk, with a build regression contract preventing imports back into the entry.
- Preserve the smaller header payload and page-specific lazy loading.

### Upgrade

Replace 1.21.0 with the complete **DRESearch.zip** asset, including all asset/dist/chunks files and vendor/. This patch is required for the new split build on Omeka.

## [1.21.0] - 2026-09-07

### Changed

- Load the full faceted search interface only on pages that use it. Header JavaScript drops from about 161 KB to 59 KB and its component stylesheet from 72 KB to 4.4 KB before compression.
- Use a labelled corpus chooser on mobile, retaining result counts and desktop keyboard navigation. Group sharing and export actions in a mobile disclosure.
- Expose public corpus counts using the same membership rules as indexing, with optional site scope. The updated DRE theme and Visualizations module consume these definitions.

### Fixed

- Discard obsolete autocomplete responses after edits, clearing, submission or external query changes.
- Preserve server-rendered search fallbacks when a page chunk cannot load.

### Upgrade

Install the complete **DRESearch.zip** release asset, including vendor/ and every asset/dist/chunks file. Do not copy just the entry JavaScript/CSS or use GitHub's source archive as the installable module. Keep older hashed chunks available while replacing assets during rolling deployments. Upgrade the theme to 2.30.2 and Visualizations to 2.28.3, then regenerate visualization data. The release includes Composer's refreshed class map for the new count services.

## [1.20.3] - 2026-09-04

### Fixed

- **Typing in a search block's main field dropped characters.** The box keeps a
  local copy of the query and hands it to the parent only after a 250 ms
  debounce, so the `value` prop is a debounce behind the field the whole time
  someone is typing. The prop-to-local sync effect also read that local copy, so
  every keystroke re-ran it and rewound the field to the parent's stale value:
  typing `religion` on a publications block left `n`. The sync now depends on
  `value` alone, and ignores the parent echoing back a query the box itself just
  committed. The facet type-to-filter boxes were never affected — they own their
  state outright, which is why they always felt responsive.

### Changed

- **A search no longer buries the page it started from in browser history.** A
  block committed its query to the URL with `pushState`, so every 250 ms typing
  pause left a back-button step behind and escaping a search took as many Back
  presses as the visitor had hesitations. Typing and paging now replace the
  current entry; only a change of scope — a facet, a sort, a year window, a view
  — pushes a step worth going back to. The URL still carries the whole state, so
  links stay as shareable as before, and this is what the federated "Search all"
  page already did.

## [1.20.2] - 2026-09-04

### Documentation

- The publications corpus description said publications span "~10 type-specific
  resource templates". The cluster bibliography now spans **19**, on a
  non-contiguous id range (11-20, 24-32) that grows whenever a new upstream EP3
  type appears in ERef/EPub. No code change: the profile already scopes by
  `item_set_id` 29918 with `template_id: null`, which is exactly why nine new
  publication templates and 285 new publications needed no work here.

> Reindex `research_publications` after upgrading — the upstream harvest grew
> from 277 to 562 publications, and the Typesense collection is only as current
> as its last reindex.

## [1.20.1] - 2026-08-28

### Changed

- High-frequency search controls now meet the theme's 44px touch-target contract:
  both search fields and their clear buttons, the collapsed header search toggle,
  sort and view controls, export actions, copy-link action, federated-search clear
  action, and both pagination implementations.
- Compact corpus tabs remain deliberately exempt because expanding thirteen tabs
  would make the mobile selector substantially harder to scan.

### Internal

- Added a source-level regression test for the shared `--size-control-lg` contract.
- Corrected the package-lock root version, which had remained on 1.18.1.

## [1.20.0] - 2026-08-14

### Fixed

- **Dark mode is the theme's, not the operating system's.** Three components —
  `ResultItem`, `Sparkline` and `MapView` — branched on
  `@media (prefers-color-scheme: dark)` and `matchMedia` instead of the
  `[data-theme]` attribute the theme writes to `<html>` and `<body>` before first
  paint. A visitor on a system-dark machine who chose light got a light page
  carrying a dark-matter basemap, dark-tuned thumbnail filters and dark
  opacities; choosing dark on a system-light machine inverted the same three.
  They now follow the same switch as the rest of the client.
- **The map is part of the site again.** `MapView` painted clusters `#007a50`,
  points `#d57912` and every stroke and label `#fff` — raw literals no theme
  token could reach. Three consequences, all fixed: changing the brand colour in
  theme settings re-tinted the whole site except this map; the point colour was
  the raw Braun pigment rather than `--accent` (`#ca7210`); and the white stroke
  was the exact literal DRE-theme retired `--white` to prevent. Colour now
  resolves through a token bridge at paint time and re-resolves when the theme
  toggles, so the map follows both the toggle and the admin's brand colour.
- `FederatedApp` read `var(--danger, …)`, a token the theme has never defined, so
  its error border always painted the hard-coded `#b42318`. It reads `--error`.
- `Sparkline` read `var(--type-entity-term, …)`, which nothing anywhere defined.
  DRE-theme now publishes the entity-type colour family and this resolves.

### Changed

- **One rhythm.** Result text was set at `1.5` where the theme's `--leading-normal`
  is `1.6`, so a result list and a browse list on the same page, in the same
  family at the same size, had visibly different rhythm. All 34 hand-set
  line-heights now come off the `--leading-*` scale. (`line-height: 1` on the
  clear-button glyph stays — that is a reset, not rhythm.)
- **540 `var(--token, literal)` fallbacks now carry the theme's own values.**
  They had been written by hand and drifted into a second design system: `--muted`
  appeared as four different greys (none of them `#716a66`), `--text-xs` as four
  sizes all smaller than the 13px the token carries, and `--ink` resolved to two
  different inks depending on whether it was nested. None of it was visible in
  production — the token always wins when the theme is loaded — which is exactly
  why it drifted. The values are generated from DRE-theme's OKLCH source now, and
  the lint checks every one of them.
- **MapLibre comes from the vendored copy.** The client injected
  `cdn.jsdelivr.net` script and stylesheet tags at runtime and loaded Carto
  basemap tiles — two third-party origins on an EU-hosted site whose theme
  self-hosts its fonts specifically to avoid them, and a duplicate renderer
  whenever DRE Visualizations rendered on the same page. The loader now prefers a
  copy already on the page, then the same-origin copy DRE Visualizations vendors,
  and reaches the CDN only as a floor.
- Off-scale type is on the scale: `font-size: 1.25rem` in the search box (and six
  others) now read from `--text-*`. The two `em` sizes stay — those are
  deliberately relative to their parent, a different mechanism from the rem scale.
- `999px` pill radii read `--radius-full`; the export menu's raw `z-index: 30`
  reads `--z-dropdown`; its hand-set `80ms` transition reads `--transition-fast`.

### Internal

- `scripts/check-design-tokens.mjs` is now a thin config over
  `scripts/lib/token-rules.mjs`, vendored verbatim from DRE-theme so all three
  repositories run one rule set. The old script had four rules and no rem check,
  which is why `font-size: 1.25rem` sat in the search box, and it stripped
  `var(--x, …)` before applying any rule, which is why no fallback was ever
  checked. Four rules are new: fallback literals, `--leading-*`, the z-index
  scale, and `@media` widths against the shared breakpoint ladder.
- `scripts/design-token-allowlist.txt` records what is not yet converted, per
  rule per file. It is a backlog, not a set of exemptions: lines should only ever
  be removed. 50 lines today — 24 off-scale spacing, 16 px geometry, 8 `@media`
  widths off the ladder, 2 radii.
- New `src/svelte/lib/tokenBridge.ts`: prefers DRE-theme's `window.DRETokens` and
  falls back to an equivalent local probe, so the client still resolves tokens
  when mounted in a host without the theme.

## [1.19.2] - 2026-08-07

### Fixed

- Result cards broke apart on narrow screens wherever a click-to-filter value was
  long enough to wrap — worst on a publication's reference line, where the venue
  title was centred against the left-aligned text around it and stranded
  ` (eds.),` and `, pp. 25–48.` on lines of their own. The cause was the element,
  not the CSS: those values were `<button>`s, and a button is an atomic
  inline-block, so it cannot break across the line boxes of the sentence it sits
  in — a wide one claims the full column width, and the UA's `text-align: center`
  for buttons centres whatever it wraps internally. They are now `FilterLink`
  spans (`role="button"`, `tabindex="0"`, Enter/Space), which fragment like the
  text around them. A 375px-wide reference went from seven ragged lines to five
  flush ones. One shared component replaces six identical copies of the style, so
  every corpus is covered: research items (authors, place of origin, current
  location, language), publications (authors, editors, venue, publisher),
  projects (PIs), research sections (leaders), podcasts and videos (language).
  Frontend only — no reindex, no config.

## [1.19.1] - 2026-08-04

### Fixed

- Short queries under-reported their matches by up to 10×. Prefix search is on,
  so a one- or two-character query has to stand in for every token starting with
  it, and Typesense's default cap of four prefix expansions per token truncated
  the result set: on the research items corpus `k` found 137 of 1299 matches and
  `ke` 102 of 165. The truncation also interacted with `filter_by` — a narrower
  filter reaches deeper into the same candidate space — so a filtered search could
  report more hits than the unfiltered facet count claimed for that value. The
  pool is now 512 (`QueryBuilder::MAX_CANDIDATES`), applied to search,
  autocomplete, and every query derived from them (federated tab counts, export,
  map, union, facet recounts) — enough for `k` to reach all 1299. Longer queries
  are unaffected: `kenya`, `africa`, `islam` and `music` return exactly the counts
  they did before. It is also faster, because the default's escalating retry
  passes cost more than one wider pass — `k` went 415ms → 92ms and `africa` 37ms →
  3ms on the dev corpus. No reindex.

### Packaging

- First tagged release, so the module is now installable from a release asset
  (`DRESearch.zip` + its SHA-256) instead of a `git clone` plus a
  `composer install`. The release workflow additionally asserts the tag matches
  `config/module.ini`, and that the archive contains `Module.php`,
  `config/module.ini`, the built bundle and `vendor/autoload.php` while
  containing no dev tooling.
- Development files no longer leak into the archives. `.gitattributes` gained
  `export-ignore` rules — which is what governs GitHub's auto-generated "Source
  code" tarballs — and the release workflow's own exclude list was widened to
  match: `tests/`, `scripts/`, `.github/`, and the Node/PHPUnit/PHPStan/ESLint/
  Prettier/TypeScript config files are all out. `docs/` and `src/svelte` (the
  GPL sources for the compiled bundle) deliberately stay in.
- `LICENSE` now carries the verbatim GPL-3.0 text rather than a short notice, so
  the licence is machine-detectable; the copyright notice moved to the README.
- Added `CITATION.cff` (ORCID, affiliation, SPDX licence), wired into the
  existing CI version-consistency check so it cannot drift from
  `config/module.ini`.

## [1.19.0] - 2026-08-04

### Fixed

- Facets are multi-select again. Picking one Type emptied the Type list of every
  other option, so a checkbox group behaved like a radio group: a facet's own
  selection is part of the filter, leaving Typesense nothing else to count. Each
  refined facet is now recounted alongside the main search with its own clause
  lifted — every other filter still applies, so the numbers stay honest — and a
  selected value that no longer matches stays listed at zero rather than
  disappearing from the list it was ticked in. This lives in the shared query
  layer, so it holds for every corpus, every page block, and the federated page,
  with no configuration and no reindex. Unfiltered searches are unchanged: the
  extra pass rides along in the existing round-trip only when a facet is refined,
  and falls back to the plain search if it fails.

### Changed

- The federated page's corpus tabs wrap instead of scrolling sideways. Thirteen
  tabs measure ~1885px against a ~1236px column, so five of them — Genres,
  Languages, Locations, Subjects & tags and half of Organisations — sat behind a
  horizontal scrollbar. They now wrap to two rows on a desktop column (five on a
  phone, where the chips tighten), and read as pills so the active one is legible
  on any row. The count badge on the active pill lost its fill: on the filled pill
  any tint pushed the number under WCAG AA (4.0:1 dark, 3.3:1 light); outlined, it
  keeps the label's own 6.5:1 / 5.2:1.

## [1.18.2] - 2026-08-03

### Fixed

- Reindexing the Locations corpus failed outright: Typesense builds its geo
  index from the sort index, so it rejects a `geopoint` field declared with
  `sort: false` — the default for every config-declared display field. The
  generated schema now forces geopoint fields sortable, which is a property of
  Typesense rather than of any one profile's configuration.
- A failing corpus no longer hides its cause. The reindex-all summary reported
  only which corpora failed, leaving the actual Typesense message reachable only
  by digging through the per-corpus log lines; it now carries each reason.

### Added

- An integration test that creates every shipped profile's schema against a live
  Typesense, so server-side field-combination rules are caught in CI instead of
  mid-reindex, and a profile-schema guard rule for unsortable geopoints.

## [1.18.1] - 2026-08-01

### Changed

- Updated the supported Svelte 5, Vite 8, ESLint 10, TypeScript ESLint,
  Svelte Check, Prettier, and browser-global development toolchain releases.
- Regenerated the committed production bundle with Svelte 5.56.8 and Vite
  8.2.0.

### Security

- Refreshed transitive build dependencies to remove the reported
  `brace-expansion` denial-of-service and PostCSS source-map path-traversal
  advisories; `npm audit` now reports no known vulnerabilities.

## [1.18.0] - 2026-08-01

### Added

- Publication full-text search and a compact availability filter without sending
  full texts to browsers.
- Shareable list/gallery preferences, larger derivative-aware thumbnails, and a
  lazy clustered map for geocoded locations.
- A persistent result summary with shared removable scope chips, layout-matched
  reduced-motion skeletons, compact association sparklines, recent searches,
  slash-to-focus, copy-link, and zero-result suggestions.
- A server-side Typesense 30 union endpoint and federated All tab with mixed-card
  corpus handoff; the server-held API key remains private.
- Optional per-profile popular/no-hit analytics provisioning and an admin digest.
- A standalone profile/schema/client drift guard wired into lint, plus map, union,
  mapper, URL-state, thumbnail, and chip-model regression tests.

### Changed

- One shared reindex orchestrator now owns stopword provisioning, one/all profile
  rebuild wiring, and the non-fatal analytics follow-up.
- CI now runs PHP syntax, PHPUnit and PHPStan on PHP 8.2–8.5, plus frontend
  lint/type/tests/build, a committed-bundle check, and a live Typesense 30 union
  integration test.

### Deployment

- Reindex all corpora to populate union source markers plus the new publication
  full-text and location coordinate fields. Analytics additionally requires
  Typesense search analytics and a persistent analytics directory.

## [1.17.2] - 2026-07-30

### Changed

- Match highlights follow the DRE theme's renamed highlight token. The theme
  renamed `--dre-hl-bg` to `--highlight-bg` in v2.22.0 — it was the only token
  carrying a product prefix and an abbreviation, on the one token whose whole
  purpose is to be shared across theme, search and visualizations.
  `Highlight.svelte` now reads
  `var(--highlight-bg, var(--dre-hl-bg, <literal>))`, so a matched term keeps its
  wash against both the new theme and any instance still on 2.21.x. The
  `--dre-hl-bg` step can be dropped once every deployment is on ≥ 2.23, when the
  theme retires its deprecated alias.

## [1.17.1] - 2026-07-26

### Fixed

- Both reindex jobs crashed immediately with an undefined-method fatal on
  `getJob()`. Omeka's `AbstractJob` exposes the Job entity as the protected
  `$job` property and has no `getJob()` accessor, so "Reindex all corpora" and
  the per-corpus reindex both aborted before indexing anything.

## [1.17.0] - 2026-07-17

### Added

- Transactional rebuild state, per-profile advisory locks, unique staging
  collections, rollback generation tracking, safe retention, and cancellation.
- Strict per-document import gates and final count verification before alias
  promotion.
- Complete-or-fail exports with explicit cap metadata.
- Validated public request objects, stable error codes/request IDs, rate limits,
  caches, and server-owned block scopes.
- Incremental scope-exit deletion, dependency refreshes, batch/media/item-set
  events, and dirty-index reporting for bounded sync failures.
- Typed profile definitions, shared mapper normalization, strict URL/DOI
  handling, and operator-visible index status.
- Frontend cancellation, bounded paging, lossless URL state, accessible tabs and
  combobox IDs, runtime locale overrides, and safer downloads.
- PHPUnit, Vitest, accessibility, Typesense integration, CI, Dependabot, and
  reproducible release-package workflows.

### Changed

- Blank API-key submissions preserve the secret; clearing requires an explicit
  checkbox.
- Editor-authored introduction HTML is sanitized.
- Unknown profile names are rejected instead of falling back to the default.

### Security

- Browsers can no longer submit raw locked filters.
- Public endpoints enforce bounded schemas and never expose backend exceptions.
- Indexed external links are restricted to HTTP(S), with client-side defense in
  depth for legacy index documents.

## [1.16.0] - 2026-02-01

- Previous production release.
