// A list of records with an order (questions of an add-on): add, edit, move, turn on and off,
// delete. The records are described by the server, so an add-on brings no script of its own.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { itemsOf, type SettingItem, type SettingItemForm } from '@core/schemas/settings.schema';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { Button } from '@web/components/ui/Button';
import { IconChevronDown, IconGripVertical, IconPlus, IconTrash2 } from '@web/components/ui/Icons';
import { DRAG_ROW, useBlockDrag } from '../sections/emails/design/useBlockDrag';
import { valuesEqual } from '../lib/draft';
import { ChangedDot, FieldShell, fieldIds } from './FieldShell';
import { ItemDialog } from './ItemDialog';
import { itemSummary, itemTitle, newItem, shownFields } from './itemForm';
import type { SettingsFieldProps } from './types';
import './itemsField.css';

export function ItemsField(props: SettingsFieldProps) {
  return props.field.item ? <Items {...props} form={props.field.item} /> : null;
}

function Items({ field, form, value, savedValue, onChange, error, idPrefix, hideReadOnlyNote }: SettingsFieldProps & { form: SettingItemForm }) {
  const ids = fieldIds(idPrefix, field.key);
  const items = itemsOf(value);
  const saved = itemsOf(savedValue);
  const locked = field.read_only;
  const [open, setOpen] = React.useState<{ item: SettingItem; isNew: boolean } | null>(null);
  const [removing, setRemoving] = React.useState<SettingItem | null>(null);
  const [said, setSaid] = React.useState('');
  const fixed = Object.keys(form.names ?? {}).length > 0;
  const atLimit = field.max_items !== null && items.length >= field.max_items;
  const idOf = (item: SettingItem) => String(item.id);
  const elementId = (part: string, id: string) => `${ids.control}-${part}-${id}`;
  const order = items.map(idOf);
  const orderKey = order.join();

  // The focus of a moved or deleted row must not fall out of the list.
  const refocus = React.useRef<string | null>(null);
  React.useLayoutEffect(() => {
    if (refocus.current) document.getElementById(refocus.current)?.focus();
    refocus.current = null;
  }, [orderKey]);

  const move = (id: string, to: number) => {
    const from = order.indexOf(id);
    if (to < 0 || to >= items.length || to === from) return;
    const next = items.filter((item) => idOf(item) !== id);
    next.splice(to, 0, items[from]);
    /* translators: 1: an entry of a list, 2: its new place, 3: how many entries there are. */
    setSaid(sprintf(__('%1$s: place %2$d of %3$d', 'minpin'), itemTitle(form, items[from]), to + 1, items.length));
    onChange(next);
  };
  const { drag, list, handleProps } = useBlockDrag({ order, onMove: move });

  const byKeyboard = (id: string) => (event: React.KeyboardEvent<HTMLElement>) => {
    const step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
    if (step === 0) return;
    event.preventDefault();
    refocus.current = elementId('grip', id);
    move(id, order.indexOf(id) + step);
  };
  const byButton = (id: string, step: -1 | 1) => {
    const to = order.indexOf(id) + step;
    // At the end of the list this button is off: the other one keeps the focus.
    const atEnd = to === 0 || to === items.length - 1;
    refocus.current = elementId((step < 0) === atEnd ? 'down' : 'up', id);
    move(id, to);
  };

  const put = (item: SettingItem) => {
    // The button of the empty list is gone with the first entry.
    if (items.length === 0) refocus.current = elementId('open', idOf(item));
    onChange(order.includes(idOf(item)) ? items.map((old) => (idOf(old) === idOf(item) ? item : old)) : [...items, item]);
    setOpen(null);
  };
  const remove = (item: SettingItem) => {
    const at = order.indexOf(idOf(item));
    const next = items.filter((other) => other !== item);
    const neighbour = next[Math.min(at, next.length - 1)];
    refocus.current = neighbour ? elementId('open', idOf(neighbour)) : null;
    onChange(next);
    setRemoving(null);
  };

  const row = (item: SettingItem, index: number) => {
    const id = idOf(item);
    const title = itemTitle(form, item);
    const on = form.switch_key === null || item[form.switch_key] === true;
    const before = saved.find((other) => other.id === item.id);
    const className = ['it-row', on ? '' : 'is-off', drag?.id === id ? 'is-drag' : ''].filter(Boolean).join(' ');
    return (
      <li key={id} className={className} {...{ [DRAG_ROW]: id }}>
        <button
          type="button"
          id={elementId('grip', id)}
          className="it-btn it-btn--grip"
          disabled={locked}
          title={__('Drag, or press the up and down arrow keys', 'minpin')}
          /* translators: %s: a part of the email, e.g. "Logo". */
          aria-label={sprintf(__('Move %s', 'minpin'), title)}
          aria-describedby={`${ids.control}-move-help`}
          onKeyDown={byKeyboard(id)}
          {...handleProps(id)}
        >
          <IconGripVertical size={16} />
        </button>
        <span className="it-row__txt">
          <span className="it-row__name">
            <button
              type="button"
              id={elementId('open', id)}
              className="it-row__open"
              aria-haspopup="dialog"
              disabled={locked}
              onClick={() => setOpen({ item, isNew: false })}
            >
              {title}
            </button>
            {before && valuesEqual([before], [item]) ? null : <ChangedDot />}
          </span>
          <span className="it-row__sub">{itemSummary(form, item)}</span>
        </span>
        <span className="it-row__act">
          <span className="it-row__arrows">
            <button
              type="button"
              id={elementId('up', id)}
              className="it-btn it-btn--up"
              disabled={locked || index === 0}
              /* translators: %s: an entry of a list. */
              aria-label={sprintf(__('Move %s up', 'minpin'), title)}
              onClick={() => byButton(id, -1)}
            >
              <IconChevronDown size={18} />
            </button>
            <button
              type="button"
              id={elementId('down', id)}
              className="it-btn"
              disabled={locked || index === items.length - 1}
              /* translators: %s: an entry of a list. */
              aria-label={sprintf(__('Move %s down', 'minpin'), title)}
              onClick={() => byButton(id, 1)}
            >
              <IconChevronDown size={18} />
            </button>
          </span>
          {form.switch_key !== null && shownFields(form, item).some(({ key }) => key === form.switch_key) ? (
            <label className="field__toggle-wrap it-tgl">
              <input
                type="checkbox"
                checked={on}
                disabled={locked}
                /* translators: %s: an entry of a list that can be turned on and off. */
                aria-label={sprintf(__('Turn on “%s”', 'minpin'), title)}
                onChange={(e) => put({ ...item, [form.switch_key as string]: (e.target as HTMLInputElement).checked })}
              />
              <span className="field__toggle" aria-hidden="true" />
            </label>
          ) : null}
          {fixed ? null : (
            <button
              type="button"
              className="it-btn"
              disabled={locked}
              /* translators: %s: an entry of a list. */
              aria-label={sprintf(__('Delete “%s”', 'minpin'), title)}
              onClick={() => setRemoving(item)}
            >
              <IconTrash2 size={16} />
            </button>
          )}
        </span>
      </li>
    );
  };

  // The line marks where the dragged row will stand; none at its own place.
  const others = order.filter((id) => id !== drag?.id);
  const isMoving = drag !== null && drag.to !== order.indexOf(drag.id);
  const target = isMoving ? others.at(drag.to) : null;
  const line = <li key="line" className="it-line" aria-hidden="true" />;
  const add = () => setOpen({ item: newItem(form), isNew: true });

  return (
    // The card is called as the list is.
    <FieldShell field={field} ids={ids} changed={false} error={error} hideReadOnlyNote={hideReadOnlyNote} labelMode="heading" hideLabel full>
      {items.length === 0 ? (
        <EmptyState
          title={form.texts.empty_title}
          description={form.texts.empty_text}
          actions={locked ? [] : [{ label: form.texts.add, onClick: add }]}
        />
      ) : (
        <>
          <p id={`${ids.control}-move-help`} className="visually-hidden">
            {__('Press the up and down arrow keys to move it.', 'minpin')}
          </p>
          <ul ref={list} className="it-list" aria-labelledby={ids.label}>
            {items.flatMap((item, index) => [target === idOf(item) ? line : null, row(item, index)])}
            {isMoving && !target ? line : null}
          </ul>
          {fixed ? null : (
            <div>
              <Button variant="outline" disabled={locked || atLimit} onClick={add}>
                <IconPlus size={16} />
                {form.texts.add}
              </Button>
            </div>
          )}
          {atLimit && !fixed ? (
            <p className="field__help set-help">
              {/* translators: %d: how many entries the list can hold. */}
              {sprintf(__('You can add up to %d.', 'minpin'), field.max_items)}
            </p>
          ) : null}
        </>
      )}
      <p className="visually-hidden" role="status">{said}</p>
      {open ? (
        <ItemDialog
          form={form}
          item={open.item}
          isNew={open.isNew}
          idPrefix={`${ids.control}-item`}
          onDone={put}
          onCancel={() => setOpen(null)}
        />
      ) : null}
      <ConfirmDialog
        isOpen={removing !== null}
        /* translators: %s: an entry of a list. */
        title={removing ? sprintf(__('Delete “%s”?', 'minpin'), itemTitle(form, removing)) : ''}
        message={form.texts.remove}
        confirmLabel={__('Delete', 'minpin')}
        destructive
        // Nothing is gone until the section is saved.
        warning={null}
        onConfirm={() => removing && remove(removing)}
        onCancel={() => setRemoving(null)}
      />
    </FieldShell>
  );
}
