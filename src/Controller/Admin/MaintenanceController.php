<?php

declare(strict_types=1);

namespace DRESearch\Controller\Admin;

use DRESearch\Form\MaintenanceForm;
use DRESearch\Indexer\AnalyticsSync;
use DRESearch\Indexer\ChangeQueue;
use DRESearch\Indexer\RebuildStateStore;
use DRESearch\Indexer\WorkerLease;
use DRESearch\Job\DrainSearchChanges;
use DRESearch\Job\IndexAllSearchProfiles;
use DRESearch\Job\IndexSearchProfile;
use DRESearch\Job\ProvisionAnalytics;
use DRESearch\Job\SyncStopwords;
use DRESearch\Search\PopularAnalytics;
use DRESearch\Search\PopularModeration;
use DRESearch\Search\PopularSearches;
use DRESearch\Search\TypesenseClientProvider;
use DRESearch\Search\TypesenseSearchKeyProvider;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SearchProfile;
use DRESearch\Settings\SiteSelection;
use DRESearch\Settings\SiteSelectionStore;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Stdlib\Message;

/**
 * Admin → DRE Search. Shows the Typesense connection, each corpus' index and
 * public-search state (live, hiding pending records, or paused), the
 * incremental worker, and dispatches the rebuild/maintenance jobs. Editors
 * also moderate the popular searches here: none is shown until approved.
 */
class MaintenanceController extends AbstractActionController
{
    /** Queries awaiting review listed per corpus; hiding some brings up the next. */
    private const REVIEW_ROWS = 20;

    private ?bool $healthy = null;
    private ?string $healthError = null;

    public function __construct(
        private readonly TypesenseClientProvider $provider,
        private readonly ProfileRegistry $registry,
        private readonly RebuildStateStore $stateStore,
        private readonly ChangeQueue $queue,
        private readonly ?WorkerLease $lease = null,
        private readonly int $exclusionLimit = 250,
        private readonly ?PopularModeration $moderation = null,
        /** @var array{enabled?:bool,min_count?:int,limit?:int} the `popular_searches` config */
        private readonly array $popularSearches = [],
        private readonly ?TypesenseSearchKeyProvider $searchKeys = null,
        /** The share of the live documents a rebuild must keep (operations.min_retained_ratio). */
        private readonly float $minRetainedRatio = 0.5,
        /** Where each site's chosen corpora are saved (docs/site-corpora.md). */
        private readonly ?SiteSelectionStore $selections = null,
        /** Whether sites may have a corpus of their own (`site_corpus` is configured). */
        private readonly bool $siteCorpusOffered = false,
    ) {
    }

    public function indexAction(): ViewModel
    {
        return $this->renderMaintenance(null);
    }

    /**
     * Sites → {site} → DRE Search: shows only the corpora belonging to the
     * current site and lets site admins reindex or moderate them without
     * exposing other sites' indices.
     */
    public function siteAction(): ViewModel
    {
        $site = $this->currentSite();
        return $this->renderMaintenance($site instanceof SiteRepresentation ? $site : null);
    }

    private function renderMaintenance(?SiteRepresentation $site): ViewModel
    {
        if (!\DRESearch\Module::phpSupported()) {
            $this->messenger()->addError(sprintf(
                $this->translate('DRE Search requires PHP %1$s or newer and this server runs PHP %2$s, so search is unavailable.'), // @translate
                \DRESearch\MIN_PHP_VERSION,
                PHP_VERSION,
            ));
        } elseif (!\DRESearch\Module::dependenciesAvailable()) {
            $this->messenger()->addError('DRE Search is missing its vendor/ directory, so search is unavailable. Install the DRESearch.zip release asset or run "composer install --no-dev" in the module directory.'); // @translate
        }

        if ($site !== null) {
            $slug = (string) $site->slug();
            $siteKey = $this->registry->claimsSite($slug) ? $slug : 'default';
            $profiles = $this->registry->forSite($slug);
            $groups = [[
                'key'      => $siteKey,
                'slug'     => $slug,
                'label'    => (string) $site->title(),
                'profiles' => $profiles,
            ]];
        } else {
            $profiles = array_values($this->registry->all());
            $groups = array_map(
                static fn(array $group): array => [
                    'key'      => $group['key'],
                    'slug'     => $group['slug'],
                    'label'    => $group['slug'] === null ? 'Default site' : sprintf('Site: %s', $group['slug']),
                    'profiles' => $group['profiles'],
                ],
                $this->registry->siteGroups(),
            );
        }

        $statuses = $this->collectStatuses($profiles);
        $statusByName = [];
        foreach ($statuses as $row) {
            $statusByName[$row['name']] = $row;
        }
        $siteGroups = [];
        foreach ($groups as $group) {
            $groupRows = [];
            foreach ($group['profiles'] as $profile) {
                if (isset($statusByName[$profile->name()])) {
                    $groupRows[] = $statusByName[$profile->name()];
                }
            }
            $siteGroups[] = [
                'key'      => $group['key'],
                'slug'     => $group['slug'],
                'label'    => $group['label'],
                'profiles' => $groupRows,
            ];
        }

        $analytics = $this->collectAnalytics($profiles);
        $view = new ViewModel([
            'site'       => $site,
            'site_groups' => $siteGroups,
            'configured' => $this->provider->isConfigured(),
            'server'     => [
                'reachable' => $this->probeHealth(),
                // One server, one error: the same for every corpus.
                'error'     => $statuses[0]['error'] ?? null,
            ],
            'profiles'   => $statuses,
            'worker'     => $site === null ? $this->workerStatus() : null,
            'analytics'  => $analytics,
            'popular'    => $this->collectPopular($analytics['enabled'], $profiles),
            'search_key' => $site === null ? $this->searchKeyStatus() : null,
            'min_retained_ratio' => $this->minRetainedRatio,
            'corpora'    => $site !== null ? $this->corporaChoice($site) : null,
            'form'       => $this->getForm(MaintenanceForm::class),
        ]);
        $view->setTemplate('dre-search/admin/maintenance/index');
        return $view;
    }

    /**
     * Approve, hide or revoke one popular-search candidate. The pressed button
     * names the decision and carries the query; the form carries the corpus.
     */
    public function moderateAction(): \Laminas\Http\Response
    {
        return $this->handleModerate(null);
    }

    public function siteModerateAction(): \Laminas\Http\Response
    {
        $site = $this->currentSite();
        return $this->handleModerate($site instanceof SiteRepresentation ? $site : null);
    }

    private function handleModerate(?SiteRepresentation $site): \Laminas\Http\Response
    {
        $back = fn(): \Laminas\Http\Response => $site !== null
            ? $this->redirect()->toRoute('admin/site/slug/dre-search', ['site-slug' => $site->slug()], ['fragment' => 'dre-search-popular'])
            : $this->redirect()->toRoute('admin/dre-search', [], ['fragment' => 'dre-search-popular']);
        if (!$this->getRequest()->isPost()) {
            return $back();
        }
        if ($site !== null && !$site->userIsAllowed('update')) {
            $this->messenger()->addError('You do not have permission to manage search for this site.'); // @translate
            return $back();
        }
        $form = $this->getForm(MaintenanceForm::class);
        $form->setData($this->params()->fromPost());
        if (!$form->isValid()) {
            $this->messenger()->addError('Invalid form submission. Please try again.'); // @translate
            return $back();
        }
        $profile = $this->registry->get((string) $this->params()->fromPost('profile', ''));
        if ($profile === null || ($site !== null && !$this->profileAllowedForSite($profile, $site))) {
            $this->messenger()->addError('Unknown search profile.'); // @translate
            return $back();
        }
        $decision = null;
        $query = '';
        foreach (['approve', 'hide', 'revoke'] as $candidate) {
            $value = $this->params()->fromPost($candidate);
            if (is_string($value) && $value !== '') {
                [$decision, $query] = [$candidate, $value];
                break;
            }
        }
        if ($decision === null || $this->moderation === null) {
            $this->messenger()->addError('No moderation decision was submitted.'); // @translate
            return $back();
        }

        $identity = $this->identity();
        $userId = $identity instanceof \Omeka\Entity\User ? $identity->getId() : null;
        $args = [PopularSearches::clean($query), $this->translate($profile->label())];
        try {
            if ($decision === 'approve') {
                $this->moderation->approve($profile->name(), $query, $userId);
                $template = 'Approved “%1$s”: it can now appear among the popular searches of %2$s.'; // @translate
            } elseif ($decision === 'hide') {
                $this->moderation->hide($profile->name(), $query, $userId);
                $template = 'Hid “%1$s” from the popular searches of %2$s.'; // @translate
            } elseif ($this->moderation->revoke($profile->name(), $query)) {
                $template = 'Withdrew the decision on “%1$s” for %2$s: it is back in review and not shown.'; // @translate
            } else {
                $template = 'There was no decision on “%1$s” for %2$s to withdraw.'; // @translate
            }
        } catch (\InvalidArgumentException) {
            $this->messenger()->addError('This query can never be shown to visitors (too short or long, or shaped like personal data).'); // @translate
            return $back();
        } catch (\Throwable $error) {
            $this->logger()->err('DRESearch: could not save a popular-search decision: ' . $error->getMessage());
            $this->messenger()->addError('The decision could not be saved. If the module was just updated, run its upgrade under Modules.'); // @translate
            return $back();
        }
        // Message escapes its arguments: the query is visitor-typed text.
        $this->messenger()->addSuccess(new Message($template, ...$args));
        return $back();
    }

    public function reindexAction(): \Laminas\Http\Response
    {
        return $this->handleReindex(null);
    }

    public function siteReindexAction(): \Laminas\Http\Response
    {
        $site = $this->currentSite();
        return $this->handleReindex($site instanceof SiteRepresentation ? $site : null);
    }

    private function handleReindex(?SiteRepresentation $site): \Laminas\Http\Response
    {
        $back = fn(): \Laminas\Http\Response => $site !== null
            ? $this->redirect()->toRoute('admin/site/slug/dre-search', ['site-slug' => $site->slug()])
            : $this->redirect()->toRoute('admin/dre-search');
        if (!$this->getRequest()->isPost()) {
            return $back();
        }
        if ($site !== null && !$site->userIsAllowed('update')) {
            $this->messenger()->addError('You do not have permission to reindex search for this site.'); // @translate
            return $back();
        }

        $form = $this->getForm(MaintenanceForm::class);
        $form->setData($this->params()->fromPost());
        if (!$form->isValid()) {
            $this->messenger()->addError('Invalid form submission. Please try again.'); // @translate
            return $back();
        }

        if (!$this->provider->isConfigured()) {
            $this->messenger()->addError('Typesense is not configured. Set the connection under Modules → DRE Search → Configure.'); // @translate
            return $back();
        }

        $allowShrink = (bool) $this->params()->fromPost('allow_shrink', false);
        $reindexSite = trim((string) $this->params()->fromPost('reindex_site', ''));

        if ($site === null && $this->params()->fromPost('drain_queue')) {
            $this->dispatchJob(DrainSearchChanges::class, [], 'Retry of pending changes queued. Track progress in %1$sjob #%2$s%3$s.'); // @translate
        } elseif ($site === null && $this->params()->fromPost('sync_stopwords')) {
            // Refresh the English stopword set without rebuilding any collection
            // (e.g. after editing data/stopwords.json).
            $this->dispatchJob(SyncStopwords::class, [], 'Stopword and synonym sync queued. Track progress in %1$sjob #%2$s%3$s.'); // @translate
        } elseif ($site === null && $this->params()->fromPost('provision_analytics')) {
            $this->dispatchJob(ProvisionAnalytics::class, [], 'Search analytics provisioning queued. Track progress in %1$sjob #%2$s%3$s.'); // @translate
        } elseif ($site === null && $this->params()->fromPost('reindex_all')) {
            // One background job that rebuilds every corpus in turn: gentler on
            // the host than one job per corpus, and one entry to track.
            $this->dispatchJob(IndexAllSearchProfiles::class, ['allow_shrink' => $allowShrink], 'Reindex of all corpora queued. Track progress in %1$sjob #%2$s%3$s.'); // @translate
        } elseif ($reindexSite !== '') {
            $allowedKey = $site !== null
                ? ($this->registry->claimsSite((string) $site->slug()) ? (string) $site->slug() : 'default')
                : $reindexSite;
            if ($reindexSite !== $allowedKey || ($reindexSite !== 'default' && !$this->registry->claimsSite($reindexSite))) {
                $this->messenger()->addError('Unknown search site.'); // @translate
                return $back();
            }
            $siteLabel = $site !== null
                ? (string) $site->title()
                : ($reindexSite === 'default' ? $this->translate('Default site') : $reindexSite);
            $this->dispatchJob(
                IndexAllSearchProfiles::class,
                ['site' => $reindexSite, 'allow_shrink' => $allowShrink],
                'Reindex of “%4$s” corpora queued. Track progress in %1$sjob #%2$s%3$s.', // @translate
                [$siteLabel],
            );
        } else {
            // An empty name is no corpus: ProfileRegistry::get('') answers the
            // default profile, so a POST naming none (an instance-wide button on
            // a site page, say) would otherwise rebuild the first corpus.
            $profileName = (string) $this->params()->fromPost('profile', '');
            $profile = $profileName === '' ? null : $this->registry->get($profileName);
            if ($profile === null || ($site !== null && !$this->profileAllowedForSite($profile, $site))) {
                $this->messenger()->addError('Unknown search profile.'); // @translate
                return $back();
            }
            $this->dispatchJob(
                IndexSearchProfile::class,
                ['profile' => $profile->name(), 'allow_shrink' => $allowShrink],
                'Reindex of “%4$s” queued. Track progress in %1$sjob #%2$s%3$s.', // @translate
                [$this->translate($profile->label())],
            );
        }

        return $back();
    }

    /**
     * What the "Corpora on this site" form shows: whether the site follows the
     * module's default or its own selection, and each configured corpus,
     * ticked when the site searches it now, so switching to a selection
     * starts from what visitors see.
     *
     * @return array{custom:bool, own_offered:bool, own:bool, editable:bool,
     *     profiles:list<array{name:string, label:string, checked:bool, source:?string}>}
     */
    private function corporaChoice(SiteRepresentation $site): array
    {
        $slug = (string) $site->slug();
        $selection = $this->registry->selection($slug);
        $current = array_flip(array_map(static fn(SearchProfile $p): string => $p->name(), $this->registry->forSite($slug)));
        $profiles = [];
        foreach ($this->registry->configured() as $profile) {
            $profiles[] = [
                'name'    => $profile->name(),
                'label'   => $profile->label(),
                'checked' => isset($current[$profile->name()]),
                // A value corpus is listed only beside the corpus it reads.
                'source'  => $profile->valuesOf()['profile'] ?? null,
            ];
        }
        return [
            'custom'      => $selection !== null,
            'own_offered' => $this->siteCorpusOffered,
            'own'         => $selection !== null && $selection->ownCorpus,
            'editable'    => $this->selections !== null && $site->userIsAllowed('update'),
            'profiles'    => $profiles,
        ];
    }

    /**
     * Save which corpora the site searches (Sites → {site} → DRE Search →
     * Corpora on this site), or hand it back to the module's default.
     *
     * Turning the site's own corpus on marks it dirty: public search leaves
     * it out until a rebuild, because no write queued work for it while it
     * was off and an old generation may still hold a record made private
     * since (or none exists yet).
     */
    public function siteCorporaAction(): \Laminas\Http\Response
    {
        $site = $this->currentSite();
        if (!$site instanceof SiteRepresentation) {
            return $this->redirect()->toRoute('admin/dre-search');
        }
        $back = fn(): \Laminas\Http\Response => $this->redirect()->toRoute(
            'admin/site/slug/dre-search',
            ['site-slug' => $site->slug()],
            ['fragment' => 'dre-search-corpora'],
        );
        if (!$this->getRequest()->isPost()) {
            return $back();
        }
        if (!$site->userIsAllowed('update') || $this->selections === null) {
            $this->messenger()->addError('You do not have permission to manage search for this site.'); // @translate
            return $back();
        }
        $form = $this->getForm(MaintenanceForm::class);
        $form->setData($this->params()->fromPost());
        if (!$form->isValid()) {
            $this->messenger()->addError('Invalid form submission. Please try again.'); // @translate
            return $back();
        }

        $siteId = (int) $site->id();
        $previous = $this->registry->selection((string) $site->slug());
        if ($this->params()->fromPost('corpora_mode') !== 'custom') {
            $this->selections->clear($siteId);
            $this->messenger()->addSuccess('This site now searches the module’s default corpora.'); // @translate
            return $back();
        }

        $known = array_flip(array_map(static fn(SearchProfile $p): string => $p->name(), $this->registry->configured()));
        $chosen = [];
        foreach ((array) $this->params()->fromPost('corpora', []) as $name) {
            if (is_string($name) && isset($known[$name])) {
                $chosen[$name] = true;
            }
        }
        $own = $this->siteCorpusOffered && (bool) $this->params()->fromPost('own_corpus', false);
        $turnedOn = $own && ($previous === null || !$previous->ownCorpus);
        try {
            // Paused first, selected second: selected first, a failure between
            // the two put an old generation of the corpus in front of visitors.
            if ($turnedOn) {
                $this->stateStore->markDirty(
                    [SiteSelection::corpusName($siteId)],
                    'The site’s own corpus was turned on: reindex it before it answers.', // @translate
                );
            }
            $this->selections->save(new SiteSelection($siteId, (string) $site->slug(), array_keys($chosen), $own));
        } catch (\Throwable $error) {
            $this->logger()->err('DRESearch: could not save a site’s corpora: ' . $error->getMessage());
            $this->messenger()->addError('The corpora could not be saved. If the module was just updated, run its upgrade under Modules.'); // @translate
            return $back();
        }

        if ($turnedOn) {
            $this->messenger()->addSuccess('Saved. Reindex this site’s research items to build its own corpus: public search leaves it out until then.'); // @translate
        } else {
            $this->messenger()->addSuccess('Saved the corpora this site searches.'); // @translate
        }
        return $back();
    }

    private function profileAllowedForSite(SearchProfile $profile, SiteRepresentation $site): bool
    {
        foreach ($this->registry->forSite((string) $site->slug()) as $allowed) {
            if ($allowed->name() === $profile->name()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Dispatch a job and report it with a link. Dispatching can fail without
     * an exception in some strategies (no job entity); say so rather than
     * dereferencing null.
     *
     * @param array<string,mixed> $args
     * @param list<string> $extra message arguments after the link (%4$s, …)
     */
    private function dispatchJob(string $class, array $args, string $template, array $extra = []): void
    {
        $job = $this->jobDispatcher()->dispatch($class, $args === [] ? null : $args);
        if ($job === null) {
            $this->messenger()->addError('The background job could not be queued. Check the Omeka job runner (PHP CLI path) under Settings.'); // @translate
            return;
        }
        $jobUrl = $this->url()->fromRoute('admin/id', ['controller' => 'job', 'id' => $job->getId()]);
        $message = new Message(
            $template,
            sprintf('<a href="%s">', htmlspecialchars($jobUrl, ENT_QUOTES, 'UTF-8')),
            $job->getId(),
            '</a>',
            ...array_map(static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8'), $extra),
        );
        $message->setEscapeHtml(false);
        $this->messenger()->addSuccess($message);
    }

    /**
     * One status row per profile: connection state, the live collection's
     * document count (0 when the server is up but the collection was never
     * built; null when unreachable) and what public search is doing.
     *
     * @param list<SearchProfile>|null $profiles
     * @return list<array<string,mixed>>
     */
    private function collectStatuses(?array $profiles = null): array
    {
        $profiles ??= array_values($this->registry->all());
        $client = $this->provider->getClient();
        $states = $this->stateStore->all();
        $pending = $this->queue->counts();
        $oldest = $this->queue->oldest();
        $healthy = $this->probeHealth();
        $rows = [];
        // Every live collection's size in two calls (the aliases, then the
        // collections), not one call per corpus: avoids N round trips on
        // each page load, and N timeouts when Typesense stalls.
        $sizes = null;
        $listError = null;
        if ($client !== null && $healthy) {
            try {
                $sizes = $this->collectionSizes($client);
            } catch (\Throwable $e) {
                $listError = $e->getMessage();
            }
        }

        foreach ($profiles as $profile) {
            $state = $states[$profile->name()] ?? [];
            $count = $pending[$profile->name()] ?? 0;
            $dirty = !empty($state['dirty']);
            $row = [
                'name'       => $profile->name(),
                'label'      => $profile->label(),
                'collection' => $profile->collection(),
                'sites'      => $profile->sites(),
                'is_value'   => $profile->isValueCorpus(),
                'reachable'  => false,
                'documents'  => null,
                'error'      => null,
                'state'      => $state,
                'pending'    => $count,
                'oldest_pending' => $oldest[$profile->name()] ?? null,
                // Mirrors Search\ReadinessGate: dirty or too much pending work
                // pauses the corpus; a little pending work only hides records.
                // A value corpus holds names, not records: nothing in it can
                // be hidden for a queued record, so any pending work pauses it.
                'public'     => $dirty || $count > ($profile->isValueCorpus() ? 0 : $this->exclusionLimit)
                    ? 'paused'
                    : ($count > 0 ? 'hiding' : 'live'),
                'rejected'   => array_values(array_filter(array_map('intval', explode(',', (string) ($state['rejected_ids'] ?? ''))))),
            ];

            if ($sizes !== null) {
                $row['reachable'] = true;
                // A corpus never built has no alias and no collection: 0.
                $row['documents'] = $sizes[$profile->collection()] ?? 0;
            } elseif ($listError !== null) {
                $row['reachable'] = true;
                $row['error'] = $listError;
            }

            if (!$healthy) {
                $row['error'] = $this->healthError;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Document counts by the name a profile uses: each alias resolved to its
     * collection, and each collection under its own name.
     *
     * @return array<string,int>
     */
    private function collectionSizes(object $client): array
    {
        $sizes = [];
        // @phpstan-ignore property.notFound (a Typesense\Client)
        foreach ((array) $client->collections->retrieve() as $collection) {
            if (is_array($collection) && isset($collection['name'])) {
                $sizes[(string) $collection['name']] = (int) ($collection['num_documents'] ?? 0);
            }
        }
        // @phpstan-ignore property.notFound
        foreach ((array) ($client->aliases->retrieve()['aliases'] ?? []) as $alias) {
            if (is_array($alias) && isset($alias['name'], $alias['collection_name'])) {
                $sizes[(string) $alias['name']] = $sizes[(string) $alias['collection_name']] ?? 0;
            }
        }
        return $sizes;
    }

    /** @return array{requested:bool,heartbeat:?string,alive:bool}|null */
    private function workerStatus(): ?array
    {
        try {
            return $this->lease?->status();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param list<SearchProfile>|null $profiles
     * @return array{enabled:bool,rows:list<array{profile:string,kind:string,q:string,count:int}>}
     */
    private function collectAnalytics(?array $profiles = null): array
    {
        $profiles ??= array_values($this->registry->all());
        $client = $this->provider->getClient();
        if ($client === null || !$this->probeHealth() || $profiles === []) {
            return ['enabled' => false, 'rows' => []];
        }
        $searches = [];
        $labels = [];
        foreach ($profiles as $profile) {
            $kinds = [
                'popular' => 'Popular', // @translate
                'nohits' => 'No results', // @translate
            ];
            foreach ($kinds as $suffix => $kind) {
                $labels[] = ['profile' => $profile->label(), 'kind' => $kind];
                $searches[] = [
                    'collection' => AnalyticsSync::collectionName($profile->name(), $suffix),
                    'q' => '*', 'query_by' => 'q', 'sort_by' => 'count:desc', 'per_page' => 5,
                    'enable_analytics' => false, 'highlight_fields' => 'none',
                ];
            }
        }
        try {
            $response = $client->multiSearch->perform(['searches' => $searches]);
        } catch (\Throwable) {
            return ['enabled' => false, 'rows' => []];
        }
        $rows = [];
        $enabled = false;
        foreach ($response['results'] ?? [] as $i => $result) {
            if (!isset($result['error'])) {
                $enabled = true;
            }
            foreach ($result['hits'] ?? [] as $hit) {
                $doc = $hit['document'];
                $rows[] = $labels[$i] + ['q' => (string) $doc['q'], 'count' => (int) $doc['count']];
            }
        }
        return ['enabled' => $enabled, 'rows' => $rows];
    }

    /**
     * The popular-search moderation queue: per corpus, the candidates
     * {@see PopularSearches} lets through (most-typed first, at most
     * REVIEW_ROWS awaiting review) with their decision, then decisions on
     * queries that are not candidates now. `shown` marks what visitors see.
     *
     * @param list<SearchProfile>|null $targetProfiles
     * @return array{enabled:bool, store:bool, analytics:bool, min_count:int, limit:int,
     *     profiles:list<array{name:string, label:string, more:int,
     *         rows:list<array{q:string, count:?int, status:string, shown:bool, decided_at:?string}>,
     *         hidden:list<array{q:string, count:?int, status:string, shown:bool, decided_at:?string}>}>}
     */
    private function collectPopular(bool $analyticsEnabled = true, ?array $targetProfiles = null): array
    {
        $targetProfiles ??= array_values($this->registry->all());
        $minCount = max(1, (int) ($this->popularSearches['min_count'] ?? 5));
        $limit = max(1, min(10, (int) ($this->popularSearches['limit'] ?? 5)));
        // No analytics collection answered: skip further lookups.
        $client = $analyticsEnabled && $this->probeHealth() ? $this->provider->getClient() : null;
        $store = $this->moderation !== null;
        $analytics = false;
        $fetchedByProfile = [];
        if ($client !== null && $targetProfiles !== []) {
            try {
                $fetchedByProfile = PopularAnalytics::fetchMany(
                    $client,
                    array_map(static fn(SearchProfile $p): string => $p->name(), $targetProfiles),
                    $minCount,
                );
            } catch (\Throwable) {
                $fetchedByProfile = [];
            }
        }
        $profiles = [];
        foreach ($targetProfiles as $profile) {
            try {
                $decisions = $this->moderation?->decisions($profile->name()) ?? [];
            } catch (\Throwable) {
                $decisions = [];
                $store = false;
            }
            $candidates = [];
            if (isset($fetchedByProfile[$profile->name()])) {
                $fetched = $fetchedByProfile[$profile->name()];
                $analytics = $analytics || $fetched['available'];
                $candidates = PopularSearches::candidates($fetched['popular'], $fetched['nohits'], $minCount);
            }
            $approved = array_map(
                static fn(array $d): string => $d['query'],
                array_filter($decisions, static fn(array $d): bool => $d['status'] === PopularModeration::APPROVED),
            );
            $shown = array_flip(array_map(
                [PopularSearches::class, 'key'],
                PopularSearches::approved($candidates, $approved, $limit),
            ));

            $rows = [];
            $hidden = [];
            $awaiting = 0;
            $more = 0;
            $row = static fn(string $q, ?int $count, ?array $decision, bool $isShown): array => [
                'q' => $decision['query'] ?? $q,
                'count' => $count,
                'status' => $decision['status'] ?? 'pending',
                'shown' => $isShown,
                'decided_at' => $decision['decided_at'] ?? null,
            ];
            foreach ($candidates as $candidate) {
                $key = PopularSearches::key($candidate['q']);
                $decision = $decisions[$key] ?? null;
                unset($decisions[$key]);
                if ($decision === null && $awaiting++ >= self::REVIEW_ROWS) {
                    $more++;
                    continue;
                }
                $entry = $row($candidate['q'], $candidate['count'], $decision, isset($shown[$key]));
                if ($entry['status'] === PopularModeration::HIDDEN) {
                    $hidden[] = $entry;
                } else {
                    $rows[] = $entry;
                }
            }
            foreach ($decisions as $decision) {
                $entry = $row($decision['query'], null, $decision, false);
                if ($entry['status'] === PopularModeration::HIDDEN) {
                    $hidden[] = $entry;
                } else {
                    $rows[] = $entry;
                }
            }
            if ($rows !== [] || $hidden !== [] || $more > 0) {
                $profiles[] = [
                    'name' => $profile->name(),
                    'label' => $profile->label(),
                    'rows' => $rows,
                    'hidden' => $hidden,
                    'more' => $more,
                ];
            }
        }
        return [
            'enabled' => (bool) ($this->popularSearches['enabled'] ?? false),
            'store' => $store,
            'analytics' => $analytics,
            'min_count' => $minCount,
            'limit' => $limit,
            'profiles' => $profiles,
        ];
    }

    /**
     * Which key public search runs with ({@see TypesenseSearchKeyProvider::status()}),
     * or null while Typesense is unconfigured or unreachable: there is then no
     * key to show, and nothing should be minted.
     *
     * @return array<string,mixed>|null
     */
    private function searchKeyStatus(): ?array
    {
        if ($this->searchKeys === null || !$this->provider->isConfigured() || !$this->probeHealth()) {
            return null;
        }
        try {
            return $this->searchKeys->status();
        } catch (\Throwable $error) {
            return ['source' => 'admin', 'scope' => [], 'actions' => null, 'collections' => null,
                'problem' => 'lookup_failed', 'detail' => $error->getMessage(), 'failure' => null];
        }
    }

    private function probeHealth(): bool
    {
        if ($this->healthy !== null) {
            return $this->healthy;
        }
        try {
            $client = $this->provider->getClient();
            return $this->healthy = $client !== null && !empty($client->health->retrieve()['ok']);
        } catch (\Throwable $error) {
            $this->healthError = $error->getMessage();
            return $this->healthy = false;
        }
    }
}
