/**
 * Cuts the opening lines at exactly `lines` rendered lines and fades only the
 * last one. The excerpt keeps its formatting (headings, paragraphs, lists), so
 * a line isn't one fixed height: the bottom of each line is measured from the
 * text itself, the way the reader's theme and screen lay it out.
 */
export function clampLines(el: HTMLElement, lines: number): void {
  const top = el.getBoundingClientRect().top;
  const rows: { top: number; bottom: number }[] = [];
  const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
  const range = document.createRange();

  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    if (!node.nodeValue?.trim()) continue;
    range.selectNodeContents(node);
    for (const rect of Array.from(range.getClientRects())) {
      if (!rect.width || !rect.height) continue;
      const row = rows.find((r) => rect.top < r.bottom - 1 && rect.bottom > r.top + 1);
      if (row) {
        row.top = Math.min(row.top, rect.top);
        row.bottom = Math.max(row.bottom, rect.bottom);
      } else {
        rows.push({ top: rect.top, bottom: rect.bottom });
      }
    }
  }

  // Not laid out (a hidden tab): keep the CSS fallback until it is.
  if (!rows.length) return;

  rows.sort((a, b) => a.top - b.top);
  const last = rows[Math.min(lines, rows.length) - 1];
  el.style.setProperty('--teaser-height', `${Math.ceil(last.bottom - top)}px`);
  el.style.setProperty('--teaser-fade', `${Math.ceil(last.bottom - last.top)}px`);
}

/** Re-measures when the width changes (rotation, sidebar, window size), not on every redraw. */
export function watchLines(el: HTMLElement, lines: number): () => void {
  let width = -1;
  const observer = new ResizeObserver(() => {
    if (el.clientWidth === width) return;
    width = el.clientWidth;
    clampLines(el, lines);
  });
  observer.observe(el);
  document.fonts?.ready.then(() => clampLines(el, lines));

  return () => observer.disconnect();
}
