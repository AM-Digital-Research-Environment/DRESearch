# Corpora per site

AMIRA is gaining sub-sites (ICDL, Liberia, World-making on Two Wheels, more to
come), some on hostnames of their own through DRE Site URLs. Each needs a
search without a code change or a release. Until now, a site's corpora were
declared in `config/module.config.php` (`'sites' => ['icdl']` on the ICDL
profiles), so every new sub-site was a release. This page is the design that
replaces it; [profile configuration](profile-configuration.md#corpora-of-one-site)
documents the config side.

## What a site searches

Every surface that spans corpora (the header bar, the results page and its
tabs, the merged stream, the per-site reindex) asks
`ProfileRegistry::forSite($slug)`. It answers, in this order:

1. **The site's own selection**, when an administrator has saved one under
   **Sites → *{site}* → DRE Search → Corpora on this site**: the corpora ticked
   there, with the site's own research items first when that box is ticked.
2. **Else the config**: the profiles whose `sites` names the slug, when some
   profile (active or dormant) names it. This is how ICDL keeps working on an
   install where nobody has saved a selection.
3. **Else the default pool**: the profiles that name no site (AMIRA's).

A **translation** of a site, a site of its own that the Internationalisation
module groups with it (`internationalisation_site_groups`), searches what its
original searches. When rules 1 and 2 have nothing for the site itself,
`ProfileRegistry::corporaSite()` looks for the first site of its group that has
a selection or is named by a profile, and answers with that site's corpora. A
selection saved for the translation itself wins. Membership of the group is all
that counts, never a slug, and without the module there are no groups and
nothing changes. AMIRA has neither a selection nor a claim, so its translation
gets the default pool by rule 3.

A site with a saved selection, or named by a profile, is a *claiming* site; the
cross-corpus endpoints then carry its slug (`?site=…`), and a request for a
corpus outside its set is refused (`profile_not_in_site`). The client sends the
slug from every site now; an unclaiming site's slug answers the default pool,
as no slug did.

A value corpus (`icdl_people`) is listed only beside its source corpus: its
cards open the source corpus filtered on the value, which must be a tab of the
same page.

### Where the selection lives

In Omeka's `site_setting` table, row `dre_search_corpora` of the site, as JSON:

```json
{"profiles": ["research_items", "research_people"], "own_corpus": true}
```

It is keyed by `site_id`, so renaming a site's slug, or giving the site a
hostname of its own, changes nothing; deleting the site deletes the row
(Omeka's foreign key). **Use the module's default** on the same screen deletes
the row, which hands the site back to rule 2 or 3. Profile names the config no
longer has are ignored.

The registry reads every site's row in one query when it is built (a search
call, a block, the admin, the indexer), joined to `site` for the current slug.
The header bar does not need it: it renders on every page, and only passes the
slug.

## A site's own research items

The generic corpus is "the research items of this site": the source scope of a
base profile (`research_items`: template 10) narrowed to
`item_site.site_id = <site>` by `SourcePredicate`, the rule the ICDL work
introduced as `site_id`. It is generated, not configured:

| | |
| --- | --- |
| profile name | `site_items_<site id>` |
| collection alias | `dre_site_<site id>_items_current` |
| kind, facets, fields, sorts | the base profile's (the shared research-item mapping) |
| `sites` | the site's current slug, so no other site lists it |
| label | `Research items`, or `label_beside_base` where the site also lists the base corpus |

`dre_search.site_corpus` in config sets the base profile, the label and the
alias pattern; `site_corpus: null` turns the feature off. The base profile's
`restricted_fulltext` is **not** inherited: discovery through a private text is
an operator's opt-in per corpus, and a generated corpus never widens it.

The site id, never the slug, names the profile and its collection, so its
generations, rebuild state, queue rows and analytics survive a slug change.

Scoping by the base profile's template, and not by membership alone, keeps the
corpus to records the research-item card can show. Liberia's site holds 1,180
public items, of which 487 are research items; the rest are the people,
organisations and authority terms they link to, which the default pool's own
corpora already search.

### In merged results

A site may list both its own corpus and the base corpus, which holds the same
records. The merged **All** list then searches the base corpus alone
(`ProfileRegistry::withoutContained()`), or each of the site's items would
appear twice. Otherwise the site's own corpus takes the base profile's place in
`federated.union_profiles`. The tabs keep both, under different labels.

### Lifecycle

- **Enable.** Tick *This site’s research items* and save. The corpus is
  marked dirty and then joins the registry, so public search leaves it out
  (`ReadinessGate` pauses a dirty profile) until **Reindex** builds it. The
  dirty mark matters on re-enabling too: while a corpus is off, no write queues
  work for it, so its old generation may hold a record made private since.
- **Index.** Like any corpus: `reindex_site`, the corpus's own button, or
  `bin/dre-search reindex site_items_4`. Saves queue work for it
  through `ScopeMatcher`, which reads the same predicate, so adding an item to
  the site (an item save with `o:site`, as MongoDB2OmekaS does) indexes it.
- **Bulk site membership.** Omeka's site **Resources** tab assigns items with
  SQL (`UpdateSiteItems`), firing no item event: reindex the site's corpus
  after changing a site's resources there.
- **Translate the site.** The records are the original's, so its translation
  follows the original's selection and its corpus, with nothing to index. Two
  cases differ:
  - *Duplicating* a site copies its settings, `dre_search_corpora` included. If
    *This site’s research items* was ticked, the copy has a corpus of its own
    that was never built: reindex it with
    `bin/dre-search reindex site_items_<new id>`, or choose **Use the module’s default** on the copy's
    DRE Search screen to follow the original instead.
  - The `dreSearchSiteItems` block searches the corpus of the site its page is
    on and does not follow the group. On a translation it renders nothing until
    that site has a corpus of its own.
- **Disable or delete the site.** The profile leaves the registry; no surface
  can name it, and the next minted search-only key no longer covers it. Its
  collections stay in Typesense, as on uninstall.
- **Block.** The layout **This site’s research items search**
  (`dreSearchSiteItems`) searches the corpus of the site whose page it is on, so
  one block works on every sub-site. It renders nothing on a site without one,
  and `BlockScopeResolver` resolves a block's profile from its page's
  `site_id`.

## Links

The item pages a card links to come from Omeka's router
(`url('site/resource', ['site-slug' => …, 'controller' => 'item'])`), not from
`basePath('/s/' . $slug . '/item')`, so they follow DRE Site URLs (a site on its
own host gets an absolute base on that host). The client joins `/{id}` onto
that base, and a value card's search link replaces its final `/item` with
`/dre-search`, the sibling route under the same site base. Nothing else in the
client builds a `/s/` path; the API stays at `/dre-search/api/*` on every host.

Typesense documents store ids, never page URLs: records link by `id` and
`*_ids`, and `thumbnail_url` is a root-relative file path (`/files/medium/…`),
served alike on every host. The only absolute URLs stored are external ones (a
publication's open-access PDF, a record's own `fabio:hasURL`), which do not
depend on where AMIRA is served. A change of host or prefix needs no reindex.

## Invariants kept

- **No browser → Typesense.** A generated corpus is one more alias behind the
  proxy, and the minted search-only key's scope follows the registry (a new
  alias list mints a new key). An operator-configured search key is not
  re-scoped: add the new alias to it, or a search of that corpus fails (the
  maintenance page lists the collections the key may search).
- **No half-built index.** A generated corpus rebuilds like any other: staging
  collection, verification, reconciliation with the same predicate, alias swap.
- **Stored data keeps working.** Saved blocks and their layout names, URLs and
  the config `sites` key are unchanged; a site nobody configures behaves as
  before. Blocks of a claimed corpus render on the sites the config names and
  on those that attach it; blocks of the default pool render everywhere, as
  before.
- **Isolation by `site_id`.** The selection is stored per site id, the generated
  corpus is scoped by `item_site.site_id`, and the cross-site guards (blocks,
  `searchAll`, the merged stream, admin reindexing) ask `forSite()`.
