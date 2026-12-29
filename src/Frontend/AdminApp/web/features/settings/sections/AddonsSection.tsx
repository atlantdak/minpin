// "Add-ons": separate plugins of MinPin, what each is for and its state. Installed
// ones are switched on and off right here. Licenses, prices and links to the shop
// come from the server only for administrators, and only once add-ons are sold;
// prices and new versions are asked from the website of the product by a click.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import { switchAddon, useAddons, useAskShop } from '@core/queries/useAddons';
import type { AddonItem, License } from '@core/schemas/addons.schema';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { FormSection } from '@web/components/patterns/FormSection';
import { Badge, type BadgeTone } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import {
  IconAlertTriangle, IconChartBar, IconCheck, IconClipboardList, IconCreditCard, IconExternalLink, IconInfo, IconMessage, IconPuzzle, IconReceipt, IconTag, IconVideo,
} from '@web/components/ui/Icons';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FieldError } from '../fields/FieldShell';
import { LicenseKey } from './addons/LicenseKey';

const ICONS: Record<string, React.ComponentType<{ size?: number }>> = {
  checkout_fields: IconClipboardList,
  google_analytics: IconChartBar,
  invoices: IconReceipt,
  monobank: IconCreditCard,
  square_payments: IconCreditCard,
  twilio_sms: IconMessage,
  video_conferencing: IconVideo,
  woocommerce: IconTag, IconVideo,
};

const STATUS: Record<AddonItem['status'], { label: string; tone: BadgeTone }> = {
  planned: { label: __('Coming soon', 'minpin'), tone: 'neutral' },
  inactive: { label: __('Switched off', 'minpin'), tone: 'neutral' },
  active: { label: __('Switched on', 'minpin'), tone: 'success' },
  incompatible: { label: __('Not compatible', 'minpin'), tone: 'warning' },
};

/** Add-ons give the wp-admin address of their settings; the app may be open at its own one. */
function hereHref(settingsUrl: string): string {
  const query = /[?&]page=minpin&(.+)$/.exec(settingsUrl)?.[1];
  const isOwnAddress = !window.location.pathname.endsWith('/admin.php');
  return query && isOwnAddress ? `${window.location.pathname}?page=minpin&${query}` : settingsUrl;
}

function licenseText({ state, expires, bundle }: License, locale: string): string {
  if (state === 'none') return __('No license', 'minpin');
  const date = expires
    ? new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${expires}T12:00:00Z`))
    : '';
  /* translators: %s: a date. */
  if (state === 'expired') return sprintf(__('License ended on %s', 'minpin'), date);
  if (!date) return bundle ? __('Bundle license, no end date', 'minpin') : __('License, no end date', 'minpin');
  return bundle
    /* translators: %s: a date. */
    ? sprintf(__('Bundle license until %s', 'minpin'), date)
    /* translators: %s: a date. */
    : sprintf(__('License until %s', 'minpin'), date);
}

const LICENSE_TONE: Record<License['state'], BadgeTone> = { none: 'neutral', active: 'success', expired: 'warning' };

function ShopLink({ href, isMain = false, label, children }: { href: string; isMain?: boolean; label?: string; children: React.ReactNode }) {
  return (
    <a className={isMain ? 'addons__buy' : 'set-linkb'} href={href} target="_blank" rel="noopener noreferrer" aria-label={label}>
      {children}
      <IconExternalLink size={16} />
    </a>
  );
}

function Price({ amount, currency }: { amount: number; currency: string }) {
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const text = new Intl.NumberFormat(locale, { style: 'currency', currency, minimumFractionDigits: Number.isInteger(amount) ? 0 : 2 }).format(amount);
  /* translators: %s: a price, like $29. */
  return <span className="addons__price">{sprintf(__('%s a year', 'minpin'), text)}</span>;
}

/** Why the add-on, or its new version, does not fit this site. */
function problemOf(addon: AddonItem): string | null {
  const { name } = brand();
  if (addon.status === 'incompatible') {
    return addon.requires
      /* translators: 1: name of the product, 2: its version. */
      ? sprintf(__('It does nothing now: it needs %1$s %2$s or newer. Update %1$s.', 'minpin'), name, addon.requires)
      : sprintf(/* translators: %s: name of the product. */ __('It does nothing now: it was made for another version of %s. Update the add-on or switch it off.', 'minpin'), name);
  }
  if (!addon.latest_requires) return null;
  return addon.status === 'planned'
    /* translators: 1: name of the product, 2: its version. */
    ? sprintf(__('It needs %1$s %2$s or newer. Update %1$s before you buy it.', 'minpin'), name, addon.latest_requires)
    /* translators: 1: version of an add-on, 2: name of the product, 3: its version. */
    : sprintf(__('Version %1$s needs %2$s %3$s or newer. Update %2$s first.', 'minpin'), addon.latest, name, addon.latest_requires);
}

function AddonCard({ addon, currency, isShopKnown }: { addon: AddonItem; currency: string; isShopKnown: boolean }) {
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const client = useRestClient();
  const [isBusy, setBusy] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);
  const { license } = addon;
  const isInstalled = addon.status !== 'planned';
  // An installed one is offered again only when its license is missing or has ended.
  const isForSale = addon.buy_url !== null && (isInstalled ? license !== null && license.state !== 'active' : true);
  const status = !isInstalled && (isForSale || !isShopKnown) ? { label: __('Not installed', 'minpin'), tone: 'neutral' as const } : STATUS[addon.status];
  const problem = problemOf(addon);
  const isOff = addon.status === 'inactive';
  const Icon = ICONS[addon.id] ?? IconPuzzle;
  const titleId = `addon-${addon.id}`;

  const flip = async () => {
    setBusy(true);
    setError(null);
    try {
      await switchAddon(client, addon.id, isOff);
      // Its settings, menus and scripts come with the page.
      window.location.reload();
    } catch (e) {
      setError((e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin'));
      setBusy(false);
    }
  };

  return (
    <li className="addons__card" aria-labelledby={titleId}>
      <div className="addons__top">
        <span className="addons__icon" aria-hidden="true"><Icon size={20} /></span>
        <h4 className="addons__name" id={titleId}>{addon.name}</h4>
        <Badge tone={status.tone}>{status.label}</Badge>
      </div>
      {addon.description ? <p className="addons__desc">{addon.description}</p> : null}
      {addon.points.length > 0 ? (
        <ul className="addons__points">
          {addon.points.map((point) => <li key={point}><IconCheck size={16} /><span>{point}</span></li>)}
        </ul>
      ) : null}
      {problem ? (
        <div className="set-note set-note--warn">
          <IconAlertTriangle size={16} />
          <span>{problem}</span>
        </div>
      ) : null}
      {isInstalled && (addon.version || license) ? (
        <p className="addons__state">
          {/* translators: %s: a version number. */}
          {addon.version ? <span>{sprintf(__('Version %s', 'minpin'), addon.version)}</span> : null}
          {/* translators: %s: a version number. */}
          {addon.latest && !addon.latest_requires ? <Badge tone="info">{sprintf(__('Version %s is out', 'minpin'), addon.latest)}</Badge> : null}
          {license ? <Badge tone={LICENSE_TONE[license.state]}>{licenseText(license, locale)}</Badge> : null}
        </p>
      ) : null}
      {isInstalled || isForSale ? (
        <div className="addons__foot">
          {!isInstalled && addon.price !== null ? <Price amount={addon.price} currency={currency} /> : null}
          <span className="addons__links">
            {license && license.state !== 'none' && license.manage_url ? (
              /* translators: %s: the name of an add-on. */
              <a className="set-linkb" href={license.manage_url} aria-label={sprintf(__('License: %s', 'minpin'), addon.name)}>{__('License', 'minpin')}</a>
            ) : null}
            {isInstalled && isForSale && addon.buy_url ? (
              /* translators: %s: the name of an add-on. */
              <ShopLink href={addon.buy_url} label={sprintf(__('Buy: %s', 'minpin'), addon.name)}>{__('Buy', 'minpin')}</ShopLink>
            ) : null}
            {addon.latest && !addon.latest_requires && isInstalled && addon.plugins_url ? (
              /* translators: %s: the name of an add-on. */
              <a className="set-linkb" href={addon.plugins_url} aria-label={sprintf(__('Update: %s', 'minpin'), addon.name)}>{__('Update', 'minpin')}</a>
            ) : null}
            {addon.settings_url ? (
              /* translators: %s: the name of an add-on. */
              <a className="set-linkb" href={hereHref(addon.settings_url)} aria-label={sprintf(__('Settings: %s', 'minpin'), addon.name)}>{__('Settings', 'minpin')}</a>
            ) : null}
          </span>
          {!isInstalled && addon.buy_url ? (
            /* translators: %s: the name of an add-on. */
            <ShopLink isMain href={addon.buy_url} label={sprintf(__('Buy: %s', 'minpin'), addon.name)}>{__('Buy', 'minpin')}</ShopLink>
          ) : null}
          {isInstalled ? (
            <Button
              variant={isOff ? 'primary' : 'outline'}
              loading={isBusy}
              onClick={() => void flip()}
              /* translators: %s: the name of an add-on. */
              aria-label={isOff ? sprintf(__('Switch on: %s', 'minpin'), addon.name) : sprintf(__('Switch off: %s', 'minpin'), addon.name)}
            >
              {isOff ? __('Switch on', 'minpin') : __('Switch off', 'minpin')}
            </Button>
          ) : null}
        </div>
      ) : null}
      {error ? <FieldError id={`${titleId}-error`} message={error} /> : null}
    </li>
  );
}

function AskShop({ isSilent }: { isSilent: boolean }) {
  const ask = useAskShop(useRestClient());
  const [isBusy, setBusy] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  const go = async () => {
    setBusy(true);
    setError(null);
    try {
      await ask();
    } catch (e) {
      setError((e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin'));
    } finally {
      setBusy(false);
    }
  };
  const problem = error ?? (isSilent && !isBusy ? __('The website did not answer. Try again later.', 'minpin') : null);

  return (
    <div className="field--full addons__ask">
      <p>
        {/* translators: %s: address of a website. */}
        {sprintf(__('Prices and new versions are on %s. Your site asks for them only when you press the button, and sends nothing about your bookings or customers.', 'minpin'), 'minpin.kishkin.dev')}
      </p>
      <Button variant="outline" loading={isBusy} onClick={() => void go()}>{__('Show prices and new versions', 'minpin')}</Button>
      {problem ? <FieldError id="addons-ask-error" message={problem} /> : null}
    </div>
  );
}

export function AddonsSection() {
  const { data, isError, error, refetch } = useAddons(useRestClient());

  if (isError) {
    return (
      <ErrorState
        title={__('The add-ons could not be loaded.', 'minpin')}
        message={error instanceof Error ? error.message : undefined}
        onRetry={() => void refetch()}
      />
    );
  }
  if (!data) return <FormSkeleton />;

  const { items, bundle_url: bundleUrl, bundle_price: bundlePrice, account_url: accountUrl, currency, shop } = data;
  const nothingYet = shop === 'answered' && items.every((addon) => addon.status === 'planned' && !addon.buy_url);
  const hasBundle = items.some(({ license }) => license?.state === 'active' && license.bundle);

  return (
    <>
      {items.some(({ license }) => license && license.state !== 'active') ? <LicenseKey /> : null}
      {bundleUrl && !hasBundle ? (
        <section className="addons-bundle">
          <div>
            <h3>{__('All add-ons together', 'minpin')}</h3>
            <p>{__('One key for all of them. A license brings updates and support for a year.', 'minpin')}</p>
          </div>
          {bundlePrice !== null ? <Price amount={bundlePrice} currency={currency} /> : null}
          <ShopLink isMain href={bundleUrl} label={__('Buy all add-ons together', 'minpin')}>{__('Buy', 'minpin')}</ShopLink>
        </section>
      ) : null}
      <FormSection
        title={sprintf(/* translators: %s: name of the product. */ __('%s add-ons', 'minpin'), brand().name)}
        headerExtra={accountUrl ? <ShopLink href={accountUrl}>{__('Your purchases and keys', 'minpin')}</ShopLink> : undefined}
      >
        {shop === 'not_asked' || shop === 'silent' ? <AskShop isSilent={shop === 'silent'} /> : null}
        {nothingYet ? (
          <p className="field--full set-note set-note--info">
            <IconInfo size={16} />
            <span>{__('The add-ons are not on sale yet. Everything in the plugin works without them.', 'minpin')}</span>
          </p>
        ) : null}
        <ul className="field--full addons">
          {items.map((addon) => <AddonCard key={addon.id} addon={addon} currency={currency} isShopKnown={shop === 'answered'} />)}
        </ul>
      </FormSection>
    </>
  );
}
