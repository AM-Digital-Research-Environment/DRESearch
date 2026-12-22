# Operations runbook

## Health and rebuilds

Admin → DRE Search shows connectivity, live document count, generation state,
duration, attempted/imported totals, pending queue counts, and dirty markers. Reindex one corpus for a localized change or all corpora after a
mapping/schema upgrade.

Only one rebuild per profile runs at a time. A second job exits with the active
job identifier. Cancelling a job stops work at the next checkpoint and removes
its unpublished staging collection only after verifying that no alias points to it.
If alias verification is unavailable, cleanup preserves the collection for a later recovery run.

## Monitoring and the command line

`GET /dre-search/api/health` reports, without secrets or record ids, whether
Typesense is configured and reachable, each corpus' public state (`live`,
`hiding` pending records, or `paused`), the age of the oldest queued change,
whether the incremental worker is alive, and which key public searches use
(`search_key`: `search_only`, or `admin` when no search-only key is configured
and minting one failed). It answers `200` while Typesense is reachable and
`503` otherwise, so an uptime monitor can poll it; `search_key: admin` does not
change the status, since search still works, but a monitor should alert on it.

`bin/dre-search` operates the index from a shell, through Omeka's own bootstrap:

```sh
php modules/DRESearch/bin/dre-search status
php modules/DRESearch/bin/dre-search drain
php modules/DRESearch/bin/dre-search reindex research_items
php modules/DRESearch/bin/dre-search reindex --all [--allow-shrink]
php modules/DRESearch/bin/dre-search reindex --site=icdl
php modules/DRESearch/bin/dre-search sync-stopwords
```

`--site=<slug>` rebuilds the corpora of one site. Rebuilding a corpus also rebuilds
the value corpora read from it (`icdl_people` with `icdl_bibliography`).

The web job runner normally applies queued changes within seconds, and search
traffic restarts a stranded worker. Where that runner is unreliable, a cron line
guarantees it (a no-op when nothing is queued):

```cron
* * * * * www-data php /var/www/html/modules/DRESearch/bin/dre-search drain --quiet
```

## Edits made while the module is inactive

The module sees an edit through Omeka's write events, which it receives only
while it is active. Whatever is created, changed, deleted or made private while
it is deactivated (or waiting for its upgrade) queues no work, so the index
keeps the earlier state, a record made private included, once the module is
active again. **Reindex all corpora** after reactivating it. The same holds for
writes that fire no event: SQL run by hand, or an import behind Omeka's API.

## Synonyms and popular searches

`data/synonyms.json` holds a Typesense synonym set (`dre_synonyms`) of place
names spelled differently across languages and periods. Every search refers to
it by name, so an edit takes effect once the set is uploaded — **Sync stopwords
and synonyms** on the maintenance page, `bin/dre-search sync-stopwords`, or any
full reindex — without a rebuild. Until it is uploaded, searches run without it.

Popular searches in the empty search box are off by default. To offer them, set
in `config/local.config.php`:

```php
'dre_search' => ['popular_searches' => ['enabled' => true, 'min_count' => 5, 'limit' => 5]],
```

They come from the popular-query analytics, which need Typesense started with
`--enable-search-analytics=true` and a persistent `--analytics-dir`, then
**Provision analytics** on the maintenance page. A query becomes a candidate
when it has been run at least `min_count` times, found something, and is not
shaped like personal data (an e-mail address, a URL, five or more consecutive
digits). Raise `min_count` on a quiet site, where a handful of visitors'
queries would otherwise become candidates.

**Nothing is shown until an editor approves it.** Anyone can repeat a search
until it counts, and a query that matches one of its words still finds
something, so offensive text could pass the automatic checks. Under **Popular
searches** on the maintenance page, editors and administrators see each
corpus's candidates, most-run first, with how often each was run:

- **Approve** shows the query to visitors, in the spelling approved, for as
  long as it stays a candidate. Up to `limit` approved queries are shown,
  most-run first.
- **Hide** keeps the query off the list and out of the review queue. Hidden
  queries are listed under "Hidden queries".
- **Revoke** withdraws a decision; the query is back in review and not shown.

Case and spacing variants share one decision. A decision takes effect on the
next request: it clears the server's ten-minute cache of the list, though
browsers may keep their copy for up to five minutes. Decisions are stored per
corpus in the `dre_search_popular_moderation` table, which the 1.25.0 upgrade
creates empty. After upgrading, the list stays empty until an editor approves
queries. Twenty candidates awaiting review are listed per corpus at a time; as
you decide on them, the next ones appear.

## Failure triage

- `batch_import_failed`: inspect the bounded failed IDs/error summary, correct
  the mapper/schema mismatch, then rebuild.
- `document_count_mismatch`: compare the source query with import responses; the
  previous alias is still live.
- `source_count_mismatch`: the staging collection does not hold one document per
  public record in the profile's scope (records with a queued change aside), so
  a record was written without a queued change (an import behind Omeka's API, a
  lost event). The previous alias is still live; rebuild again, and check the
  profile scope if it persists.
- `rebuild_locked`: find the active job in Admin → Jobs before retrying.
- **Records hidden from public search**: their changes are queued and the worker
  applies them within seconds. If the oldest pending change keeps ageing, check
  **Admin → Jobs** for a failed `DrainSearchChanges` job; search requests restart
  a stranded worker after two minutes, and **Retry pending changes** does so now.
- **Public search paused** with pending changes: more than
  `pending_exclusion_limit` records are waiting (a bulk sync); it resumes as the
  worker catches up. With a dirty marker: dependency capture failed or visibility
  rules changed — rebuild fully.
- `documents_rejected`: Typesense refused the listed records (a schema violation
  in the source data). They are out of search until fixed and saved again.
- `document_count_mismatch` with "Refusing to promote": the rebuild would keep
  less than half of the live documents. Check the profile scope; if the drop is
  intended, rebuild with **Allow a smaller corpus**.
- Public errors include `X-Request-ID`; correlate it with the server log.

## Backup and rollback

Omeka/MySQL remains the source of truth. Typesense indexes are disposable, but
the immediately previous module-owned generation is kept. To roll back manually,
point the alias at `previous_collection`. Never delete collections by prefix.

## Secrets

A key saved in **Modules → DRE Search → Configure** takes precedence over the
`TYPESENSE_API_KEY` environment variable; the form lists where each connection
value in effect comes from. Prefer environment variables in production and keep
the saved field empty. A blank admin API-key field leaves the stored value
unchanged; the clear checkbox removes it. Rotate the Typesense key at the server
and module together.

That key is the admin key: indexing, rebuilds, health, analytics and the
maintenance page use it. Public searches use a second key that Typesense lets
do only `documents:search` on the profiles' collection aliases:

- **Your own.** The form's optional **Typesense search-only key** field
  (setting `dre_search_typesense_search_key`) takes precedence over the
  `TYPESENSE_SEARCH_API_KEY` environment variable. It behaves like the admin
  field: a blank field keeps the stored key, its own checkbox clears it. Create
  it in Typesense with the `documents:search` action only, on the scope the
  maintenance page prints (each alias anchored: `^dre_research_current$`, …).
- **Minted.** With neither, the first public search creates one with the admin
  key, described "DRESearch public search-only key (auto-created)", and keeps
  it in the setting `dre_search_minted_search_key_<hash of its scope>`; a
  changed alias list mints a new one. A minted key Typesense refuses (deleted
  by hand, a reset volume) is forgotten, and the next search mints another: to
  rotate it, delete it in Typesense.
- **The admin key**, as a fallback. If minting fails (the admin key may not
  create keys, Typesense is down), the failure is logged and kept in
  `dre_search_search_key_failure`, public search runs with the admin key, and
  the next attempt waits five minutes.

**Admin → DRE Search → Public search key** shows which of the three public
search uses and what Typesense lets it do. It warns when Typesense cannot be
asked, when the minted key is gone (a new one comes with the next search), when
no single key matches the configured one, and when the key may do more than
search. Uninstall revokes the keys the module minted (matched by their value
prefix and description, so never one of yours) and deletes their settings; if
Typesense is unreachable then, the key stays in Typesense.

## Translations

`language/template.pot` holds every interface string: the server's, the corpus,
facet and sort labels of `config/module.config.php`, and the search client's.
`language/fr.po` is the French, and `language/fr.mo` its compiled form, the only
one Omeka loads; both are committed and the release zip must carry the `.mo`.
Omeka serves the PHP strings from it and, through
`window.dreSearchTranslations`, the client's. Record metadata and facet values
are the records' own and are never translated.

After changing a string, or `fr.po`, run `npm run i18n`: it writes the template,
the client's table and every `.mo` (no msgfmt needed). `npm run lint:i18n` fails
on a stale template or `.mo`, a missing translation, a lost or invented
placeholder (`%s` or `{n}`) and French spacing or apostrophes. The wording
follows DRE-theme's `docs/GLOSSARY-FR.md`. For another language, copy the
template to `language/<locale>.po` and translate it. Its `Plural-Forms` must
be the one in Omeka core's catalogue for that locale, or be left out: all
modules share one text domain, and Laminas refuses to merge two plural rules.

A label shown from the API (the corpus names in the header bar's suggestions and
on merged results) is translated into the language of the site that asks, read
from that site's `locale` setting: the API's routes belong to no site.

The stopword set stays English (`data/stopwords.json` says why).

## Upgrading to 1.22.x

Upgrade from 1.21.x straight to **1.22.1** or later. The 1.22.0 migration looked
up module services that Omeka does not register while a module awaits its
upgrade, so Omeka's upgrade button failed and left the module inactive. If a
site is stuck on 1.22.0 in "needs upgrade", installing 1.22.1 and pressing
**Upgrade** again completes it; the migration is idempotent.

Install the complete DRESearch.zip (Composer dependencies and compiled assets
together), then run Omeka's module upgrade. The migration adds the durable queue, shared cache and
dirty-revision column and marks all profiles dirty. Select **Reindex all corpora**
before reopening search: older generations can contain private metadata that the
new mapper now excludes. Pending changes are replayed into the new generations.

The background job runner must be operational. Inspect failed jobs under
**Admin → Jobs** and use **Retry pending changes** after fixing connectivity.
While the worker is stopped or Typesense is unavailable, the changed records are
hidden from public search (the whole corpus pauses beyond
`pending_exclusion_limit`). Direct SQL imports bypass Omeka events and must be
followed by a full rebuild. A first build is required for every enabled profile.

## Upgrading to 1.23

The migration adds the worker lease table and the rejected-records column; no
rebuild is needed. Retired generations older than the rollback target are now
deleted at the next promotion (`retention_days` 0); set it in local.config.php to
keep them longer.

Guzzle limits connection establishment to 2 seconds and each request to 10
seconds; automatic SDK transport retries are disabled. Queue jobs provide the
retry boundary for writes. Large installations should measure import batch time
before changing these limits.

Rollback collections may predate privacy edits. Rebuild from current Omeka data
before using an older generation after visibility changes. The module does not
rewrite retained historical collections.

## Upgrading from 1.32

No migration and no new table; saved blocks keep working, since the twelve
stored layout names are unchanged.

- **Reindex** People, Organisations, Research items, Genres, Languages,
  Locations and Subjects & tags (or **Reindex all corpora**). Labels are now
  trimmed and a whitespace-only value is no label, so a facet value indexed
  with stray spaces, or blank, goes only when its corpus is rebuilt. Search
  works meanwhile.
- Public search moves to a search-only key by itself (see [Secrets](#secrets)).
  Check **Public search key** on the maintenance page: if the admin key may not
  create keys, configure a search-only key, or public search keeps running with
  the admin key.
- A rebuild can now refuse promotion with `source_count_mismatch` (see
  [Failure triage](#failure-triage)).
