/**
 * BookingsSearchField — M1.2
 *
 * Debounced search input for the bookings list. Maps to backend `search` param.
 *
 * ⌘K / Ctrl+K used to focus this field directly; Task 3 (2026-09-13 owner
 * fixes) gave the shortcut to the top-bar command palette instead — it opens
 * from anywhere on the screen and can jump straight to a booking, not just
 * filter the list already on screen. This field keeps its own debounced
 * search behaviour, just without the (now misleading) hint.
 *
 * Round 2 Task 6: the field widens while focused (`is-focus` on the wrapper;
 * the width lives in CSS) and reports focus through onFocusChange, so the
 * toolbar can fold its buttons away on phone while the admin types.
 */
import React, { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { IconSearch } from '@web/components/ui/Icons';

interface BookingsSearchFieldProps {
  value?: string;
  /** What is searched, for a list other than the bookings. */
  label?: string;
  placeholder?: string;
  onChange: (q: string) => void;
  /** Called with true on focus and false on blur. */
  onFocusChange?: (focused: boolean) => void;
  /** Override debounce delay in ms — for testing only (default 300). */
  _debounceMs?: number;
}

export function BookingsSearchField({
  value: externalValue,
  label = __('Search bookings', 'minpin'),
  placeholder = __('Search bookings…', 'minpin'),
  onChange,
  onFocusChange,
  _debounceMs = 300,
}: BookingsSearchFieldProps) {
  const [local, setLocal] = useState(externalValue ?? '');
  const [focused, setFocused] = useState(false);
  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  // Sync when external value changes (e.g. URL navigation)
  useEffect(() => {
    setLocal(externalValue ?? '');
  }, [externalValue]);

  function handleChange(e: React.ChangeEvent<HTMLInputElement>) {
    const v = (e.target as HTMLInputElement).value;
    setLocal(v);
    if (timerRef.current !== null) clearTimeout(timerRef.current);
    timerRef.current = setTimeout(() => {
      onChange(v.trim());
    }, _debounceMs);
  }

  function handleFocus(next: boolean) {
    setFocused(next);
    onFocusChange?.(next);
  }

  return (
    <div className={`bookings-search${focused ? ' is-focus' : ''}`}>
      <span className="bookings-search__icon" aria-hidden="true">
        <IconSearch size={14} />
      </span>
      <input
        type="search"
        className="bk-input"
        value={local}
        placeholder={placeholder}
        aria-label={label}
        onChange={handleChange}
        onInput={handleChange as React.FormEventHandler<HTMLInputElement>}
        onFocus={() => handleFocus(true)}
        onBlur={() => handleFocus(false)}
      />
    </div>
  );
}
