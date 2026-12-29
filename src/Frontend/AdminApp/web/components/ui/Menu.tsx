import { __ } from '@wordpress/i18n';
import * as React from 'react';
import { Popover } from '@web/components/overlay/Popover';

export interface MenuItem {
  id: string;
  label: React.ReactNode;
  icon?: React.ReactNode;
  /** Renders the item as a real `<a>` instead of a `<button>` (e.g. "Your profile", "Log out"). */
  href?: string;
  destructive?: boolean;
  disabled?: boolean;
  /** Draws a separator line above this item (e.g. between safe and destructive actions). */
  dividerBefore?: boolean;
  /** Heading above this item: the first of a named group. */
  groupLabel?: string;
  /** Small muted second line under the label (e.g. "3 of 5 change, the rest stay as they are"). */
  description?: React.ReactNode;
  /** Optional for link items — the anchor's own navigation is the primary action. */
  onSelect?: (id: string) => void;
}

export interface MenuProps {
  trigger: React.ReactElement;
  items: MenuItem[];
  align?: 'start' | 'end';
  ariaLabel?: string;
  /** Extra classes on the menu itself. */
  className?: string;
  /** Non-interactive content (e.g. name + email) shown above the items. */
  header?: React.ReactNode;
  /** Non-interactive content shown after the items, with a divider above. */
  footer?: React.ReactNode;
}

export function Menu({ trigger, items, align = 'start', ariaLabel = __('Menu', 'minpin'), className, header, footer }: MenuProps) {
  const [open, setOpen] = React.useState(false);
  const [focusIdx, setFocusIdx] = React.useState(-1);
  const triggerRef = React.useRef<HTMLElement>(null);
  const menuRef = React.useRef<HTMLDivElement>(null);

  // Popover positions the panel, flips it above the trigger when there is no
  // room below, and — for ITS OWN two dismissal paths (Escape, an outside
  // pointerdown) — closes and refocuses the trigger by itself; on phone it
  // swaps the panel for a Dialog bottom sheet. Selecting an item is Menu's
  // own close path, not Popover's, so Menu refocuses the trigger for it here
  // (closeAndRefocus). Tab uses plain close(), with no refocus: the browser
  // is about to move focus on by itself, and pulling it back to the trigger
  // would fight that (this is the bug fixed in review round 1).
  const close = React.useCallback(() => setOpen(false), []);
  const closeAndRefocus = React.useCallback(() => {
    setOpen(false);
    triggerRef.current?.focus();
  }, []);

  // Sync DOM focus when focusIdx changes (Arrow/Home/End keys inside menu)
  React.useEffect(() => {
    if (!open || focusIdx < 0) return;
    const menu = menuRef.current;
    if (!menu) return;
    const menuitems = menu.querySelectorAll<HTMLElement>('[role="menuitem"]');
    menuitems[focusIdx]?.focus();
  }, [focusIdx, open]);

  const enabledIdx = items.map((it, i) => (it.disabled ? -1 : i)).filter((i) => i >= 0);
  const moveFocus = (dir: 1 | -1) => {
    const cur = enabledIdx.indexOf(focusIdx);
    const next =
      cur < 0
        ? dir === 1
          ? enabledIdx[0]
          : enabledIdx[enabledIdx.length - 1]
        : enabledIdx[Math.min(Math.max(cur + dir, 0), enabledIdx.length - 1)];
    setFocusIdx(next ?? -1);
  };

  const onKey = (e: React.KeyboardEvent) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      moveFocus(1);
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault();
      moveFocus(-1);
    }
    if (e.key === 'Home') {
      e.preventDefault();
      setFocusIdx(enabledIdx[0] ?? -1);
    }
    if (e.key === 'End') {
      e.preventDefault();
      setFocusIdx(enabledIdx[enabledIdx.length - 1] ?? -1);
    }
    if (e.key === 'Tab') {
      // Deliberately no preventDefault and no refocus: the browser is about
      // to carry focus on to whatever's next in tab order, and forcing it
      // back to the trigger here would fight that (review round 1 fix).
      close();
    }
    if (e.key === 'Enter' && focusIdx >= 0) {
      // The browser's own click would come after the focus has moved, and press the trigger instead.
      e.preventDefault();
      menuRef.current?.querySelectorAll<HTMLElement>('[role="menuitem"]')[focusIdx]?.click();
    }
  };

  // Trigger-keyboard open: after opening, move focus into the menu's first enabled item
  const onTriggerKey = (e: React.KeyboardEvent) => {
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
      e.preventDefault();
      setOpen(true);
      setFocusIdx(enabledIdx[0] ?? -1);
      requestAnimationFrame(() => {
        const menu = menuRef.current;
        if (!menu) return;
        const first = menu.querySelector<HTMLElement>('[role="menuitem"]:not([disabled])');
        first?.focus();
      });
    }
  };

  const triggerEl = React.cloneElement(trigger, {
    ref: triggerRef,
    onClick: (e: React.MouseEvent) => {
      trigger.props.onClick?.(e);
      setOpen((v) => !v);
    },
    onKeyDown: (e: React.KeyboardEvent) => {
      trigger.props.onKeyDown?.(e);
      onTriggerKey(e);
    },
    'aria-haspopup': 'menu',
    'aria-expanded': open,
  });

  return (
    <span className="menu-root">
      {triggerEl}
      <Popover
        open={open}
        onClose={close}
        anchorRef={triggerRef}
        placement={align === 'end' ? 'bottom-end' : 'bottom-start'}
        label={ariaLabel}
      >
        <div
          ref={menuRef}
          className={['menu', `menu--${align}`, className].filter(Boolean).join(' ')}
          role="menu"
          aria-label={ariaLabel}
          onKeyDown={onKey}
          tabIndex={-1}
        >
          {header && (
            <div className="menu__header" role="presentation">
              {header}
            </div>
          )}
          {items.map((it, i) => {
            const itemClassName = [
              'menu__item',
              it.destructive ? 'menu__item--danger' : '',
              it.description ? 'menu__item--stacked' : '',
              i === focusIdx ? 'menu__item--focus' : '',
            ]
              .filter(Boolean)
              .join(' ');
            const itemContent = (
              <>
                {it.icon && (
                  <span className="menu__icon" aria-hidden="true">
                    {it.icon}
                  </span>
                )}
                {it.description ? (
                  <span className="menu__item-text">
                    <span className="menu__item-label">{it.label}</span>
                    <span className="menu__item-description">{it.description}</span>
                  </span>
                ) : (
                  <span>{it.label}</span>
                )}
              </>
            );
            const onItemActivate = () => {
              it.onSelect?.(it.id);
              closeAndRefocus();
            };
            // Not a menuitem, so Arrow/Home/End indexing over [role="menuitem"] is unaffected.
            const divider = (
              <>
                {it.dividerBefore && i > 0 ? <div role="separator" className="menu__divider" /> : null}
                {it.groupLabel ? <div role="presentation" className="menu__group">{it.groupLabel}</div> : null}
              </>
            );

            if (it.href) {
              return (
                <React.Fragment key={it.id}>
                {divider}
                <a
                  role="menuitem"
                  href={it.href}
                  tabIndex={i === focusIdx ? 0 : -1}
                  aria-disabled={it.disabled || undefined}
                  className={itemClassName}
                  onClick={onItemActivate}
                  onMouseEnter={() => setFocusIdx(i)}
                >
                  {itemContent}
                </a>
                </React.Fragment>
              );
            }

            return (
              <React.Fragment key={it.id}>
              {divider}
              <button
                role="menuitem"
                type="button"
                tabIndex={i === focusIdx ? 0 : -1}
                disabled={it.disabled}
                className={itemClassName}
                onClick={onItemActivate}
                onMouseEnter={() => setFocusIdx(i)}
              >
                {itemContent}
              </button>
              </React.Fragment>
            );
          })}
          {footer && (
            <>
              <div role="separator" className="menu__divider" />
              <div className="menu__footer" role="presentation">
                {footer}
              </div>
            </>
          )}
        </div>
      </Popover>
    </span>
  );
}
