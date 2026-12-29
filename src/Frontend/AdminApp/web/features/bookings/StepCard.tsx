// StepCard.tsx — one numbered step of New booking.
//
// On a wide screen every step is open. On a phone one step is open at a time; a closed one keeps
// its number, its name and what was chosen, with a button that opens it. A closed step stays
// mounted, so nothing typed in it is lost.
import React, { useEffect, useId, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { IconCheck } from '@web/components/ui/Icons';

export const PHONE_STEPS_QUERY = '(max-width: 700px)';

interface Props {
  number: number;
  title: string;
  /** What was chosen in this step, or what it asks for. */
  hint: string;
  done?: boolean;
  open: boolean;
  onOpen: () => void;
  children: React.ReactNode;
}

export function StepCard({ number, title, hint, done = false, open, onOpen, children }: Props) {
  const isPhone = useMediaQuery(PHONE_STEPS_QUERY);
  const id = useId();
  const heading = useRef<HTMLHeadingElement>(null);
  const wasOpen = useRef(open);
  const shown = !isPhone || open;

  // The control that opened this step is gone from the screen: the focus moves to the step itself.
  useEffect(() => {
    if (isPhone && open && !wasOpen.current) {
      heading.current?.focus({ preventScroll: true });
      heading.current?.scrollIntoView?.({ block: 'start' });
    }
    wasOpen.current = open;
  }, [open, isPhone]);

  return (
    <section className="nb-step" aria-labelledby={id} data-done={done ? 'true' : undefined}>
      <div className="nb-step__hd">
        <span className="nb-step__no" aria-hidden="true">{done ? <IconCheck size={16} /> : number}</span>
        <div className="nb-step__names">
          <h2 id={id} ref={heading} tabIndex={-1} className="nb-step__title">{title}</h2>
          <p className="nb-step__hint">{hint}</p>
        </div>
        {!shown && (
          <Button
            variant="outline"
            size="control"
            onClick={onOpen}
            aria-label={sprintf(done ? __('Change: %s', 'minpin') : __('Open: %s', 'minpin'), title)}
          >
            {done ? __('Change', 'minpin') : __('Open', 'minpin')}
          </Button>
        )}
      </div>
      <div className="nb-step__bd" hidden={!shown}>{children}</div>
    </section>
  );
}
