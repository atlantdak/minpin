// src/Frontend/AdminApp/web/components/feedback/EntityStatusBadge.tsx
import { __ } from '@wordpress/i18n';
import { StatusBadge } from '@web/components/feedback/StatusBadge';

export type EntityStatus = 'published' | 'draft' | 'trashed';

const META: Record<EntityStatus, { variant: 'success' | 'neutral' | 'danger'; label: string }> = {
  published: { variant: 'success', label: __('Active', 'minpin') },
  draft:     { variant: 'neutral', label: __('Inactive', 'minpin') },
  trashed:   { variant: 'danger',  label: __('Trashed', 'minpin') },
};

/**
 * Three-state status badge for admin entities (Services / Employees / Locations).
 * Reads the `status_enum` ({ published, draft, trashed }) and renders the
 * generic StatusBadge. Falls back to "Inactive" for any
 * unexpected value. See spec 2026-06-06-admin-status-filter-trashed-design.md.
 */
export function EntityStatusBadge({ status }: { status: EntityStatus }) {
  const meta = META[status] ?? META.draft;
  return <StatusBadge variant={meta.variant}>{meta.label}</StatusBadge>;
}
