import * as React from 'react';

export interface AnchorItem {
  id: string;
  label: string;
}

export interface AnchorNavProps {
  items: AnchorItem[];
  ariaLabel: string;
  scrollContainerRef?: React.RefObject<HTMLElement>;
}

export function AnchorNav({ items, ariaLabel, scrollContainerRef }: AnchorNavProps) {
  const [activeId, setActiveId] = React.useState<string | null>(items[0]?.id ?? null);

  React.useEffect(() => {
    // Prefer an explicitly-threaded ref; otherwise look for the app scroll container in the DOM.
    // Fall back to null (viewport) for standalone / test environments where neither exists.
    const root: Element | null =
      scrollContainerRef?.current ??
      (document.querySelector('.app-main__scroll') as HTMLElement | null) ??
      null;
    // IntersectionObserver may not be available in all environments
    if (typeof IntersectionObserver === 'undefined') return;
    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((e) => e.isIntersecting)
          .sort((a, b) => b.intersectionRatio - a.intersectionRatio);
        if (visible[0]) setActiveId((visible[0].target as HTMLElement).id);
      },
      { root, rootMargin: '-30% 0px -60% 0px', threshold: [0, 0.25, 0.5, 1] },
    );
    items.forEach((it) => {
      const el = document.getElementById(it.id);
      if (el) observer.observe(el);
    });
    return () => observer.disconnect();
  }, [items, scrollContainerRef]);

  const activate = (id: string) => {
    const el = document.getElementById(id);
    el?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setActiveId(id);
  };

  const onChipKey = (e: React.KeyboardEvent<HTMLButtonElement>, idx: number) => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
      e.preventDefault();
      const next =
        e.key === 'ArrowRight'
          ? Math.min(idx + 1, items.length - 1)
          : Math.max(idx - 1, 0);
      activate(items[next].id);
      // Move DOM focus to the sibling chip
      const chips = (e.currentTarget.closest('[role="tablist"]') as HTMLElement | null)
        ?.querySelectorAll<HTMLElement>('[role="tab"]');
      chips?.[next]?.focus();
    }
    if (e.key === 'Home') {
      e.preventDefault();
      activate(items[0].id);
      const chips = (e.currentTarget.closest('[role="tablist"]') as HTMLElement | null)
        ?.querySelectorAll<HTMLElement>('[role="tab"]');
      chips?.[0]?.focus();
    }
    if (e.key === 'End') {
      e.preventDefault();
      activate(items[items.length - 1].id);
      const chips = (e.currentTarget.closest('[role="tablist"]') as HTMLElement | null)
        ?.querySelectorAll<HTMLElement>('[role="tab"]');
      chips?.[items.length - 1]?.focus();
    }
  };

  return (
    <div className="anchor-nav" role="tablist" aria-label={ariaLabel}>
      {items.map((it, idx) => (
        <button
          key={it.id}
          role="tab"
          aria-selected={it.id === activeId}
          className={[
            'anchor-nav__chip',
            it.id === activeId ? 'is-active' : '',
          ]
            .filter(Boolean)
            .join(' ')}
          onClick={() => activate(it.id)}
          onKeyDown={(e) => onChipKey(e, idx)}
        >
          {it.label}
        </button>
      ))}
    </div>
  );
}
