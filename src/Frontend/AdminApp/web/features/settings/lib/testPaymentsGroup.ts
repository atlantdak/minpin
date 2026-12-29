// The Payments group's description as the server sends it, with a second
// payment service another module may add. Used by tests only.
import type { SettingField, SettingsGroupSchema, SettingsIndex, SettingsValues } from '@core/schemas/settings.schema';
import { makeField } from './testField';
import { TEST_GROUPS, TEST_VALUES } from './testScreen';

export const MASK = '••••••••';
export const WEBHOOK_URL = 'https://example.test/wp-json/minpin/v1/webhooks/stripe';

export interface PaymentsFixtureOptions {
  warning?: string | null;
  withPayPal?: boolean;
  fields?: Partial<Record<string, Partial<SettingField>>>;
}

export function paymentsGroup({ warning = null, withPayPal = false, fields = {} }: PaymentsFixtureOptions = {}): SettingsGroupSchema {
  const field = (base: Parameters<typeof makeField>[0]) => makeField({ ...base, ...fields[base.key] });
  return {
    id: 'payments',
    label: 'Payments',
    description: 'Take online payments for bookings.',
    developer: false,
    warning,
    sections: [
      {
        id: 'stripe',
        label: 'Stripe',
        description: 'Cards, Apple Pay, Google Pay.',
        webhook: { url: WEBHOOK_URL, events: ['payment_intent.succeeded', 'refund.created'] },
        fields: [
          field({ key: 'stripe_enabled', type: 'toggle', label: 'Take payments with Stripe', default: false }),
          field({ key: 'stripe_test_mode', type: 'toggle', label: 'Test mode', default: false }),
          field({ key: 'stripe_title', type: 'text', label: 'Name in the booking form', placeholder: 'Stripe' }),
          field({ key: 'stripe_publishable_key', type: 'text', label: 'Publishable key', placeholder: 'pk_…' }),
          field({ key: 'stripe_secret_key', type: 'text', label: 'Secret key', placeholder: 'sk_…', secret: true, help: 'A saved key is never shown again.' }),
          field({ key: 'stripe_webhook_secret', type: 'text', label: 'Webhook signing secret', placeholder: 'whsec_…', secret: true }),
        ],
      },
      ...(withPayPal
        ? [
            {
              id: 'paypal',
              label: 'PayPal',
              description: null,
              webhook: null,
              fields: [
                field({ key: 'paypal_enabled', type: 'toggle', label: 'Take payments with PayPal', default: false }),
                field({ key: 'paypal_client_secret', type: 'text', label: 'Client secret', secret: true }),
              ],
            },
          ]
        : []),
      {
        id: 'payment_deadline',
        label: 'Waiting for payment',
        description: 'Now customers aren’t asked to pay.',
        webhook: null,
        fields: [field({ key: 'pending_payment_minutes', type: 'number', label: 'Time to pay', min: 5, max: 1440, unit: 'min', default: 60 })],
      },
    ],
  };
}

export function paymentsIndex(options: PaymentsFixtureOptions = {}): SettingsIndex {
  const groups = [...TEST_GROUPS, paymentsGroup(options)];
  return { groups: groups.map((g) => g.id), schema: groups };
}

export function paymentsValues(payments: SettingsValues = {}): Record<string, SettingsValues> {
  const all = JSON.parse(JSON.stringify(TEST_VALUES)) as Record<string, SettingsValues>;
  all.payments = {
    stripe_enabled: false,
    stripe_test_mode: false,
    stripe_title: '',
    stripe_publishable_key: '',
    stripe_secret_key: '',
    stripe_webhook_secret: '',
    paypal_enabled: false,
    paypal_client_secret: '',
    pending_payment_minutes: 60,
    ...payments,
  };
  return all;
}
