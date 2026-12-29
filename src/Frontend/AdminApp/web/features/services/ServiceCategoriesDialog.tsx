/**
 * ServiceCategoriesDialog — add, rename, order and delete the categories of services.
 * Opened from the services list; every change is saved at once.
 */
import React, { useEffect, useRef, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { Button } from '@web/components/ui/Button';
import { IconChevronDown, IconEdit2, IconTrash2 } from '@web/components/ui/Icons';
import { CATEGORY_NAME_MAX, type ServiceCategory } from '@core/schemas/serviceCategories.schema';
import { useServiceCategories, useServiceCategoryMutations } from './service-queries';

const ERROR_ID = 'service-categories-error';
const buttonId = (action: string, id: number) => `service-category-${action}-${id}`;

const servicesCount = (count: number) =>
  sprintf(
    /* translators: %d: number of services */
    _n('%d service', '%d services', count, 'minpin'),
    count,
  );

function deleteMessage(count: number): string {
  if (count === 0) return __('No services use this category.', 'minpin');
  return sprintf(
    /* translators: %d: number of services */
    _n('%d service will stay, without a category.', '%d services will stay, without a category.', count, 'minpin'),
    count,
  );
}

export function ServiceCategoriesDialog({ onClose }: { onClose: () => void }) {
  const { data: categories = [], isLoading, isError, refetch } = useServiceCategories();
  const { create, rename, reorder, remove } = useServiceCategoryMutations();

  const [newName, setNewName] = useState('');
  const [editing, setEditing] = useState<{ id: number; name: string } | null>(null);
  const [deleting, setDeleting] = useState<ServiceCategory | null>(null);
  const [error, setError] = useState<{ at: 'new' | 'list'; message: string } | null>(null);
  const [announcement, setAnnouncement] = useState('');
  // A moved row or a closed editor takes the focused button with it; this puts the focus back.
  const focusNext = useRef<string | null>(null);

  useEffect(() => {
    if (focusNext.current === null) return;
    const target = document.getElementById(focusNext.current);
    if (!target) return;
    target.focus();
    focusNext.current = null;
  });

  const failed = (at: 'new' | 'list') => (err: Error) => setError({ at, message: err.message });

  function add(): void {
    const name = newName.trim();
    if (name === '' || create.isPending) return;
    setError(null);
    create.mutate(name, { onSuccess: () => setNewName(''), onError: failed('new') });
  }

  function stopEditing(): void {
    if (editing) focusNext.current = buttonId('rename', editing.id);
    setEditing(null);
  }

  function saveName(): void {
    if (!editing || rename.isPending) return;
    const name = editing.name.trim();
    if (name === '') return;
    setError(null);
    rename.mutate({ id: editing.id, name }, { onSuccess: stopEditing, onError: failed('list') });
  }

  function move(category: ServiceCategory, step: -1 | 1): void {
    const from = categories.indexOf(category);
    const to = from + step;
    if (to < 0 || to >= categories.length || reorder.isPending) return;
    const ids = categories.map((c) => c.id);
    ids.splice(from, 1);
    ids.splice(to, 0, category.id);
    setError(null);
    reorder.mutate(ids, {
      onSuccess: () => {
        focusNext.current = buttonId(step < 0 ? 'up' : 'down', category.id);
        setAnnouncement(
          /* translators: 1: category name, 2: its position, 3: number of categories */
          sprintf(__('%1$s, position %2$d of %3$d', 'minpin'), category.name, to + 1, ids.length),
        );
      },
      onError: failed('list'),
    });
  }

  function confirmDelete(): void {
    if (!deleting || remove.isPending) return;
    setError(null);
    remove.mutate(deleting.id, {
      onSuccess: () => setDeleting(null),
      onError: (err) => {
        setDeleting(null);
        failed('list')(err);
      },
    });
  }

  const listError = error?.at === 'list' ? <p className="field__error" role="alert">{error.message}</p> : null;

  return (
    <>
      <Dialog open={!deleting} onClose={onClose} title={__('Service categories', 'minpin')}>
        <div className="svc-cats">
          <form
            className="field"
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              add();
            }}
          >
            <label className="field__label" htmlFor="service-category-new">{__('New category', 'minpin')}</label>
            <div className="svc-cats__line">
              <input
                id="service-category-new"
                type="text"
                autoComplete="off"
                maxLength={CATEGORY_NAME_MAX}
                className={`field__input${error?.at === 'new' ? ' field__input--error' : ''}`}
                value={newName}
                onInput={(e) => setNewName((e.target as HTMLInputElement).value)}
                aria-invalid={error?.at === 'new' ? true : undefined}
                aria-describedby={error?.at === 'new' ? ERROR_ID : undefined}
              />
              <Button type="submit" size="sm" disabled={newName.trim() === ''} loading={create.isPending}>
                {__('Add', 'minpin')}
              </Button>
            </div>
            {error?.at === 'new' && <p id={ERROR_ID} className="field__error" role="alert">{error.message}</p>}
          </form>

          {listError}
          {isLoading && <p className="field__help">{__('Loading…', 'minpin')}</p>}
          {isError && (
            <div role="alert">
              <p className="field__error">{__('Categories could not be loaded.', 'minpin')}</p>
              <Button variant="outline" size="sm" onClick={() => refetch()}>{__('Try again', 'minpin')}</Button>
            </div>
          )}
          {!isLoading && !isError && categories.length === 0 && (
            <p className="field__help">{__('No categories yet. Add the first one, then choose it in a service.', 'minpin')}</p>
          )}

          <ul className="svc-cats__list">
            {categories.map((category, index) => (
              <li key={category.id} className="svc-cats__row">
                {editing?.id === category.id ? (
                  <form
                    className="svc-cats__line svc-cats__line--edit"
                    noValidate
                    onSubmit={(e) => {
                      e.preventDefault();
                      saveName();
                    }}
                  >
                    <input
                      id="service-category-name"
                      type="text"
                      autoComplete="off"
                      maxLength={CATEGORY_NAME_MAX}
                      className="field__input"
                      aria-label={__('Category name', 'minpin')}
                      value={editing.name}
                      onInput={(e) => setEditing({ id: category.id, name: (e.target as HTMLInputElement).value })}
                      onKeyDown={(e) => {
                        if (e.key !== 'Escape') return;
                        // Leaves the row, not the whole dialog.
                        e.stopPropagation();
                        stopEditing();
                      }}
                    />
                    <Button variant="outline" size="sm" onClick={stopEditing}>{__('Cancel', 'minpin')}</Button>
                    <Button type="submit" size="sm" disabled={editing.name.trim() === ''} loading={rename.isPending}>
                      {__('Save', 'minpin')}
                    </Button>
                  </form>
                ) : (
                  <>
                    <div className="svc-cats__name">
                      {category.name}
                      <span className="svc-cats__count">{servicesCount(category.services_count)}</span>
                    </div>
                    <div className="svc-cats__actions">
                      {/* aria-disabled, not disabled: the button keeps the focus at the end of the list. */}
                      <Button
                        id={buttonId('up', category.id)}
                        variant="ghost"
                        iconOnly
                        className="svc-cats__move svc-cats__move--up"
                        aria-label={sprintf(/* translators: %s: category name */ __('Move %s up', 'minpin'), category.name)}
                        aria-disabled={index === 0 ? true : undefined}
                        onClick={() => move(category, -1)}
                      >
                        <IconChevronDown size={18} />
                      </Button>
                      <Button
                        id={buttonId('down', category.id)}
                        variant="ghost"
                        iconOnly
                        className="svc-cats__move"
                        aria-label={sprintf(/* translators: %s: category name */ __('Move %s down', 'minpin'), category.name)}
                        aria-disabled={index === categories.length - 1 ? true : undefined}
                        onClick={() => move(category, 1)}
                      >
                        <IconChevronDown size={18} />
                      </Button>
                      <Button
                        id={buttonId('rename', category.id)}
                        variant="ghost"
                        iconOnly
                        aria-label={sprintf(/* translators: %s: category name */ __('Rename %s', 'minpin'), category.name)}
                        onClick={() => {
                          setError(null);
                          focusNext.current = 'service-category-name';
                          setEditing({ id: category.id, name: category.name });
                        }}
                      >
                        <IconEdit2 size={16} />
                      </Button>
                      <Button
                        variant="ghost"
                        iconOnly
                        aria-label={sprintf(/* translators: %s: category name */ __('Delete %s', 'minpin'), category.name)}
                        onClick={() => setDeleting(category)}
                      >
                        <IconTrash2 size={16} />
                      </Button>
                    </div>
                  </>
                )}
              </li>
            ))}
          </ul>
          <span className="visually-hidden" aria-live="polite">{announcement}</span>
        </div>
      </Dialog>
      <ConfirmDialog
        isOpen={!!deleting}
        title={__('Delete category?', 'minpin')}
        message={deleting ? `${deleting.name}\n${deleteMessage(deleting.services_count)}` : ''}
        confirmLabel={__('Delete', 'minpin')}
        cancelLabel={__('Cancel', 'minpin')}
        destructive
        warning={null}
        onConfirm={confirmDelete}
        onCancel={() => setDeleting(null)}
      />
    </>
  );
}
