// The chosen block in the preview. The page cannot reach into the frame, so the
// mark is a style inside the picture of the email: the server names the blocks
// (`annotate`), and the frame still runs nothing and shares nothing.
import type { EmailBlock } from '../../../routeParams';

export function hasBlock(html: string, block: EmailBlock): boolean {
  return html.includes(`data-minpin-block="${block}"`);
}

const SAFE_COLOR = /^[#\w\s(),.%/-]+$/;

export function markBlock(html: string, block: EmailBlock | undefined, color: string): string {
  if (!block || !hasBlock(html, block)) return html;
  const line = SAFE_COLOR.test(color) ? color : 'Highlight';
  const style =
    // The light edge keeps the line visible on any color of the email.
    `[data-minpin-block="${block}"]{outline:3px solid ${line}!important;outline-offset:-3px;` +
    'box-shadow:inset 0 0 0 5px rgba(255,255,255,.85);' +
    // Where a browser knows it, a long email opens on the block.
    'scroll-initial-target:nearest;scroll-margin:48px}';
  return html.replace('</head>', () => `<style>${style}</style></head>`);
}
