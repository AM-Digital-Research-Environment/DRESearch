/**
 * Stylelint: bug-catching rules only (unknown properties, units and
 * selectors, invalid hex, duplicate declarations, shorthand overrides…), not a
 * house style. Prettier formats; `npm run lint:tokens` (DRE-theme's rules,
 * vendored) owns the design tokens. The set is DRE-theme's stylelint.config.mjs
 * without its Sass rules, so the theme and this module catch the same mistakes.
 *
 * Covers the shared stylesheets, the host stylesheet and every component's
 * <style> block (read through postcss-html).
 */
export default {
  ignoreFiles: ['asset/dist/**', 'node_modules/**', 'test-results/**'],
  overrides: [{ files: ['**/*.svelte'], customSyntax: 'postcss-html' }],
  rules: {
    'annotation-no-unknown': true,
    'at-rule-descriptor-no-unknown': true,
    'at-rule-no-unknown': true,
    'block-no-empty': true,
    'color-no-invalid-hex': true,
    'declaration-block-no-duplicate-custom-properties': true,
    // Consecutive duplicates are deliberate fallbacks (`height: 100vh;
    // height: 100dvh;`); anything else is a leftover.
    'declaration-block-no-duplicate-properties': [
      true,
      {
        ignore: [
          'consecutive-duplicates-with-different-syntaxes',
          'consecutive-duplicates-with-different-values',
        ],
      },
    ],
    'declaration-block-no-shorthand-property-overrides': true,
    'font-family-no-missing-generic-family-keyword': true,
    'function-calc-no-unspaced-operator': true,
    'keyframe-block-no-duplicate-selectors': true,
    'keyframe-declaration-no-important': true,
    'media-feature-name-no-unknown': true,
    'named-grid-areas-no-invalid': true,
    'no-duplicate-at-import-rules': true,
    'no-invalid-double-slash-comments': true,
    'no-invalid-position-at-import-rule': true,
    'property-no-unknown': true,
    'selector-anb-no-unmatchable': true,
    // :global() is Svelte's escape from component scoping.
    'selector-pseudo-class-no-unknown': [true, { ignorePseudoClasses: ['global'] }],
    'selector-pseudo-element-no-unknown': true,
    'selector-type-no-unknown': [true, { ignore: ['custom-elements'] }],
    'string-no-newline': true,
    'unit-no-unknown': true,
    // A focus ring is a box-shadow plus `outline: 2px solid transparent`:
    // forced-colours mode drops the shadow and paints the outline, so
    // `outline: none` / `0` leaves no focus indicator at all (DRE-theme
    // docs/DESIGN-INTEGRATION.md, "Focus").
    'declaration-property-value-disallowed-list': [
      { '/^outline(-style|-width)?$/': ['/^none$/', '/^0(px)?$/'] },
      {
        message:
          'Use `outline: 2px solid transparent` beside a box-shadow ring, never `outline: none` or `0`.',
      },
    ],
  },
};
