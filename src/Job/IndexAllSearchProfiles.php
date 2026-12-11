<?php

declare(strict_types=1);

namespace DRESearch\Job;

use DRESearch\Indexer\Exception\ReindexCancelledException;
use DRESearch\Indexer\ReindexOrchestrator;
use Omeka\Job\AbstractJob;

/** Rebuild all configured profiles — or one site's profiles — sequentially through the shared orchestrator. */
class IndexAllSearchProfiles extends AbstractJob
{
    public function perform(): void
    {
        $logger = $this->getServiceLocator()->get('Omeka\Logger');
        /** @var ReindexOrchestrator $orchestrator */
        $orchestrator = $this->getServiceLocator()->get(ReindexOrchestrator::class);
        $site = trim((string) $this->getArg('site', ''));
        $context = ['job' => (string) $this->job->getId()] + ($site !== '' ? ['site' => $site] : []);
        $allowShrink = (bool) $this->getArg('allow_shrink', false);
        try {
            $stats = $site !== ''
                ? $orchestrator->runSite($site, $context['job'], fn(): bool => $this->shouldStop(), $allowShrink)
                : $orchestrator->runAll($context['job'], fn(): bool => $this->shouldStop(), $allowShrink);
            $logger->info($site !== '' ? 'DRESearch: site reindex complete' : 'DRESearch: reindex-all complete', $context + $stats);
        } catch (ReindexCancelledException $e) {
            $logger->warn('DRESearch: ' . $e->getMessage(), $context);
        } catch (\Throwable $e) {
            $logger->err('DRESearch: reindex failed — ' . $e->getMessage(), $context + ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
