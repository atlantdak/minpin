/**
 * ViewsMenu — round 2 Task 6.
 *
 * The toolbar's "Views" button (right end of the row) and its menu: "All
 * bookings", three suggested views, the user's saved views (each with an
 * inline Rename / Delete row behind "⋯"), and "Save current view…".
 *
 * The trigger names the view the list matches exactly, in the brand "on"
 * look; otherwise it reads "Views". The menu is a Popover (a bottom sheet on
 * phone). Presentational — the page applies, saves, renames and deletes.
 */
import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { FOCUSABLE_SELECTOR } from '@web/components/overlay/useFocusTrap';
import { Button } from '@web/components/ui/Button';
import {
  IconBookmark,
  IconCheck,
  IconChevronDown,
  IconEdit2,
  IconMoreHorizontal,
  IconPlus,
  IconTrash2,
} from '@web/components/ui/Icons';
import type { BookingPreset } from './bookingPresets';

export interface ViewsMenuProps {
  /** Suggested views (builtinPresets()), with descriptions. */
  suggested: BookingPreset[];
  /** The user's saved views. */
  views: BookingPreset[];
  /** Id of the suggested or saved view the list matches exactly, or null. */
  matchedId: string | null;
  /** Any filter (search included) is set — "All bookings" is checked only without one. */
  hasFilter: boolean;
  /** Why "Save current view…" can't save right now (no filters, the 30-view limit), or null. */
  saveBlockedHint: string | null;
  onShowAll: () => void;
  onApply: (view: BookingPreset) => void;
  onSave: () => void;
  onRename: (id: string) => void;
  onDelete: (id: string) => void;
  disabled?: boolean;
}

export function ViewsMenu({
  suggested,
  views,
  matchedId,
  hasFilter,
  saveBlockedHint,
  onShowAll,
  onApply,
  onSave,
  onRename,
  onDelete,
  disabled,
}: ViewsMenuProps) {
  const [open, setOpen] = useState(false);
  // The saved view whose Rename / Delete row is showing — one at a time.
  const [actionsId, setActionsId] = useState<string | null>(null);
  // Bumped after a delete, to put focus back inside the menu (the pressed button is gone).
  const [refocus, setRefocus] = useState(0);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);

  const matched = [...suggested, ...views].find((view) => view.id === matchedId) ?? null;

  // Opening (or deleting a view) moves focus to the checked item, else the first control — so the
  // keyboard starts inside the menu. Escape closes it and returns focus to the trigger (Popover /
  // the sheet's Dialog).
  useEffect(() => {
    if (!open) return;
    const raf = requestAnimationFrame(() => {
      const panel = panelRef.current;
      if (!panel) return;
      const target =
        panel.querySelector<HTMLElement>('[role="menuitemradio"][aria-checked="true"]') ??
        panel.querySelector<HTMLElement>(FOCUSABLE_SELECTOR);
      target?.focus();
    });
    return () => cancelAnimationFrame(raf);
  }, [open, refocus]);

  function close(): void {
    setOpen(false);
    setActionsId(null);
  }

  /** Closes the menu with focus on the trigger — where a dialog opened next returns it. */
  function closeToTrigger(): void {
    triggerRef.current?.focus();
    close();
  }

  const item = (label: string, checked: boolean, onClick: () => void, description?: string) => (
    <button
      type="button"
      role="menuitemradio"
      aria-checked={checked}
      className="tb-menu__item"
      onClick={onClick}
    >
      <span className="tb-menu__text">
        <span>{label}</span>
        {description && <small>{description}</small>}
      </span>
      {checked && <IconCheck size={16} className="tb-menu__check" />}
    </button>
  );

  const row = (view: BookingPreset, own: boolean) => {
    const actionsOpen = own && actionsId === view.id;
    const apply = () => {
      closeToTrigger();
      onApply(view);
    };
    return (
      <React.Fragment key={view.id}>
        <div className="views-row">
          {item(view.label, view.id === matchedId, apply, view.description)}
          {own && (
            <button
              type="button"
              className="views-row__more"
              aria-label={sprintf(__('Actions for %s', 'minpin'), view.label)}
              aria-expanded={actionsOpen}
              onClick={() => setActionsId(actionsOpen ? null : view.id)}
            >
              <IconMoreHorizontal size={16} />
            </button>
          )}
        </div>
        {actionsOpen && (
          <div className="views-row__acts">
            <Button
              variant="outline"
              size="sm"
              className="views-row__act"
              onClick={() => {
                closeToTrigger();
                onRename(view.id);
              }}
            >
              <IconEdit2 size={14} />
              {__('Rename', 'minpin')}
            </Button>
            <Button
              variant="ghost"
              size="sm"
              className="views-row__act views-row__act--danger"
              onClick={() => {
                setActionsId(null);
                onDelete(view.id);
                setRefocus((n) => n + 1);
              }}
            >
              <IconTrash2 size={14} />
              {__('Delete', 'minpin')}
            </Button>
          </div>
        )}
      </React.Fragment>
    );
  };

  const saveBlocked = saveBlockedHint !== null;

  return (
    <>
      <button
        ref={triggerRef}
        type="button"
        className={['toolbar-btn', 'views-btn', matched ? 'is-on' : ''].filter(Boolean).join(' ')}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={matched ? sprintf(__('Views: %s', 'minpin'), matched.label) : __('Views', 'minpin')}
        disabled={disabled}
        onClick={() => (open ? close() : setOpen(true))}
      >
        <IconBookmark size={16} />
        <span className="toolbar-btn__label">{matched ? matched.label : __('Views', 'minpin')}</span>
        <IconChevronDown size={14} className="toolbar-btn__chev" />
      </button>
      <Popover
        open={open}
        onClose={close}
        anchorRef={triggerRef}
        placement="bottom-end"
        label={__('Views', 'minpin')}
        closeOnFocusOut
      >
        <div ref={panelRef} role="dialog" aria-label={__('Views', 'minpin')} className="tb-menu tb-menu--views">
          <div role="group">
            {item(__('All bookings', 'minpin'), !hasFilter, () => {
              closeToTrigger();
              onShowAll();
            })}
          </div>

          <div className="tb-menu__title" aria-hidden="true">
            {__('Suggested', 'minpin')}
          </div>
          <div role="group" aria-label={__('Suggested', 'minpin')}>
            {suggested.map((view) => row(view, false))}
          </div>

          <div className="tb-menu__title" aria-hidden="true">
            {__('Your views', 'minpin')}
          </div>
          {views.length > 0 ? (
            <div role="group" aria-label={__('Your views', 'minpin')}>
              {views.map((view) => row(view, true))}
            </div>
          ) : (
            <p className="tb-menu__empty">{__('Save the filters you use often — they appear here.', 'minpin')}</p>
          )}

          <hr className="tb-menu__divider" />
          <button
            type="button"
            className="tb-menu__item tb-menu__item--brand"
            aria-disabled={saveBlocked ? 'true' : undefined}
            onClick={() => {
              if (saveBlocked) return;
              closeToTrigger();
              onSave();
            }}
          >
            <IconPlus size={16} />
            <span className="tb-menu__text">
              <span>{__('Save current view…', 'minpin')}</span>
              {saveBlockedHint && <small>{saveBlockedHint}</small>}
            </span>
          </button>
        </div>
      </Popover>
    </>
  );
}
