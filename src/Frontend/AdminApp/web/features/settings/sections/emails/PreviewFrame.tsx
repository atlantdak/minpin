// The email itself, in a frame of its own: no scripts, no access to the page
// (an empty `sandbox`), nothing loaded by address (`srcdoc`). The page cannot
// look inside either, so the frame has a fixed height and scrolls.
import * as React from 'react';

export type PreviewDevice = 'desktop' | 'phone';

/** Widths the email is laid out at; a narrower place shows it scaled down. */
const WIDTHS: Record<PreviewDevice, number> = { desktop: 664, phone: 375 };

/** Links aim at a new tab, which the sandbox forbids — a click does nothing. */
function withDeadLinks(html: string): string {
  const base = '<base target="_blank">';
  return /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, (head) => head + base) : base + html;
}

export interface PreviewFrameProps {
  html: string;
  title: string;
  device: PreviewDevice;
}

export function PreviewFrame({ html, title, device }: PreviewFrameProps) {
  const box = React.useRef<HTMLDivElement>(null);
  const [size, setSize] = React.useState({ width: 0, height: 0 });
  React.useLayoutEffect(() => {
    const el = box.current;
    if (!el) return;
    const measure = () => setSize({ width: el.clientWidth, height: el.clientHeight });
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(measure);
    observer.observe(el);
    return () => observer.disconnect();
  }, []);

  // Each version gets a frame of its own: a new `srcdoc` in the same frame would
  // add a step to the browser's history. The old one stays until the new is ready.
  const [shown, setShown] = React.useState(html);
  const versions = shown === html ? [html] : [shown, html];

  const width = Math.max(WIDTHS[device], size.width);
  const scale = size.width > 0 ? size.width / width : 1;
  return (
    <div ref={box} className={`em-frame em-frame--${device}`}>
      {versions.map((version) => {
        const pending = version !== shown;
        return (
          <iframe
            key={version}
            title={pending ? undefined : title}
            aria-hidden={pending ? 'true' : undefined}
            tabIndex={pending ? -1 : undefined}
            className={pending ? 'is-pending' : undefined}
            sandbox=""
            srcDoc={withDeadLinks(version)}
            onLoad={() => setShown(version)}
            style={{ width: `${width}px`, height: `${size.height / scale}px`, transform: `scale(${scale})` }}
          />
        );
      })}
    </div>
  );
}
