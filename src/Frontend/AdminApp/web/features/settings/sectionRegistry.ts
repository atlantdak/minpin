// Which body draws each settings section. A group with no module of its own
// (add-on groups from `minpin_settings_groups`) is drawn by GenericSection
// from its REST description. Sections with a body of their own register it here.
import type * as React from 'react';
import type { SettingValue, SettingsGroupSchema, SettingsValues } from '@core/schemas/settings.schema';
import {
  IconCalendar,
  IconCalendarClock,
  IconClipboardList,
  IconCode,
  IconCreditCard,
  IconDownload,
  IconMail,
  IconPuzzle,
  IconUsers,
  IconZap,
} from '@web/components/ui/Icons';
import { BookingSection } from './sections/BookingSection';
import { validateBooking } from './sections/booking/validateBooking';
import { EmailsSection } from './sections/EmailsSection';
import { emailSubscreen } from './sections/emails/openEmail';
import { validateEmails } from './sections/emails/lib/validateEmails';
import { BookingFormSection } from './sections/BookingFormSection';
import { PaymentsSection } from './sections/PaymentsSection';
import { TeamSection } from './sections/TeamSection';
import { AddonsSection } from './sections/AddonsSection';
import { DeveloperSection } from './sections/DeveloperSection';
import { ImportSection } from './sections/ImportSection';
import { SetupSection } from './sections/SetupSection';

export type BeforeSave = (changed: string[], draft: SettingsValues) => Promise<boolean>;
export type AfterSave = (saved: SettingsValues, changed: string[]) => string | void;

export interface SaveHooks {
  /** Спросить перед PUT (окно валюты); false — не сохранять. null снимает. */
  setBeforeSave(fn: BeforeSave | null): void;
  /** После PUT: успех (все changed) или minpin_settings_not_saved (changed без несохранённых ключей, values — перечитанные с сервера); строка дописывается к уведомлению об успехе. */
  setAfterSave(fn: AfterSave | null): void;
  /** Discard и успешное сохранение — раздел сбрасывает свои флаги интерфейса («Other…», «Custom…»). */
  setOnReset(fn: (() => void) | null): void;
  /** Показать поле, которого сейчас нет на экране (другое письмо): уведомление об ошибке получает «Show me». */
  setReveal(fn: ((key: string) => void) | null): void;
}

/** A screen inside a section, with its own title (one email of Customer emails). */
export interface Subscreen {
  title: string;
}

export interface SectionBodyProps {
  group: SettingsGroupSchema;
  base: SettingsValues;
  draft: SettingsValues;
  setValue(key: string, value: SettingValue): void;
  touch(key: string): void;
  /** Ошибки к показу: клиентские после касания или попытки сохранить + серверные. */
  errors: Record<string, string>;
  hooks: SaveHooks;
}

export interface SectionModule {
  icon: React.ComponentType<{ size?: number }>;
  /** No body → GenericSection. */
  Body?: React.ComponentType<SectionBodyProps>;
  validate?(draft: SettingsValues, group: SettingsGroupSchema): Record<string, string>;
  /** Ключи, которые проверяются вместе (при изменении одного проверяются все) — Booking: ['thousand_separator','decimal_separator']. */
  linkedKeys?: string[][];
  /** The screen inside the section the address parameters ask for; null — the section itself. */
  subscreen?(group: SettingsGroupSchema, params: Record<string, unknown>): Subscreen | null;
}

const MODULES: Record<string, SectionModule> = {
  booking: {
    icon: IconCalendar,
    Body: BookingSection,
    validate: validateBooking,
    linkedKeys: [['thousand_separator', 'decimal_separator']],
  },
  emails: { icon: IconMail, Body: EmailsSection, validate: validateEmails, subscreen: emailSubscreen },
  form: { icon: IconClipboardList, Body: BookingFormSection },
  payments: { icon: IconCreditCard, Body: PaymentsSection },
  google_calendar: { icon: IconCalendarClock },
  team: { icon: IconUsers, Body: TeamSection },
  addons: { icon: IconPuzzle, Body: AddonsSection },
  setup: { icon: IconZap, Body: SetupSection },
  import: { icon: IconDownload, Body: ImportSection },
  developer: { icon: IconCode, Body: DeveloperSection },
};

/** Groups of add-ons: this screen does not know them by name. */
const ADDON: SectionModule = { icon: IconPuzzle };

export const isAddonGroup = (groupId: string): boolean => !Object.hasOwn(MODULES, groupId);

export function sectionModule(groupId: string): SectionModule {
  return MODULES[groupId] ?? ADDON;
}
