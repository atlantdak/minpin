// The menu of placeholders that work in one part of an email.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailCatalog, EmailCatalogItem, EmailPlaceholder } from '@core/schemas/emails.schema';
import { Menu, type MenuItem } from '@web/components/ui/Menu';
import type { TextPart } from './emailStatus';
import { menuGroups } from './lib/placeholders';

export interface PlaceholderMenuProps {
  email: EmailCatalogItem;
  catalog: EmailCatalog;
  part: TextPart;
  trigger: React.ReactElement;
  align?: 'start' | 'end';
  onPick: (placeholder: EmailPlaceholder) => void;
}

function groupTitle(id: string): string | undefined {
  switch (id) {
    case 'customer': return __('Customer', 'minpin');
    case 'booking': return __('Booking', 'minpin');
    case 'visit': return __('Visit', 'minpin');
    case 'account': return __('Customer account', 'minpin');
    case 'blocks': return __('Ready-made parts', 'minpin');
    case 'addons': return __('Add-ons', 'minpin');
    case 'site': return __('Your site', 'minpin');
    default: return undefined;
  }
}

export function PlaceholderMenu({ email, catalog, part, trigger, align = 'end', onPick }: PlaceholderMenuProps) {
  const items: MenuItem[] = menuGroups(email, catalog, part).flatMap((group) =>
    group.items.map((item, i) => ({
      id: item.tag,
      label: item.label,
      description: (
        <>
          {item.description ? <span className="em-tagmenu__about">{item.description}</span> : null}
          <code className="em-tok">{`{${item.tag}}`}</code>
          {item.sample ? ` → ${item.sample}` : null}
        </>
      ),
      groupLabel: i === 0 ? groupTitle(group.id) : undefined,
      onSelect: () => onPick(item),
    })),
  );
  return <Menu className="em-tagmenu" align={align} ariaLabel={__('Placeholders', 'minpin')} trigger={trigger} items={items} />;
}
