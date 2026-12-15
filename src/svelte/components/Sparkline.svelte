<script lang="ts">
  interface Props {
    values: number[];
    label: string;
  }
  const { values, label }: Props = $props();
  const max = $derived(Math.max(1, ...values));
  // 17 viewBox units per bar, drawn at 1/16 rem each: two bars are 2.125rem.
  const width = $derived(values.length * 17);
</script>

<svg
  class="dre-spark"
  viewBox="0 0 {width} 14"
  style:width="{width / 16}rem"
  role="img"
  aria-label={label}
>
  {#each values as value, i (i)}
    <rect
      x={i * 17 + 2}
      y={13 - (value / max) * 12}
      width="13"
      height={(value / max) * 12}
      rx="1"
    />
  {/each}
</svg>

<style>
  .dre-spark {
    flex: none;
    height: 0.875rem;
    fill: var(--type-entity-term, #d57912);
    opacity: 0.78;
  }
  /* Theme mode, not OS preference — see DESIGN.md §9 "Mode selectors". */
  :global([data-theme='dark']) .dre-spark {
    opacity: 0.95;
  }
</style>
