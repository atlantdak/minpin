// Opens the email design with fake requests. Used by tests only; the test file
// mocks the query hooks itself (vi.mock is hoisted per file).
import * as React from 'react';
import { act, fireEvent, screen } from '@testing-library/preact';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { renderSettingsScreen, type ScreenOptions } from '../../../lib/testScreen';
import { emailsIndex, emailsValues, type EmailsFixtureOptions } from '../../../lib/testEmailsGroup';

export type DesignOptions = ScreenOptions & { group?: EmailsFixtureOptions; emails?: SettingsValues };

export async function openDesign(ui: React.ReactElement, params: Record<string, string> = {}, options: DesignOptions = {}) {
  const utils = renderSettingsScreen(ui, {
    tab: 'emails',
    params: { design: '1', ...params },
    index: emailsIndex(options.group),
    values: emailsValues(options.emails),
    ...options,
  });
  await screen.findByRole('complementary', { name: 'Design settings' });
  return utils;
}

export const search = () => new URLSearchParams(window.location.search);
export const type = (field: HTMLElement, value: string) => fireEvent.input(field, { target: { value } });
export const save = () => act(async () => void fireEvent.click(screen.getByRole('button', { name: 'Save changes' })));
export const choose = (select: HTMLElement, value: string) => {
  (select as HTMLSelectElement).value = value;
  fireEvent(select, new Event('change', { bubbles: true }));
};
