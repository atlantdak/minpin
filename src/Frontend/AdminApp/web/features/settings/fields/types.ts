// Props shared by every typed settings field (PR 3.1, task 6).
import type * as React from 'react';
import type { SettingField, SettingOption, SettingValue } from '@core/schemas/settings.schema';

export type NormalizeItem = (raw: string) => { ok: true; value: string } | { ok: false; error: string };

export interface SettingsFieldProps {
  field: SettingField;
  value: SettingValue | undefined;
  onChange: (value: SettingValue) => void;
  onBlur?: () => void;
  /** SecretField: what is saved now — a mask, or '' without a key. */
  savedValue?: SettingValue;
  /** Показанная ошибка (клиентская после касания/попытки сохранить или серверная). */
  error?: string | null;
  /** Значение отличается от сохранённого — точка у подписи и показ change_warning. */
  changed: boolean;
  /** Префикс id элементов; id контрола = `${idPrefix}-${field.key}`. */
  idPrefix: string;
  /** ListField: нормализация нового элемента (Developer — normalizeProxyEntry). */
  normalizeItem?: NormalizeItem;
  /** ListField: текст пустого списка (по умолчанию «Nothing here yet.»). */
  emptyText?: string;
  /** Не печатать у поля строку «Only a site administrator can change this.» — карточка печатает её одна на все поля (DateTimeCard). */
  hideReadOnlyNote?: boolean;
  /** id of the card-level read-only note to point aria-describedby at instead, when hideReadOnlyNote is set. */
  readOnlyId?: string;
  /** Подпись поля уже сказана заголовком карточки (Developer) — остаётся только для экранного диктора. */
  hideLabel?: boolean;
}

/** SelectField with allow_custom: the "Custom…" state can be owned by the section (reset on Discard / after save). */
export interface CustomOpenProps {
  customOpen?: boolean;
  onCustomOpenChange?: (open: boolean) => void;
}

/** SearchSelectField: a section may name the current choice and draw the options its own way. */
export interface SearchSelectProps {
  selectedLabel?: string;
  renderItem?: (option: SettingOption) => React.ReactNode;
  /** Take the whole row of the card (GenericSection does for searchable lists). */
  full?: boolean;
}

/** RadioCardsField: the group may be labelled by a card heading instead of the field label. */
export interface RadioCardsProps {
  labelledBy?: string;
  /** A card drawn another way: an extra class, a badge after the title, another explanation. */
  optionDecor?: (option: SettingOption) => RadioCardDecor | null;
}

export interface RadioCardDecor {
  className?: string;
  badge?: React.ReactNode;
  /** Replaces the option's own description. */
  description?: React.ReactNode;
}

export type SettingsFieldAllProps = SettingsFieldProps & CustomOpenProps & SearchSelectProps & RadioCardsProps;

/** The value as text for inputs: numbers print as digits, missing as ''. */
export function asText(value: SettingValue | undefined): string {
  if (value === undefined || value === null) return '';
  if (Array.isArray(value)) return value.join(', ');
  return String(value);
}
