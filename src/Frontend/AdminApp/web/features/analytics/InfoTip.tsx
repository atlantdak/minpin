import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { IconInfo } from '@web/components/ui/Icons';

/** What a number means. A button and not a hover hint: it has to open on a phone and by keyboard. */
export function InfoTip({ name, children }: { name: string; children: React.ReactNode }) {
  const [open, setOpen] = useState(false);
  const anchor = useRef<HTMLButtonElement>(null);
  return (
    <>
      <button
        ref={anchor}
        type="button"
        className="an-info"
        aria-expanded={open}
        aria-label={sprintf(/* translators: %s: name of a number, e.g. "Revenue". */ __('What “%s” means', 'minpin'), name)}
        onClick={() => setOpen(!open)}
      >
        <IconInfo size={15} />
      </button>
      <Popover open={open} onClose={() => setOpen(false)} anchorRef={anchor} label={name} closeOnFocusOut>
        <p className="an-info__text" role="note">{children}</p>
      </Popover>
    </>
  );
}
