# Public API

All endpoints return JSON and `X-Request-ID`. Search, facet, export, map, union
and federated search accept POST `application/json`; suggestions accept bounded
GET or POST parameters.

- `POST /dre-search/api/search`: one profile's hits and facets.
- `POST /dre-search/api/facet`: values of one sidebar facet matching
  `facet_query`, under the current query and the other filters.
- `POST /dre-search/api/export`: complete citation fields up to 1,000 hits.
- `POST /dre-search/api/map`: up to 1,000 geocoded hits of a location profile.
  Export and map are all or nothing: when a page of the pull comes back short,
  they answer `503` rather than a partial file or map.
- `GET|POST /dre-search/api/suggest`: one profile's title suggestions.
- `GET|POST /dre-search/api/suggest-all`: grouped suggestions across profiles.
- `GET /dre-search/api/popular?profile=…`: up to `popular_searches.limit`
  popular queries for one profile (`{"queries": [...]}`). It lists only
  queries an editor has approved (see [Search analytics](#search-analytics)),
  and is always empty unless `popular_searches.enabled`. Cacheable for five
  minutes.
- `POST /dre-search/api/search-all`: active results and optionally cached
  per-corpus counts.
- `POST /dre-search/api/union`: one merged result stream across the configured
  `federated.union_profiles`.

`suggest-all`, `search-all` and `union` take an optional `site` query parameter,
a site slug. A site that some profile claims (`sites`, see
[Corpora of one site](profile-configuration.md#corpora-of-one-site)) is answered
from its own corpora only; any other value, or none, from the corpora no site
claims. The page's endpoint URLs carry it.
- `GET /dre-search/api/health`: the monitoring probe, `200` while Typesense is
  reachable and `503` otherwise (see the
  [operations runbook](operations.md#monitoring-and-the-command-line)).

The server runs the collection searches behind these endpoints with a
search-only Typesense key ([Keys](architecture.md#keys)); no key reaches the
client.

Requests are strict: unknown keys, profiles/fields, unsupported sorts, oversized
bodies/queries, invalid UTF-8 and out-of-range paging are rejected. Filter
values are matched literally, so a value Typesense would reinterpret (a trailing
`*` or `\`, a backtick anywhere, or one wrapped in double quotes) is refused. Raw `locked_filter`
input is not accepted. `filters` takes a profile's sidebar facets and its
filterable display fields; on research items that includes `project_id_s`, the
project's item id as a string (`{"project_id_s": ["1797"]}`), the stable
counterpart of the title in `project_s`.

## Scope

A request may name one server-side scope, which narrows every query it runs
and which the client cannot weaken. Search, facet, export, map and the
search-all active corpus read it from the JSON body; `suggest` from the query
string or form.

- `block_id`: a saved page block. The server resolves its locked filter and
  checks that the block's layout matches the profile. A locked filter whose
  parentheses or backticks do not balance, that names `is_public`, or that
  contains a backslash anywhere is refused when the page is saved, and again
  at search time for a block stored before a rule existed.
- `scope_item`: a research project's item id, sent by the item-page **Project
  records** block. Valid only with `profile: "research_items"`. The server reads
  the item through the Omeka API as the current user (a private or absent item
  is not found), requires it to be a project (resource class `foaf:Project`, or
  membership of the profile's `project` authority item set), and filters on
  `` project_id_s:=`<item id>` ``, the field the indexer fills with each
  record's project item id (since 1.35.0). Before 1.38.0 it filtered on the
  project's title, which merged same-titled projects and gave no scope for a
  title Typesense cannot match literally.

An unusable scope answers `400` with `invalid_block_scope` — the same code and
message for an absent block or item, a private item, an item that is not a
project and a profile the scope does not belong to, so the
answer reveals nothing about which ids exist. Sending both `block_id` and
`scope_item` answers `400` with `conflicting_scope`: two scopes are refused,
never combined.

## Availability

Records whose changes are still queued are left out of every response until
the background worker applies them. A corpus with more queued changes than
`pending_exclusion_limit`, or awaiting a full rebuild, answers `503` with
`backend_unavailable`; federated endpoints leave such a corpus out instead
(`union` then reports `"partial": true`, and the results page says so). A search
Typesense stopped at its time limit carries `"cut_off": true`: its `found` is a
lower bound, and it is not cached.

A facet value may carry `"count": null`: it is selected, but lies outside the
top values the server recounted, so its number is unknown (never zero).

## Restricted full text

Where a profile's `restricted_fulltext` policy names item sets, a `search` or
`union` hit found by a word of its private full text carries one excerpt of it
under `_highlights.restricted_text` (a one-element list, match marked with the
usual sentinels, at most 200 characters). No document, export row, map point or
suggestion ever carries the text itself or a longer piece of it, and a browse
(empty `q`) returns no excerpt. The policy, and what excerpts cannot protect
against, are described in
[profile configuration](profile-configuration.md#restricted-full-text).

## Search analytics

A `search` request with `"record_query": true` and a 32-hex `analytics_id` is
counted in the corpus's popular-query and no-hit analytics. The search client
sets it once per new query, with one random id per page load. Neither field is
authenticated. Any client can set the flag on every request, with a fresh
`analytics_id` each time, so anyone can inflate the counts within the rate
limit. A query that matches only one of its words still finds something, so it
is not kept out as a no-hit query either. The counts are hints, not
measurements.

That is why `popular` is moderated. The automatic checks (run at least
`min_count` times, found something, nothing shaped like personal data) only
make a query a candidate. It reaches visitors once an editor approves it on the
maintenance page. Revoking or hiding it takes effect on the server's next
request, though browsers and proxies may keep a copy for up to five minutes.

## Errors

```json
{
  "available": false,
  "error": {
    "code": "invalid_filter",
    "message": "A filter field is not available for this profile.",
    "request_id": "…"
  }
}
```

| Status | Meaning                                                                              |
| ------ | ------------------------------------------------------------------------------------ |
| 400    | Invalid request (the `code` names the parameter)                                     |
| 405    | Wrong HTTP method                                                                    |
| 413    | Body over 64 KiB                                                                     |
| 429    | Rate limited; `Retry-After` gives the seconds to wait                                |
| 500    | `internal_error`: a server-side fault, worth reporting with its `request_id`         |
| 503    | `backend_unavailable`: Typesense is unreachable or the corpus is paused; retry later |

Requests per minute per client are configurable under `dre_search.rate_limits`;
federated requests with counts and the cross-corpus suggestions count as more
than one request. Behind a reverse proxy that PHP sees as the client, list it in
`rate_limits.trusted_proxies` so `X-Forwarded-For` identifies the visitor.

Backend exception text is logged server-side and never returned publicly.
