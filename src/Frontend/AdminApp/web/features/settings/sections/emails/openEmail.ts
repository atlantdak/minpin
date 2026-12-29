import { __ } from '@wordpress/i18n';
import type { SettingsGroupSchema } from '@core/schemas/settings.schema';
import type { Subscreen } from '../../sectionRegistry';

export function hasDesign(group: SettingsGroupSchema): boolean {
  return group.sections.some((s) => s.fields.some((field) => field.key === 'design_style'));
}

/** Whether the address asks for the email design. */
export function isDesignOpen(group: SettingsGroupSchema, params: Record<string, unknown>): boolean {
  return params.design === '1' && hasDesign(group);
}

/** Key of the email the address asks for, or null: the list (also for an unknown one). */
export function openEmailKey(group: SettingsGroupSchema, params: Record<string, unknown>): string | null {
  const key = params.email;
  if (typeof key !== 'string') return null;
  const section = group.sections.find((s) => s.id === key);
  return section?.fields.some((field) => field.key === `${key}_text`) ? key : null;
}

export function emailSubscreen(group: SettingsGroupSchema, params: Record<string, unknown>): Subscreen | null {
  if (isDesignOpen(group, params)) return { title: __('Email design', 'minpin') };
  const key = openEmailKey(group, params);
  const section = key ? group.sections.find((s) => s.id === key) : undefined;
  return section ? { title: section.label } : null;
}
