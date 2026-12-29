import { __, _n, sprintf } from '@wordpress/i18n';
import * as React from 'react';

export interface ComboboxItem {
  id: string;
  label: string;
  detail?: React.ReactNode;
  disabled?: boolean;
}

export interface ComboboxProps {
  items: ComboboxItem[];
  value?: string;
  onChange?: (q: string) => void;
  onSelect: (item: ComboboxItem) => void;
  ariaLabel: string;
  placeholder?: string;
  emptyText?: string;
  filter?: (q: string, items: ComboboxItem[]) => ComboboxItem[];
  renderItem?: (item: ComboboxItem) => React.ReactNode;
  /** id of the <input>, so a <label for> can name it. */
  id?: string;
  /** Disabled input; the list opens neither on focus nor from the keyboard. */
  disabled?: boolean;
  /** aria-invalid="true" on the input. */
  invalid?: boolean;
  /** aria-describedby of the input (help, error). */
  describedBy?: string;
  /**
   * The chosen item's label, shown in the field while the list is closed
   * (uncontrolled query only). Focus clears the query and moves this text to
   * the placeholder, so typing searches instead of editing the label.
   */
  selectedLabel?: string;
  /** Cap on the shown results (long lists such as time zones). */
  maxResults?: number;
  /** Item always listed first when it matches the query (or the query is empty). */
  pinnedId?: string;
}

const defaultFilter = (q: string, items: ComboboxItem[]) =>
  items.filter((i) => i.label.toLowerCase().includes(q.toLowerCase()));

export function Combobox({
  items,
  value: ctrl,
  onChange,
  onSelect,
  ariaLabel,
  placeholder,
  emptyText = __('No results', 'minpin'),
  filter = defaultFilter,
  renderItem,
  id,
  disabled = false,
  invalid = false,
  describedBy,
  selectedLabel,
  maxResults,
  pinnedId,
}: ComboboxProps) {
  const [internal, setInternal] = React.useState('');
  const value = ctrl ?? internal;
  const setValue = (v: string) => {
    if (ctrl == null) setInternal(v);
    onChange?.(v);
  };
  const [open, setOpen] = React.useState(false);
  const [activeIdx, setActiveIdx] = React.useState(-1);
  const listId = React.useId();
  // The chosen label stands in the field only for an uncontrolled query.
  const labelMode = selectedLabel != null && ctrl == null;

  const filtered = React.useMemo(() => {
    let list = value ? filter(value, items) : items;
    if (pinnedId != null) {
      const pinned = items.find((it) => it.id === pinnedId);
      if (pinned && (!value || list.includes(pinned))) {
        list = [pinned, ...list.filter((it) => it !== pinned)];
      }
    }
    return maxResults != null ? list.slice(0, maxResults) : list;
  }, [value, items, filter, pinnedId, maxResults]);

  // A list at the bottom of the page opens below the visible part; the field must stay in view too.
  const rootRef = React.useRef<HTMLDivElement>(null);
  React.useEffect(() => {
    if (!open) return;
    rootRef.current?.querySelector('[role="listbox"]')?.scrollIntoView?.({ block: 'nearest' });
    rootRef.current?.querySelector('input')?.scrollIntoView?.({ block: 'nearest' });
  }, [open, filtered.length]);

  const openList = () => {
    if (disabled) return;
    if (!open && labelMode) setInternal('');
    setOpen(true);
  };

  /**
   * Commits a pick: closes the list and — in label mode — clears the typed
   * query so the input goes back to showing `selectedLabel`. Selecting by
   * mouse (mousedown + preventDefault) never blurs the input, so without
   * this the next keystroke would land after whatever partial query was
   * still in `value`/`internal`, splicing typed text onto the old query
   * instead of starting a fresh one from the typed text alone (review fix 7).
   */
  const pick = (item: ComboboxItem) => {
    onSelect(item);
    setOpen(false);
    if (labelMode) setInternal('');
  };

  const enabledIdx = filtered
    .map((it, i) => (it.disabled ? -1 : i))
    .filter((i) => i >= 0);

  const moveActive = (dir: 1 | -1) => {
    const cur = enabledIdx.indexOf(activeIdx);
    const next =
      cur < 0
        ? dir === 1
          ? enabledIdx[0]
          : enabledIdx[enabledIdx.length - 1]
        : enabledIdx[Math.min(Math.max(cur + dir, 0), enabledIdx.length - 1)];
    setActiveIdx(next ?? -1);
  };

  const onKey = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (disabled) return;
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      openList();
      moveActive(1);
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault();
      moveActive(-1);
    }
    if (e.key === 'Home') {
      e.preventDefault();
      setActiveIdx(enabledIdx[0] ?? -1);
    }
    if (e.key === 'End') {
      e.preventDefault();
      setActiveIdx(enabledIdx[enabledIdx.length - 1] ?? -1);
    }
    if (
      e.key === 'Enter' &&
      activeIdx >= 0 &&
      filtered[activeIdx] &&
      !filtered[activeIdx].disabled
    ) {
      e.preventDefault();
      pick(filtered[activeIdx]);
    }
    if (e.key === 'Escape') {
      if (open) {
        // Inside a dialog Escape closes the list first, not the dialog.
        e.stopPropagation();
        setOpen(false);
      }
      else if (value) setValue('');
    }
  };

  return (
    <div
      ref={rootRef}
      className="combobox"
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget as Node)) setOpen(false);
      }}
    >
      <input
        id={id}
        role="combobox"
        aria-label={ariaLabel}
        aria-invalid={invalid ? 'true' : undefined}
        aria-describedby={describedBy}
        aria-expanded={open}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={open && activeIdx >= 0 ? `${listId}-${activeIdx}` : undefined}
        autoComplete="off"
        type="text"
        className={invalid ? 'bk-input bk-input--error' : 'bk-input'}
        disabled={disabled}
        value={labelMode && !open ? selectedLabel : value}
        placeholder={labelMode && open ? selectedLabel : placeholder}
        onFocus={openList}
        onChange={(e) => {
          if (disabled) return;
          const raw = (e.target as HTMLInputElement).value;
          // The field was showing `selectedLabel` (closed, label mode) right
          // before this keystroke — a real browser applies the keystroke to
          // that displayed text, so `raw` arrives as the label with the
          // typed text spliced in (e.g. "Zone 5" + "9" → "Zone 59"), not the
          // typed text alone. Strip the label prefix back off so the query
          // starts fresh from what was actually typed (review fix 7).
          const wasShowingLabel = labelMode && !open && selectedLabel != null;
          const next = wasShowingLabel && raw.startsWith(selectedLabel as string) ? raw.slice((selectedLabel as string).length) : raw;
          setValue(next);
          setOpen(true);
          const firstEnabled = filtered.findIndex((it) => !it.disabled);
          setActiveIdx(firstEnabled);
        }}
        onKeyDown={onKey}
      />
      <span className="visually-hidden" aria-live="polite">
        {open ? sprintf(/* translators: 1: number, 2: what is searched. */ _n('%1$d result: %2$s', '%1$d results: %2$s', filtered.length, 'minpin'), filtered.length, ariaLabel) : ''}
      </span>
      {open && (
        <ul id={listId} role="listbox" className="combobox__list">
          {filtered.length === 0 && (
            <li className="combobox__empty">{emptyText}</li>
          )}
          {filtered.map((it, i) => (
            <li
              key={it.id}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={i === activeIdx}
              aria-disabled={it.disabled}
              className={['combobox__option', i === activeIdx ? 'is-active' : '']
                .filter(Boolean)
                .join(' ')}
              onMouseEnter={() => setActiveIdx(it.disabled ? -1 : i)}
              onMouseDown={(e) => {
                e.preventDefault();
                if (!it.disabled) pick(it);
              }}
            >
              {renderItem ? renderItem(it) : it.label}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
