# Search profile configuration

Profiles live under `dre_search.profiles` and may be overridden in Omeka's
`config/local.config.php`.

The registry checks these invariants:

- profile names and Typesense fields are identifiers;
- collection aliases are unique;
- `template_id` or `item_set_id` defines the primary source, except on an
  `optional` profile, which waits dormant until one is set, and a `value`
  corpus, which takes its source's (see [Corpora of one site](#corpora-of-one-site));
- `query_by` contains only indexed base, facet, or display fields, never
  `restricted_text` (see [Restricted full text](#restricted-full-text));
- date modes are `none`, `single`, or `range`, and dated profiles name a source
  property;
- display field types are supported;
- custom/count sorts reference display fields marked `sort: true`;
- the default sort is exposed by the profile.

Facet definitions need a source `property`, or `derived: true` when the mapper
computes the value. `index: false` is for payload-only fields and cannot be
faceted, sorted, or search-only. `search_only: true` indexes large text such as a
transcript but excludes it from returned documents.

The line under an autocomplete suggestion's title comes from the profile's
kind (`SearchProfile::SUBTITLE_DEFAULTS`: a project's section and years, a
publication's first author, else editor, else type, and its year, …). A profile
may set its own with `suggest_subtitle`: a list of parts, joined with "·", each
a field or `a|b` alternatives (the first with a value wins; a list field gives
its first value). The token `year_range` gives a range corpus's years
(`year_start`, or `year_start–year_end`):

```php
'suggest_subtitle' => ['author_ss|editor_ss|type_s', 'year'],
```

A part naming a field the corpus does not store is refused, as is an empty
part.

A profile whose records have no type property may type them by resource class
with `class_types`, a map from class term to label:

```php
'class_types' => ['fabio:Essay' => 'Essay', 'fabio:Poem' => 'Poem'],
```

The reindexer then reads each record's class, and the mapper stores the label
in `type_s` (a `derived` facet). A class missing from the map gives no type.
The `term` kind reads it too, as an override: a mapped class replaces the type
the record's `dcterms:type` gave it, and any other class keeps that type.

`extra_sources` folds records of another template or item set into a corpus.
Each entry names a `template_id` and/or `item_set_id` and may narrow it:

- `require_property`: only records with a public value for that property (the
  Locations corpus takes the institutions that carry `geo:lat`);
- `require_linked_by`: only records that a public value of a public record
  links to, through one of a rule's `properties`, from its `from_template` or
  `from_item_set` (each rule needs one of the two). The rules have the shape of
  `reverse_links` counts, so a corpus that gates on the links it counts never
  indexes a record whose counts are all zero;
- `corpus_count: false`: leave the source out of the public corpus count
  (`CorpusCounts`, the home banner), when its records are counted under a
  corpus of their own.

```php
'extra_sources' => [[
    'item_set_id'       => 18,
    'require_linked_by' => [['properties' => ['dcterms:subject'], 'from_template' => 10]],
    'corpus_count'      => false,
]],
```

A `require_linked_by` source's membership changes when another record is
saved, so before every item update or deletion the write listeners capture
which link-gated corpora hold the items it links to.

A publication profile may name a `fulltext_source`: a `property` and an http(s)
`url_prefix`. The first value of that property under the prefix marks the record
`has_fulltext: "Yes"` and is returned as `fulltext_url_s`, the card's **Full
text** link. AMIRA reads EPub Bayreuth permalinks off `bibo:uri`, because a
record there carries an open-access PDF. Without `fulltext_source`, any record
with extracted text (the `fulltext` display field) is flagged instead.

## Restricted full text

A profile may let visitors find records through a full text they may not
read: a **private** value approved for public discovery and limited quotation,
such as the OCR text of ILAM's _African Music_ articles (item set 27724, private
`bibo:content`, under the journal's copyright). It is the one exception to the
rule that the indexer reads only what an anonymous visitor may see, so it is
off unless an operator names the collections it covers:

```php
// config/local.config.php
return [
    'dre_search' => [
        'profiles' => [
            'research_items' => [
                'restricted_fulltext' => ['item_sets' => [27724]],
            ],
        ],
    ],
];
```

The shipped `research_items` profile declares the block with `property:
bibo:content` and no item sets. With item sets named:

- **Eligibility.** A record contributes text only when the record is public and
  in one of `item_sets`, and only its first non-empty **private** literal of
  `property` (`OmekaSourceRepository::loadRestrictedTexts()`). Private records,
  other private values, linked or URI values, a public value of the property and
  every record outside the listed sets stay out of the index.
- **Search.** The text is indexed as `restricted_text` and searched last in
  `query_by`, after every metadata field. Corpus searches, block scopes, the
  item-page **Project records** block, the federated tabs and the union stream
  all share the same matching, so a word found only in the text finds the record
  in each. Autocomplete stays on titles and never quotes the text.
- **Excerpts.** A hit whose text matched carries one excerpt,
  `_highlights.restricted_text[0]`: the sentence around the first match when it
  is at least 40 characters long, else whole words around it, whitespace
  collapsed, never more than 200 characters
  (`ResponseNormalizer::RESTRICTED_EXCERPT_MAX`), cut at the server. Typesense
  is asked only for a windowed snippet of this field, never its full value.
  The card shows it under **Matched in restricted full text** with the note that
  the complete text is not publicly accessible; the result opens the public item
  page, which does not show the text. A browse (no query) has no highlights, so
  no excerpt.
- **Payloads.** `restricted_text` is dropped from every returned document
  (search, union, export, map) whatever the profile says, so an index built
  under a policy since removed still never returns it; the response normaliser
  and the export drop it again.

The schema declares `restricted_text` whenever the profile has the block, even
with no item sets, so a collection built by 1.34.0 or later can be enabled
without a schema change. **Reindex the corpus** after changing `item_sets`:

- Naming a set reads its texts only at the next rebuild (or as each record is
  saved). Before that, a live collection built before 1.34.0 lacks the field,
  and the corpus's searches fail until the rebuild is promoted.
- Emptying the list stops matching and excerpts at once, since the field leaves
  `query_by`; the rebuild then removes the stored texts.
- Removing one set while others stay listed takes effect only at the rebuild:
  until then the records of the removed set can still be found, and quoted, by
  their stored text. To withdraw a collection at once, empty the list first,
  rebuild, then name the remaining sets again.

Editing, removing or making public a text, or moving a record out of a listed
set, is an Omeka write: it queues the record like any other change, the
readiness gate hides it until the worker has reapplied it, and the shared
first-page cache moves on.

**What a snippet does not protect.** Each excerpt is short, but a determined
visitor who already knows part of a text can request one phrase after another
and stitch excerpts together; the search rate limit (`rate_limits.search`)
slows this down without preventing it. Name a collection only when its rights
allow a public search to quote short passages of it, and keep texts whose words
alone must stay confidential out of every listed set.

## Corpora of one site

An administrator can choose which corpora a site searches, and give it a corpus
of its own research items, under **Sites → *{site}* → DRE Search**, with no
config change; that choice, stored per site id, replaces what follows for that
site. [Corpora per site](site-corpora.md) is the design, and the `site_corpus`
key below configures the generated corpus. The config remains the default for
every site nobody configured.

A profile may name the Omeka sites it belongs to with `sites`, a list of site
slugs. A site that some profile names searches only the profiles naming it:
its federated page, header bar, tab counts and merged stream. Every other site
searches the profiles that name no site. The ICDL bibliography is a separate
site (`icdl`) on the same instance, and its four corpora name it, so they never
appear on AMIRA and AMIRA's never appear there. The cross-corpus endpoints sit
outside the site, so the page writes the slug into their URLs (`?site=icdl`).

The ICDL profiles are scoped by the two item sets the import created on AMIRA:
`icdl_bibliography` by 51693 (*ICDL Bibliographic Database*) and
`icdl_gdo_events` by 51694 (*GDO Roundtables and Symposia*); the people and
subject indexes take the bibliography's.

A profile whose source does not exist yet can wait for it: mark it
`optional: true` and leave out `template_id` and `item_set_id`. Such a profile
is **dormant**: the registry leaves it out (no tab, no block, no indexing),
though the sites it names still count as claimed, so such a site searches
nothing rather than another site's corpora. Name the id later, in
`local.config.php` if it is instance-specific:

```php
return [
    'dre_search' => [
        'profiles' => [
            'some_corpus' => ['item_set_id' => 123],
        ],
    ],
];
```

A profile that is not `optional` still needs a scope: leaving one out stays an
error, so a typo cannot index the whole instance.

### Value corpora

The `value` kind indexes the distinct values of one property across another
corpus, for values stored as plain strings rather than records. ICDL's
creators and subjects are such strings, so `icdl_people` and `icdl_subjects`
are value corpora over `icdl_bibliography`:

```php
'values_of' => ['profile' => 'icdl_bibliography', 'property' => 'dcterms:creator', 'facet' => 'creator_ss'],
```

Each document is one value (`title`), the number of public records carrying it
(`record_count`), a normalised `key_s` (case, accents and punctuation folded, so
two spellings sort together while staying two documents) and the source corpus
and facet its card filters on (`filter_profile_s`, `filter_field_s`). The card
opens the site's search page on the source corpus filtered on the value. The
facet must exist on the source profile, and the facet must store the label the
property gives (a literal, or a linked record's title).

A value corpus takes its source's `template_id`, `item_set_id` and
`extra_sources` unless it sets its own, and goes dormant with it. It is built
whole at every rebuild (`Indexer\ValueCorpusSource`), and again whenever its
source corpus is rebuilt. Between rebuilds, saving a source record queues work
for it too: the worker computes the values afresh and writes only the difference,
deleting first the names no public record carries any more. A name cannot be
hidden record by record, so public search pauses the value corpus for the few
seconds its queue is not empty (`ReadinessGate`).

### A site's own corpus

`site_corpus` shapes the corpus a site gets when its administrator ticks
*This site’s research items*: the `base` profile's kind, mapping, facets,
fields, sorts and source scope, narrowed to the site's items
(`item_site.site_id`), as profile `site_items_<site id>` on `collection` with
`{site}` replaced by the site id. The base's `restricted_fulltext` is never
carried over.

```php
'site_corpus' => [
    'base'       => 'research_items',
    'label'      => 'Research items',
    'collection' => 'dre_site_{site}_items_current',
],
```

Set it to `null` in `local.config.php` to offer no site corpora. Profile names
of the form `site_items_<number>` are reserved for these corpora. The block
layout **This site’s research items search** (`dreSearchSiteItems`) searches the
corpus of the site its page belongs to.

### Merged stream per site

`federated.union_profiles` scopes the merged stream of the sites that claim no
corpora, limited to their corpora whatever it lists. A claiming site merges
the list under its slug in `federated.site_union_profiles`, or else all its
corpora that are not value corpora; of those it shares with AMIRA, only the
ones `union_profiles` lists, so the term corpora keep their own tabs there too:

```php
'site_union_profiles' => ['icdl' => ['icdl_bibliography', 'icdl_gdo_events']],
```

## Overriding from local.config.php

Omeka merges `local.config.php` over module config with
`Laminas\Stdlib\ArrayUtils::merge`: string keys are merged key by key, but
**lists are appended**. To narrow or reorder a list — `federated.union_profiles`,
a profile's `read_properties` or `extra_sources` — replace it explicitly:

```php
use Laminas\Stdlib\ArrayUtils\MergeReplaceKey;

return [
    'dre_search' => [
        'federated' => [
            'union_profiles' => new MergeReplaceKey(['research_items', 'research_publications']),
        ],
    ],
];
```

## Adding a corpus

Adding a corpus of an existing kind takes:

1. a profile under `dre_search.profiles` (collection alias, source scope, fields);
2. a block layout: a row in `Settings\BlockProfiles::LAYOUTS` (the layout
   name, the profile it searches and its block-picker label), and the same
   name under `block_layouts` in `config/module.config.php` with
   `SearchBlockFactory` (a test keeps the two in step; the scope resolver checks
   that a block's layout matches the profile it searches). A layout name is
   stored by every block placed with it, so it never changes once released;
3. optionally an entry in `federated.union_profiles`;
4. `npm run i18n` to add its labels to `language/template.pot`;
5. raising the profile count asserted in `tests/phpunit/SearchProfileTest.php`;
6. **Reindex** of the new corpus.

A new mapper kind additionally needs a mapper (one entry in
`Indexer\MapperRegistry::default()`, which also makes the kind valid in config)
and a result card (`src/svelte/components`), registered in
`src/svelte/components/cards.ts` (`CARD_COMPONENTS`, a map over every kind, so
a kind without a card fails `npm run check`).
