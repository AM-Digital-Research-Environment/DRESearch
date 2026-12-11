<?php

declare(strict_types=1);

namespace DRESearch\Settings\Definition;

use InvalidArgumentException;

/**
 * Which Omeka items a profile indexes: a primary template and/or item set, plus
 * optional extra sources folded in beside it. An extra source narrows its own
 * template/item set further by
 *
 *   - `require_property`: the item has a public value for that property (the
 *     Locations corpus takes only the institutions that carry coordinates);
 *   - `require_linked_by`: some public record links to the item, through one of
 *     the rules' properties, from the rule's source template or item set (the
 *     Subjects & tags corpus takes only the people, organisations and places
 *     that research items or publications name as a subject). Each rule has the
 *     shape of a `reverse_links` count rule, so a corpus can gate on exactly the
 *     links it counts and never index a card with nothing to count;
 *   - `corpus_count` (default true): false keeps the source out of the public
 *     corpus count (CorpusCounts, the home banner), where those records are
 *     already counted under a corpus of their own.
 *
 * @phpstan-type LinkRule array{properties:list<string>,from_template:?int,from_item_set:?int}
 * @phpstan-type ExtraSource array{template_id:?int,item_set_id:?int,require_property:?string,require_linked_by:list<LinkRule>,corpus_count:bool}
 */
final class SourceScope
{
    private const TERM = '/^[A-Za-z][A-Za-z0-9._-]*:[A-Za-z][A-Za-z0-9._-]*$/';

    /** @param list<ExtraSource> $extraSources */
    private function __construct(
        private readonly ?int $templateId,
        private readonly ?int $itemSetId,
        private readonly array $extraSources,
        bool $mayBeEmpty = false,
    ) {
        if ($templateId !== null && $templateId <= 0) {
            throw new InvalidArgumentException('template_id must be a positive integer.');
        }
        if ($itemSetId !== null && $itemSetId <= 0) {
            throw new InvalidArgumentException('item_set_id must be a positive integer.');
        }
        if ($templateId === null && $itemSetId === null && !$mayBeEmpty) {
            throw new InvalidArgumentException('A profile must define template_id or item_set_id.');
        }
        foreach ($extraSources as $source) {
            if ($source['template_id'] === null && $source['item_set_id'] === null) {
                throw new InvalidArgumentException('Every extra source must define template_id or item_set_id.');
            }
            if (($source['template_id'] ?? 1) <= 0 || ($source['item_set_id'] ?? 1) <= 0) {
                throw new InvalidArgumentException('Extra source ids must be positive integers.');
            }
            $term = $source['require_property'];
            if ($term !== null && !preg_match(self::TERM, $term)) {
                throw new InvalidArgumentException(sprintf('Invalid extra-source property term "%s".', $term));
            }
            foreach ($source['require_linked_by'] as $rule) {
                if ($rule['properties'] === []) {
                    throw new InvalidArgumentException('Every require_linked_by rule must name at least one property.');
                }
                foreach ($rule['properties'] as $property) {
                    if (!preg_match(self::TERM, $property)) {
                        throw new InvalidArgumentException(sprintf('Invalid require_linked_by property term "%s".', $property));
                    }
                }
                if ($rule['from_template'] === null && $rule['from_item_set'] === null) {
                    // An unscoped rule would let any record's link — a private
                    // project's, an authority's own see-also — admit the item.
                    throw new InvalidArgumentException('Every require_linked_by rule must define from_template or from_item_set.');
                }
                if (($rule['from_template'] ?? 1) <= 0 || ($rule['from_item_set'] ?? 1) <= 0) {
                    throw new InvalidArgumentException('require_linked_by ids must be positive integers.');
                }
            }
        }
    }

    /**
     * @param bool $mayBeEmpty whether the profile may have no primary scope yet:
     *     an `optional` profile waiting for its ids, or a value corpus, which
     *     takes its source's ({@see \DRESearch\Settings\ProfileRegistry})
     */
    public static function fromArray(array $config, bool $mayBeEmpty = false): self
    {
        $extra = [];
        $configuredExtra = $config['extra_sources'] ?? [];
        if (!is_array($configuredExtra)) {
            throw new InvalidArgumentException('extra_sources must be an array.');
        }
        foreach ($configuredExtra as $source) {
            if (!is_array($source)) {
                throw new InvalidArgumentException('Every extra source must be an object.');
            }
            $linkedBy = $source['require_linked_by'] ?? [];
            if (!is_array($linkedBy)) {
                throw new InvalidArgumentException('require_linked_by must be a list of rules.');
            }
            $rules = [];
            foreach ($linkedBy as $rule) {
                if (!is_array($rule) || !is_array($rule['properties'] ?? null)) {
                    throw new InvalidArgumentException('Every require_linked_by rule must be an object with a properties list.');
                }
                $rules[] = [
                    'properties'    => array_values(array_map('strval', $rule['properties'])),
                    'from_template' => isset($rule['from_template']) ? (int) $rule['from_template'] : null,
                    'from_item_set' => isset($rule['from_item_set']) ? (int) $rule['from_item_set'] : null,
                ];
            }
            $extra[] = [
                'template_id' => isset($source['template_id']) ? (int) $source['template_id'] : null,
                'item_set_id' => isset($source['item_set_id']) ? (int) $source['item_set_id'] : null,
                'require_property' => isset($source['require_property']) && $source['require_property'] !== ''
                    ? (string) $source['require_property']
                    : null,
                'require_linked_by' => $rules,
                'corpus_count' => (bool) ($source['corpus_count'] ?? true),
            ];
        }
        return new self(
            isset($config['template_id']) ? (int) $config['template_id'] : null,
            isset($config['item_set_id']) ? (int) $config['item_set_id'] : null,
            $extra,
            $mayBeEmpty,
        );
    }

    /** No primary template or item set: nothing to index yet. */
    public function isEmpty(): bool
    {
        return $this->templateId === null && $this->itemSetId === null;
    }

    public function templateId(): ?int
    {
        return $this->templateId;
    }
    public function itemSetId(): ?int
    {
        return $this->itemSetId;
    }
    /** @return list<ExtraSource> */
    public function extraSources(): array
    {
        return $this->extraSources;
    }
}
