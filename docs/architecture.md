# Architecture

DRE Search is an Omeka S module with three boundaries:

1. The indexer reads Omeka records from MySQL, maps them into profile-specific
   Typesense documents, and publishes only a verified complete generation.
2. The PHP proxy validates anonymous requests, injects visibility and the
   server-side scope (a saved block's locked filter, or a research project's
   records for the item-page Project records block), calls Typesense with a
   server-held search-only key, and normalizes output.
3. The compiled Svelte client consumes only the module API. It never talks to
   Typesense directly.

Each corpus is a typed profile. Its source scope, collection alias, facets,
fields, date model, and sorts form the contract shared by schema generation,
mapping, validation, and UI bootstrap. Which corpora a site searches is a site
setting where an administrator saved one, else the config; a site may also have
a generated corpus of its own research items ([corpora per site](site-corpora.md)).

## Indexing and visibility

`OmekaSourceRepository` reads public resources, public values, public link targets,
and public media. It resolves property IDs before loading values, through one
`PropertyResolver` per run (shared with the scope matcher and the authority
lookups; prefix and local name matched as columns, every answer remembered). Cached Omeka
resource titles can originate from private values, so title reads choose the
first public value of the template title property (or dcterms:title).
The one exception is opt-in: a profile's `restricted_fulltext` policy reads a
private full text of public records in named item sets into `restricted_text`,
which `DocumentAssembler` lays onto the document, `QueryBuilder` searches last
and drops from every payload, and `ResponseNormalizer` returns only as one
capped excerpt ([profile configuration](profile-configuration.md#restricted-full-text)).
`MapperRegistry` (the one kind → mapper map, which profile validation also reads)
and `DocumentAssembler` share mapping and batch loading between
full rebuilds and incremental work. Authority lookups are reused within a batch.
People and organisations share one mapper, `ReverseLinkMapper`, which the term
corpora build on; every mapper reads labels through `ValueBag::labels()`
(linked title, else the literal, trimmed, a blank one dropped).

## Rebuild lifecycle

`building → verifying → live` is the successful path. MySQL advisory locks
serialize rebuilds and queue workers per collection alias. Every run owns a
unique staging collection recorded in `dre_search_generation`. Rejected imports
or a count mismatch prevent promotion. The queue is replayed into staging before
cutover, without acknowledging work; the new live generation then drains it.
After the replay the staging collection is reconciled with the source: the
profile's scope is counted in SQL by the scan's own `SourcePredicate` and must
equal the documents stored, both sides leaving out the ids still queued (as
IwacSearch reconciles its per-type counts). A mismatch is checked once more after
another replay, then refuses promotion as `source_count_mismatch`.
Changes arriving during either pass remain queued until their exact revision is
successfully applied. A dirty marker raised after the build started is retained.

A rebuild waits up to 60 seconds for a drain to release the profile lock, and up
to two minutes for a starting Typesense to finish loading. Promotion is refused
when the new generation holds less than `min_retained_ratio` (half) of the live
one, unless the operator allows a smaller corpus.

Every collection, document and alias call of the indexer goes through one
injectable class, `CollectionOps` (create and count collections, import and
delete documents, read and promote an alias; the stopword, synonym and
analytics syncs keep their own calls), which the unit tests drive against an
in-memory Typesense (`tests/phpunit/Support/Typesense`). It verifies the target after an
ambiguous alias PUT. Cleanup checks every alias before deleting an owned
collection and preserves collections when that check fails. The previous
generation is retained for rollback; older, unaliased, module-owned generations
are deleted at the next promotion (or after `retention_days`).

## Incremental lifecycle

Omeka item and media post events contain entities before representations are
built. The listener accepts both forms, captures dependencies before updates or
deletes, and refreshes the union of former and current relationships. Incoming
two-hop links cover authority hierarchies; media changes refresh their parents
and dependants. Item-set deletion and resource-template deletion queue the
affected items; a template update queues them only when it changes what the
indexer reads from the template (its title property or an alternate label),
so saving a template's description queues nothing. Omeka's batch operations fire the per-resource events for every
id, so batch events are not observed separately.

Work is queued only for the profiles whose source scope holds each item
(`ScopeMatcher`, the same `SourcePredicate` the indexer uses, one `UNION ALL`
query). Scope is captured before a destructive write as well as after it, so a
deleted, re-templated or descoped item still reaches the profile that indexed it.

`dre_search_change` deduplicates work by profile/item with random revision tokens.
Omeka writes only SQL work. A single coalesced worker drains it, coordinated by
one `dre_search_worker` lease row: a producer records the request and dispatches
a `DrainSearchChanges` job only if no live worker holds the lease; the worker
loops until no request arrived during its pass. Long CLI processes (imports)
wake it every 30 seconds rather than only at exit. A failed pass holds the lease
for one stale window (2 minutes) before another attempt, so an outage costs one
retry per window rather than one job per save. Workers import at most 100
documents per batch, remove out-of-scope/deleted/private records and acknowledge
only the revision they read. A document Typesense rejects is removed from the
live index (fail closed), acknowledged, logged with Typesense's reason and listed
on the admin page, so it cannot hold the queue. Incremental batches resolve only
the authorities they link to. `ChangeApplier` is that apply step, and the same
code serves a rebuild's replay (where a rejection stops the promotion instead)
and its drain after promotion.

## Public availability

`ReadinessGate` decides per profile, in one SQL round trip per public call. Ids
with queued changes are excluded from every query (`id:!=[…]`), so a stale copy
— possibly showing metadata that was just made private — is never served while
the rest of the corpus keeps answering. Above `pending_exclusion_limit` (250) or
with a dirty marker (unknown impact, e.g. a failed dependency lookup) the profile
pauses; federated endpoints then leave that corpus out instead of failing. A
queue whose oldest row is older than two minutes wakes a worker through the same
lease, so a failed dispatch heals without operator action.

## Search execution and caching

`SearchProxy` orchestrates each public call and keeps what they all share:
validation and saved scope, the readiness gate, the circuit breaker, the MySQL
cache and the logging. The work is in small classes: `QueryBuilder`
(parameters), `SearchExecutor` (transport), `FacetRecount` (multi-select
facets), `BulkPager` (the export and map pulls, which fail closed when a page
comes back short), `ResponseNormalizer` (the public JSON shapes, highlights and
the suggestion subtitles each profile configures) and `HealthReport`.

`QueryBuilder` builds every mode from one matching core: the query and its
fields, the filter (visibility, pending-change exclusions, saved scope, facet
selections, years), the sort, recall and time bounds, and the stopword and
synonym sets. Counts, exports, maps, facet recounts and union entries add only
what they render, so they match exactly what the live search matches and a
parameter added to the results page cannot reach them by accident.

`SearchExecutor` applies the same missing-stopword fallback to normal, facet,
count, map, export and union searches. Full-text snippets use explicit
`highlight_fields` even when full document bodies are excluded. Facet search is
a bounded server query that removes only its own user filter; public visibility,
saved block scope, text and other filters remain enforced.

All searches are sent as `multi_search` POST requests: the collection search
endpoint is a GET, and Typesense rejects query strings over 4,000 bytes, which a
long non-Latin query or an exclusion list exceeds. Queries recorded for analytics
keep the GET endpoint while they fit.

Count, year and first-page caches live in MySQL across PHP workers. Keys include
connection identity and profile configuration. Epoch changes on enqueue, replay
and promotion invalidate existing entries and prevent late fills from reviving
stale results. Cache failures degrade to uncached queries.

Every surface gets its client bootstrap from one builder,
`View\SurfaceBootstrap`: the thirteen page blocks (one `SearchBlock` class, bound
per stored layout name by `Settings\BlockProfiles::LAYOUTS`), the Project
records block and each tab of the federated page. A page block, and the Project
records block, render their first page on the server so the block paints at
once. That page is cached for two minutes, keyed also by the resolved saved
scope and the readiness gate's exclusion list, so a queued or applied change
misses it; only an available answer is stored. A block renders no first page
when the URL already carries its own state (`b{id}.q`, `b{id}.f.*`, a sort, a
year window or a later page; `Search\SearchStateQuery`): the client fetches
that state instead. The federated page reads every corpus's year span
in one request with one gate and one cache read, and the header search bar is
built from the connection settings alone, without the search proxy.

## Keys

The admin key (`TYPESENSE_API_KEY` or the config form) serves indexing,
rebuilds, health, analytics provisioning and reading, and the maintenance page.
Public collection searches run with a key Typesense lets do only
`documents:search` on the profiles' aliases, anchored (`^dre_research_current$`
…), so retained generations and analytics collections stay out of its reach.
An operator can configure one (`TYPESENSE_SEARCH_API_KEY` or the config form);
otherwise `TypesenseSearchKeyProvider` mints one with the admin key on the first
public search, under a MySQL advisory lock with a fresh read of its settings
slot, and keeps it in a slot named after its scope, so a changed alias list
mints a new key. If minting fails it is logged, the admin key serves, and the
next attempt waits five minutes. A minted key Typesense refuses (401) is
forgotten and replaced on the next request. The maintenance page shows which
key is in use and what Typesense lets it do; uninstall revokes the minted key.
No key reaches the browser.

The key lives in Omeka settings: an operator's in
`dre_search_typesense_search_key` (secret like the admin key's, never echoed
back into the form), a minted one in `dre_search_minted_search_key_<hash of its
scope>`, and the last failed mint in `dre_search_search_key_failure`. The
popular-searches list and the health probe keep the admin key: the analytics
collections are outside the search-only key's scope, and health is not a
collection search.

## Federated, map, and analytics extensions

The server-side proxy also owns two bounded read models. Typesense 30 union
search merges a curated set of collection aliases into the federated All tab;
source markers stored on each document select the safe client card and support
handoff to its corpus. Location maps page through at most 1,000 matching
documents carrying a validated `geopoint`; MapLibre loads only after the user
selects Map. It prefers a copy already on the page, then the one
DRE-Visualizations vendors same-origin (`window.RV_LIBS`), and only then
jsDelivr (pinned to the version DRE-Visualizations vendors, 6.20.0). MapLibre 6
is ES modules only, so each copy is imported; the CDN's entry and worker modules
are fetched with Subresource Integrity hashes and run from `blob:` URLs, because
an `import()` cannot carry a hash itself. A host whose Content Security Policy
forbids `blob:` scripts should serve the vendored copy.

`ReindexOrchestrator` is the single construction path for one/all rebuild jobs:
it provisions stopwords, rebuilds profiles, and then attempts optional per-profile
analytics rules. Analytics destination collections are persistent and outside
the versioned alias-swap lifecycle.

Only deliberate main-query changes enable Typesense analytics. Internal counts,
facet requests, map pulls, exports and suggestions explicitly disable capture.
An ephemeral browser-page identifier separates proxy users without sending IPs,
account IDs or persistent cookies. Merged searches are not attributed to an
individual corpus's analytics rule.

## The client

A search surface (`App.svelte`, or `FederatedApp.svelte` for the results page)
owns its state — query, filters, sort, page, year window, view — and keeps it in
the URL (`lib/urlState.ts`). What that state fetches lives in tested modules:
`lib/searchResults.svelte.ts` (results and the map's geo-tagged set) and
`lib/federatedResults.svelte.ts` (the merged list, the active tab, the tab
counts); the block box and the header bar share one combobox,
`lib/typeahead.svelte.ts`. The rules they carry:

- The latest request wins. A newer request aborts the older one, and a sequence
  ticket (`lib/transport.ts`) drops any answer that arrives anyway.
- Every request has a deadline: 15 seconds, 30 for the export and map pulls. A
  request that runs out of time shows the failure state with **Try again**; a
  superseded one stays silent.
- The server-rendered first page is adopted only when it answers the state the
  URL seeded (`lib/initialState.ts`); otherwise the surface fetches.
- A burst of typing is one history entry: the first commit pushes, the commits
  within 1.5 seconds of each other replace it.
- The results live region speaks only settled results, after 600 ms of quiet,
  with the count's plural chosen by the page locale (`Intl.PluralRules`).

## Typesense API references

The implementation and integration tests target Typesense 30.2. The October 2026
review checked the official [search API](https://typesense.org/docs/30.2/api/search.html)
for explicit excluded-field highlights, `enable_highlight_v1`, `facet_query` and
`enable_analytics`; the [analytics documentation](https://typesense.org/docs/30.2/api/analytics-query-suggestions.html)
for anonymous user separation through `x-typesense-user-id`; and
[collection aliases](https://typesense.org/docs/30.2/api/collections.html#using-an-alias)
for generation publication. Transport deadlines are configured on the injected
Guzzle client, rather than relying on unsupported SDK timeout options.
