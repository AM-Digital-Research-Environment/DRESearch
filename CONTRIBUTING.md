# Contributing

Use a focused branch and include tests for behavioral changes. Do not commit API
keys, local Omeka configuration, Typesense data, or user content.

## Local checks

```sh
npm ci
npm run lint
npm run check
npm test
npm run build
# Real browsers (Chromium, WebKit), against the built bundle; once: npx playwright install chromium webkit
npm run test:browser

composer install
composer lint
composer test
composer analyse
```

`asset/dist/` is a build product and is not tracked: the release workflow builds
it into DRESearch.zip together with `vendor/` (from the committed `composer.lock`,
resolved for PHP 8.4 by `config.platform`). Run `npm run build` before copying the
module into a dev container. The build ends with `npm run check:size`, which
holds the entry, its shared runtime and the App and FederatedApp chunks to
gzipped budgets (`scripts/check-bundle-size.mjs`) and fails if either page chunk
stops loading lazily; raise a budget deliberately, in the commit that needs it.
PHP 8.4 is the minimum; CI runs 8.4–8.5 and production runs 8.5. After changing
user-visible strings run `npm run i18n` and translate the new ones in
`language/fr.po` (then run it again; [translations](docs/operations.md#translations)). Omeka supplies Laminas and PSR
interfaces at runtime, so the module must never declare them in composer.json.

For profile changes, ensure every `query_by` field is indexed, every custom sort
targets a sortable field, and collection aliases stay unique. Test the affected
corpus against a disposable Typesense instance before requesting review.

## Dependency audit

CI runs `npm run check:audit`: `npm audit` fails on any high or critical
advisory that `scripts/shared/audit-exceptions.mjs` does not list with its
reason (why no release fixes it, why the code is unreachable), and on a listed
one that npm can now fix in range or no longer reports. Do not weaken it with
`--omit=dev`: every npm dependency is a dev dependency, so that turns it off.
Composer's side is `composer audit --locked`.

## Lighthouse budgets

`.github/workflows/lighthouse.yml` builds the client and runs
`npm run check:lighthouse` on every PR and push to main: three mobile Lighthouse
runs of each fixture page in `tests/lighthouse/fixtures/` (a Research items
block and the federated results page, captured from AMIRA), with the median held
against `tests/lighthouse/baseline.json`. Transfer bytes and requests may grow by
10 %, the `/dre-search/api/*` round trips on load not at all, the accessibility
and best-practices scores may not fall, and performance may fall by the margin
the script states. A page that improves fails too until the baseline is
rewritten, so the gain is kept.

The baseline comes from the CI runner, never a laptop (its CPU times the
performance score and its fonts change the accessibility audits):

1. **Bootstrap.** While `tests/lighthouse/baseline.json` does not exist, the job
   measures, uploads the measured `baseline.json` in its `lighthouse` artifact
   and passes. Download it, check it against two or three more runs of the job
   (each run's scores are in the artifact's `details.json`; take the median for
   performance), and commit it as `tests/lighthouse/baseline.json`.
2. **After a deliberate change** (heavier bundle, a new request on load, a new
   capture): `npm run build && npm run check:lighthouse -- --update` rewrites
   the byte, request and API counts and keeps the committed scores; to move a
   score, take it from the CI artifact as in step 1.
3. **Re-capture** with `npm run capture:lighthouse` (it loads the live pages in
   Playwright's Chromium) only when the live markup changed, then re-baseline.

Locally the gate needs a Chrome: `CHROME_PATH` names one, or chrome-launcher
finds an installed Chrome. Reports land in `test-results/lighthouse/`.

## MapLibre pin

The map's CDN fallback (`src/svelte/lib/maplibreLoader.ts`) pins the MapLibre
version DRE Visualizations vendors, with sha384 hashes. `npm run check:maplibre`
(weekly in `maplibre-pins.yml`, and on a PR that touches the pin) compares it
with DRE Visualizations `main`: the version in its `asset/vendor/versions.json`,
and the hash of each file it vendors. It fails when this module falls behind;
upgrade both modules together.

## Versions

The release number lives in `config/module.ini`, `package.json`,
`package-lock.json` (twice) and `CITATION.cff` (with its `date-released`), and
the release notes come from its `CHANGELOG.md` section. Never edit it by hand:

```sh
npm run bump -- <patch|minor|major|X.Y.Z> [--date YYYY-MM-DD]
```

writes every site, dates the release, and turns the `## [Unreleased]` notes into
`## [x.y.z] - YYYY-MM-DD` under a fresh, empty Unreleased. It refuses an empty
Unreleased section, and checks everything before it writes anything. The list of
sites is `scripts/shared/versions.mjs`, shared with `npm run lint:version`, which
`npm run lint`, CI and the release workflow run.

A release is a `vX.Y.Z` tag on a commit of `main`. `release.yml` runs the whole
CI suite on it (`gates`), then builds and verifies `DRESearch.zip` with a
read-only token (`build`: the tag must be on the default branch and match every
version declaration; the notes are the changelog section), and only then
attests and attaches it (`publish`, the one job with `contents: write`, which
runs no dependency). A manual run of the workflow builds the zip without
publishing it.

## Integration tests

PHP analysis and the Omeka integration suite load core dependencies before the
module autoloader. Set `OMEKA_VENDOR` to a released Omeka S tree's
`vendor/autoload.php` (CI runs the suite on 4.2.1 and on 4.3.0); the default is `/var/www/html/vendor/autoload.php`.
Do not add Laminas or PSR packages to this module to make standalone tools work.
Monolog stays on its supported 2.x line because core can already have PSR Log 1
loaded; the module autoloader appends to core's loader. CI runs
`php scripts/check-psr-log-origin.php`, which loads Omeka and the module the way
production does and fails unless `Psr\Log\LoggerInterface` comes from core.

Use isolated services, never a production database or search cluster:

```sh
export OMEKA_VENDOR=/tmp/omeka-s/vendor/autoload.php
export DRE_TEST_MYSQL_HOST=127.0.0.1
export DRE_TEST_MYSQL_PORT=3306   # the default
export DRE_TEST_MYSQL_USER=root
export DRE_TEST_MYSQL_PASSWORD=your-disposable-test-password
export TYPESENSE_HOST=127.0.0.1
export TYPESENSE_PORT=8108
export TYPESENSE_API_KEY=your-disposable-test-key
composer test
composer analyse
```

The MySQL user needs permission to create and drop disposable databases named
`dre_test_<random>`. `TYPESENSE_API_KEY` must be the server's admin
(bootstrap) key: the search-key tests mint, list and revoke keys with it.
Each case builds its database from Omeka's own install
schema (`application/data/install/schema.sql` in the tree `OMEKA_VENDOR` points
into), foreign keys and cascades included, and cleans up its own random
Typesense collections. CI runs this against MySQL 8.4, Typesense
30.2 and the released Omeka runtimes 4.2.1 and 4.3.0 on PHP 8.4–8.5. Missing service environment
variables skip the integration cases; they must be present for a release check.

Coverage includes real entity event payloads, old/new dependencies, public value,
linked-resource/media/title visibility, revision-safe queue acknowledgements,
rebuild cutover races, cancellation, advisory locks, ambiguous alias writes,
the source-count reconciliation before promotion, what the search-only key may
and may not reach, cache invalidation, long-tail facets and excluded-field
highlights. The indexer's collection, document and alias calls are also
unit-tested against an in-memory Typesense (`tests/phpunit/Support/Typesense`). Frontend tests
exercise out-of-order tab and facet responses, and run with
`TZ=America/New_York` (`vite.config.ts`): dates are indexed as midnight UTC,
so a formatter that forgets `timeZone: 'UTC'` shows the day before there, as it
would to a reader in the Americas. `npm run test:browser` measures touch
targets and runs axe on the rendered page. PHPStan (level 8) covers all
module classes and the tests; small stubs describe framework plugins and correct
inaccurate upstream PHPDoc. ESLint type-checks the client for floating and
misused promises: mark a deliberate fire-and-forget call with `void`.

On PHP 8.5, Omeka 4.2.1's bundled `Laminas\Stdlib\SplPriorityQueue` emits two
serialization return-type deprecations. These originate in core's vendor tree;
do not add a second Laminas copy to the module to suppress them.

`composer lint` enforces PSR-12 required formatting. Long SQL, translated strings
and array-shape annotations are permitted; the Omeka entry point is exempt from
the side-effect warning because it must load Composer during first installation.
