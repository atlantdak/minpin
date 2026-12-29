// What an add-on shows and can do about a booking (filter minpin_booking_actions).
import React, { useEffect, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { saveFile } from '@web/files/saveFile';
import type { AddonActions } from '@core/schemas/booking.schema';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { IconExternalLink } from '@web/components/ui/Icons';

type AddonButton = AddonActions['items'][number]['buttons'][number];

export function AddonActionList({ card, onDone }: { card: AddonActions; onDone: () => void }) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [running, setRunning] = useState<string | null>(null);

  const list = useRef<HTMLUListElement>(null);
  const acted = useRef(false);

  // The pressed button may be gone with the new state: the keyboard and the screen reader stay here.
  useEffect(() => {
    if (acted.current && document.activeElement === document.body) list.current?.focus();
    acted.current = false;
  }, [card]);

  async function download({ path, label }: AddonButton) {
    setRunning(path);
    try {
      const { blob, name } = await client.file('GET', path);
      saveFile(blob, name || label);
    } catch (e) {
      fail(e);
    } finally {
      setRunning(null);
    }
  }

  function fail(e: unknown) {
    addNotice({ status: 'error', content: (e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin') });
  }

  async function run({ path, opens }: AddonButton) {
    // Opened at the click: after an answer the browser would block it.
    const tab = opens ? window.open('', '_blank') : null;
    if (tab) tab.opener = null;
    setRunning(path);
    acted.current = true;
    try {
      const answer = await client.post<{ message?: unknown; url?: unknown }>(path, {});
      if (opens) {
        if (typeof answer.url !== 'string' || !/^https?:\/\//i.test(answer.url)) throw new Error();
        if (!tab) throw new Error(__('The browser blocked the new tab. Allow pop-ups for this site and try again.', 'minpin'));
        tab.location.replace(answer.url);
      }
      if (typeof answer.message === 'string' && answer.message !== '') addNotice({ status: 'success', content: answer.message });
    } catch (e) {
      tab?.close();
      fail(e);
    } finally {
      setRunning(null);
      onDone();
    }
  }

  if (card.failed) return <p className="detail-notes">{__('Could not be loaded', 'minpin')}</p>;

  return (
    <ul className="addon-acts" ref={list} tabIndex={-1}>
      {card.items.map((item, i) => (
        <li key={i} className="addon-acts__item">
          <div className="addon-acts__what">
            {item.label}
            {item.status !== '' && <Badge tone={item.tone}>{item.status}</Badge>}
          </div>
          {item.links.length + item.buttons.length > 0 && (
            <div className="addon-acts__do">
              {item.links.map(({ label, url }) => (
                <a key={url} href={url} target="_blank" rel="noopener noreferrer">
                  {label}
                  <IconExternalLink size={16} />
                </a>
              ))}
              {item.buttons.map((button, n) => (
                <Button
                  key={button.path}
                  variant={!button.file && n === item.buttons.length - 1 ? 'primary' : 'outline'}
                  aria-label={card.items.length > 1 ? `${button.label}: ${item.label}` : undefined}
                  loading={running === button.path}
                  disabled={running !== null}
                  onClick={() => void (button.file ? download(button) : run(button))}
                >
                  {button.label}
                </Button>
              ))}
            </div>
          )}
        </li>
      ))}
    </ul>
  );
}
