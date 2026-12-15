/**
 * Explicit association counts as sparkline bars; bars avoid implying a
 * time-series interpolation. The chronicles bar is there only where the corpus
 * counts chronicles (Subjects & tags), so the other term cards keep two bars.
 */
export function associationSeries(items = 0, publications = 0, chronicles?: number): number[] {
  const series = [Math.max(0, items), Math.max(0, publications)];
  if (chronicles !== undefined) series.push(Math.max(0, chronicles));
  return series;
}
