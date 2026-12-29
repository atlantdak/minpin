// Welcome.tsx — the Overview before the first booking: what is left to set up. The ticks come from the
// server (is there a service, an employee, working hours, a page with the form); nothing is marked by hand.
import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import type { OverviewBoard } from '@core/schemas/overview.schema';
import { Link } from '@web/router/Link';
import { Mascot } from '@web/components/ui/Mascot';
import { IconCheck, IconChevronRight } from '@web/components/ui/Icons';

type Setup = NonNullable<OverviewBoard['setup']>;

const STEPS: { id: keyof Setup; title: string; note: string; to: AppRoutePatch }[] = [
  { id: 'service', title: __('Add a service', 'minpin'), note: __('What people can book, how long it takes and what it costs', 'minpin'), to: { module: 'services', view: 'new' } },
  { id: 'employee', title: __('Add an employee', 'minpin'), note: __('Who does the work. It can be just you. Then tick them in the service, under “Who does it”', 'minpin'), to: { module: 'employees', view: 'new' } },
  { id: 'hours', title: __('Set working hours', 'minpin'), note: __('Customers only see free time inside these hours', 'minpin'), to: { module: 'schedules' } },
  { id: 'form', title: __('Put the form on your website', 'minpin'), note: __('Add the booking form to a page', 'minpin'), to: { module: 'settings', tab: 'form' } },
];

export function isSetUp(setup: Setup): boolean {
  return STEPS.every((s) => setup[s.id]);
}

export function Welcome({ setup }: { setup: Setup }) {
  const done = STEPS.filter((s) => setup[s.id]).length;
  const left = STEPS.length - done;
  const next = STEPS.find((s) => !setup[s.id])?.id;
  return (
    <div className="welcome">
      <section className="welcome__hero" aria-labelledby="welcome-title">
        <div>
          <h2 id="welcome-title">{sprintf(/* translators: %s: name of the product. */ __('Welcome to %s', 'minpin'), brand().name)}</h2>
          <p>
            {sprintf(
              /* translators: %d: number of steps. */
              _n('%d more step and customers can book you online.', '%d more steps and customers can book you online.', left, 'minpin'),
              left,
            )}
          </p>
        </div>
        <Mascot pose="hero" />
      </section>
      <section className="welcome__steps" aria-labelledby="welcome-steps">
        <div className="welcome__head">
          <h2 id="welcome-steps">{__('Get started', 'minpin')}</h2>
          <span>{sprintf(/* translators: 1: steps done, 2: all steps. */ __('%1$d of %2$d done', 'minpin'), done, STEPS.length)}</span>
        </div>
        {setup.service && setup.employee && setup.hours ? null : (
          <p className="welcome__ai">
            {__('An AI can do the first three steps from a few words about your business.', 'minpin')}{' '}
            <Link to={{ module: 'settings', tab: 'setup' }}>{__('Set up with AI', 'minpin')}</Link>
          </p>
        )}
        <progress className="welcome__bar" value={done} max={STEPS.length} aria-label={__('Setup progress', 'minpin')} />
        <ol>
          {STEPS.map((step, i) => {
            const ready = setup[step.id];
            return (
              <li key={step.id}>
                <Link to={step.to} className={`welcome__step${ready ? ' is-done' : ''}${step.id === next ? ' is-next' : ''}`}>
                  <span className="welcome__mark" aria-hidden="true">{ready ? <IconCheck size={16} /> : i + 1}</span>
                  <span className="ov-two">
                    <b>{step.title}</b>
                    <span>{ready ? __('Done', 'minpin') : step.note}</span>
                  </span>
                  <IconChevronRight size={16} />
                </Link>
              </li>
            );
          })}
        </ol>
      </section>
    </div>
  );
}
