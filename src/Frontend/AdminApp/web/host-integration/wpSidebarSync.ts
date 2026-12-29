// src/Frontend/AdminApp/web/host-integration/wpSidebarSync.ts

const COUNT_CLASS = 'minpin-menu-count';

function matchesAppHref(href: string): string | null {
  try {
    const url = new URL(href, window.location.href);
    if (!url.pathname.endsWith('/admin.php')) return null;
    if (url.searchParams.get('page') !== 'minpin') return null;
    return url.searchParams.get('module') ?? 'home';
  } catch {
    return null;
  }
}

/** Entries of the app in the WordPress menu, without the top one: WordPress keeps that open itself. */
function entries(): { link: HTMLAnchorElement; moduleId: string }[] {
  return [...document.querySelectorAll<HTMLAnchorElement>('#adminmenu a:not(.menu-top)')].flatMap((link) => {
    const moduleId = matchesAppHref(link.getAttribute('href') ?? '');
    return moduleId === null ? [] : [{ link, moduleId }];
  });
}

export function wpSidebarSync() {
  return {
    setActive(active: string): void {
      for (const { link, moduleId } of entries()) {
        const on = moduleId === active;
        link.classList.toggle('current', on);
        link.closest('li')?.classList.toggle('current', on);
        if (on) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      }
    },

    /** The round counter WordPress itself puts next to "Comments" and "Plugins"; none for 0. */
    setCount(moduleId: string, count: number, text: string): void {
      const link = entries().find((entry) => entry.moduleId === moduleId)?.link;
      if (!link) return;
      link.querySelector(`.${COUNT_CLASS}`)?.remove();
      if (count <= 0) return;
      const badge = document.createElement('span');
      badge.className = `awaiting-mod ${COUNT_CLASS}`;
      const number = document.createElement('span');
      number.setAttribute('aria-hidden', 'true');
      number.textContent = count > 99 ? '99+' : String(count);
      const spoken = document.createElement('span');
      spoken.className = 'screen-reader-text';
      spoken.textContent = text;
      badge.append(number, spoken);
      link.append(' ', badge);
    },

    /** @param open opens a module in the app; false leaves the click to the browser */
    installClickIntercept(open: (moduleId: string) => boolean): () => void {
      const menu = document.getElementById('adminmenu');
      if (!menu) return () => {};

      const handler = (e: MouseEvent) => {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const link = (e.target as HTMLElement | null)?.closest('a');
        if (!link) return;
        const wrap = document.getElementById('wpwrap');
        const phoneMenu = wrap?.classList.contains('wp-responsive-open') ?? false;
        // In the phone menu the top entry only unfolds the ones under it.
        if (phoneMenu && link.classList.contains('menu-top')) return;

        const moduleId = matchesAppHref(link.getAttribute('href') ?? '');
        if (moduleId === null || !open(moduleId)) return;
        e.preventDefault();
        if (phoneMenu) document.querySelector<HTMLElement>('#wp-admin-bar-menu-toggle a')?.click();
      };

      menu.addEventListener('click', handler);
      return () => menu.removeEventListener('click', handler);
    },
  };
}
