// src/Frontend/AdminApp/web/errors/RouteErrorState.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Mascot } from '@web/components/ui/Mascot';
import type { RouteResolution } from '@core/types/boot-payload';

interface Props { resolution: RouteResolution; }

export function RouteErrorState({ resolution }: Props) {
  if (resolution.kind === 'resolved') return null;

  switch (resolution.kind) {
    case 'forbidden':
      return (
        <div className="state state--think state--forbidden">
          <Mascot pose="think" />
          <h2>{__('Access denied', 'minpin')}</h2>
          <p>{__('You don\'t have permission to view this section.', 'minpin')}</p>
          <p>{__('Required capability:', 'minpin')} <code>{resolution.requiredCapability}</code></p>
          <p>{__('Module:', 'minpin')} <code>{resolution.attemptedModule}</code></p>
        </div>
      );
    case 'unknown-module':
      return (
        <div className="state state--think state--not-found">
          <Mascot pose="think" />
          <h2>{__('Unknown module', 'minpin')}</h2>
          <p>{__('This module does not exist:', 'minpin')} <code>{resolution.attemptedSlug}</code></p>
        </div>
      );
    case 'unknown-view':
      return (
        <div className="state state--think state--not-found">
          <Mascot pose="think" />
          <h2>{__('View not found', 'minpin')}</h2>
          <p>
            {__('This module has no such view:', 'minpin')}{' '}
            <code>{resolution.module}</code> / <code>{resolution.attemptedView}</code>
          </p>
          <p>
            {__('Supported views:', 'minpin')}{' '}
            {resolution.supportedViews.length === 0 ? (
              <em>{__('none', 'minpin')}</em>
            ) : (
              // NB: build the list without Array.reduce() — a reduce with no
              // initial value throws "Reduce of empty array" and (since this
              // renders inside AppErrorBoundary) would escalate a soft route
              // error into a full-app crash when supportedViews is empty.
              resolution.supportedViews.map((v, i) => (
                <React.Fragment key={`${v}-${i}`}>
                  {i > 0 ? ', ' : ''}
                  <code>{v}</code>
                </React.Fragment>
              ))
            )}
          </p>
        </div>
      );
  }
}
