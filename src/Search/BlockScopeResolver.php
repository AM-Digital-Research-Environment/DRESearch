<?php

declare(strict_types=1);

namespace DRESearch\Search;

use Doctrine\DBAL\Connection;
use DRESearch\Search\Exception\RequestValidationException;

/**
 * Resolves enforceable request scope from server-side data: a saved page
 * block's locked filter (`block_id`), or a research project's records
 * (`scope_item`, through {@see ResourceScopeResolver}).
 */
final class BlockScopeResolver
{
    /**
     * @param (\Closure(int):bool)|null $pageVisible whether the current user
     *        may see a site page (by id); null skips the check
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?ResourceScopeResolver $resources = null,
        private readonly ?\Closure $pageVisible = null,
    ) {
    }

    /**
     * The one server filter a request runs under, or null for none. A request
     * names at most one scope: two would have to be combined, and refusing the
     * pair is simpler to trust than any combination rule.
     */
    public function resolveScope(?int $blockId, ?int $scopeItem, string $profile): ?string
    {
        if ($blockId !== null && $scopeItem !== null) {
            throw new RequestValidationException('conflicting_scope', 'Send either block_id or scope_item, not both.');
        }
        if ($scopeItem !== null) {
            if ($this->resources === null) {
                throw ResourceScopeResolver::unavailable();
            }
            return $this->resources->resolve($scopeItem, $profile);
        }
        return $this->resolve($blockId, $profile);
    }

    public function resolve(?int $blockId, string $profile): ?string
    {
        if ($blockId === null) {
            return null;
        }
        $row = $this->connection->executeQuery(
            'SELECT page_id, layout, data FROM site_page_block WHERE id = :id',
            ['id' => $blockId],
        )->fetchAssociative();
        if ($row === false) {
            // One code for "absent" and "wrong profile": distinct answers would
            // let anyone enumerate which block ids exist.
            throw new RequestValidationException('invalid_block_scope', 'The requested block scope is not available.');
        }
        $layout = (string) ($row['layout'] ?? '');
        // The page's site names the profile of a site-corpus block
        // (BlockProfiles::SITE_CORPUS): a block of one site can never scope a
        // search of another site's corpus.
        $siteId = null;
        if (\DRESearch\Settings\BlockProfiles::isSiteCorpusLayout($layout)) {
            $site = $this->connection->executeQuery(
                'SELECT site_id FROM site_page WHERE id = :id',
                ['id' => (int) ($row['page_id'] ?? 0)],
            )->fetchOne();
            $siteId = $site === false ? null : (int) $site;
        }
        $expected = \DRESearch\Settings\BlockProfiles::profileFor($layout, $siteId);
        if ($expected === null || $expected !== $profile) {
            throw new RequestValidationException('invalid_block_scope', 'The requested block scope is not available.');
        }
        // A block on a page the caller cannot see (a draft, a private site)
        // is as absent to them as one that does not exist.
        if ($this->pageVisible !== null && !($this->pageVisible)((int) ($row['page_id'] ?? 0))) {
            throw new RequestValidationException('invalid_block_scope', 'The requested block scope is not available.');
        }
        $data = json_decode((string) ($row['data'] ?? ''), true);
        $filter = is_array($data) ? trim((string) ($data['locked_filter'] ?? '')) : '';
        if ($filter === '') {
            return null;
        }
        if (FilterExpression::problem($filter) !== null) {
            // The same answer again: a distinct one would tell a visitor the
            // block exists. Its editor is told when saving it (onHydrate).
            throw new RequestValidationException('invalid_block_scope', 'The requested block scope is not available.');
        }
        return $filter;
    }
}
