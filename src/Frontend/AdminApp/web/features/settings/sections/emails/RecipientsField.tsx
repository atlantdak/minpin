// "Also send to": more addresses for an email.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { fieldProps, type FieldContext } from '../../GenericSection';
import { ListField } from '../../fields/ListField';
import type { NormalizeItem } from '../../fields/types';
import { emailAddressError } from '../../lib/validateField';

const normalizeEmail: NormalizeItem = (raw) => {
  const value = raw.trim();
  const error = emailAddressError(value);
  return error ? { ok: false, error } : { ok: true, value };
};

export function RecipientsField({ field, ctx, emptyText = __('Nobody else gets this email.', 'minpin') }: { field: SettingField; ctx: FieldContext; emptyText?: string }) {
  return (
    <ListField
      {...fieldProps({ ...field, item_label: __('Email address', 'minpin') }, ctx)}
      normalizeItem={normalizeEmail}
      emptyText={emptyText}
    />
  );
}
