import './web/bootstrap/translations';
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { createRoot } from '@wordpress/element';
import './web/styles/admin-spa.css';
import './web/styles/admin-work.css';
import './web/styles/admin-catalog.css';
import './web/styles/admin-payments.css';
import './web/styles/admin-analytics.css';
import './web/styles/admin-calendar.css';
import './web/styles/account.css';
import './web/styles/admin-tailwind.css';
import { readBootPayload } from './web/bootstrap/readBootPayload';
import { createRuntime } from './web/bootstrap/createRuntime';
import { MODULE_DESCRIPTORS } from './web/features/descriptors';
import { AppShell } from './web/shell/AppShell';
import { AppErrorBoundary } from './web/errors/AppErrorBoundary';
import { brand, setBrand } from './core/brand';
import { applyThemeFromPreferences } from './web/hooks/useTheme';

/**
 * Paint a friendly, branded failure panel into the root element.
 * The technical detail (Zod flatten blob, stack, etc.) goes to the console
 * only — it is developer-oriented and should not be dumped at the user.
 */
function renderFailure(rootEl: HTMLElement, error: unknown): void {
  console.error('MinPin boot failure:', error);
  rootEl.innerHTML = `
    <div style="padding:32px;font-family:system-ui,-apple-system,sans-serif;color:#1f2937;max-width:520px">
      <h2 style="margin:0 0 8px;font-size:18px;color:#b42318"></h2>
      <p style="margin:0 0 8px">${__('The booking admin failed to load. Please reload the page.', 'minpin')}</p>
      <p style="margin:0;color:#6b7280;font-size:13px">${__('If this happens again, contact your administrator. Technical details are in the browser console.', 'minpin')}</p>
    </div>`;
  // Without a readable payload the name is not known. As text: it may hold "&".
  rootEl.querySelector('h2')!.textContent = brand().name
    ? sprintf(/* translators: %s: name of the product. */ __('%s could not start', 'minpin'), brand().name)
    : __('Something went wrong', 'minpin');
}

function mount(): void {
  const rootEl = document.getElementById('minpin-admin-root');
  if (!rootEl) {
    console.warn('MinPin admin root not found. SPA not mounted.');
    return;
  }

  let runtime;
  try {
    const payload = readBootPayload();
    setBrand(payload.brand);
    runtime = createRuntime(payload, MODULE_DESCRIPTORS);
  } catch (e) {
    renderFailure(rootEl, e);
    return;
  }

  // Theme before render. PHP (ThemeAttribute) has normally put the attribute on
  // <html> already, so this only reconciles — but it is the whole guarantee on
  // any host without that filter, and it runs before the first paint of the SPA.
  applyThemeFromPreferences(runtime.boot.userPreferences);

  // React renders asynchronously, so the try/catch below only catches
  // *synchronous* failures (e.g. an invalid container). Render-phase throws —
  // including in AppShell's own body or a provider constructor, which run
  // above AppShell's internal boundary — are caught by this OUTER
  // AppErrorBoundary, so such failures show an on-screen message instead of
  // leaving a blank #minpin-admin-root.
  try {
    createRoot(rootEl).render(
      <AppErrorBoundary>
        <AppShell runtime={runtime} />
      </AppErrorBoundary>,
    );
  } catch (e) {
    renderFailure(rootEl, e);
  }
}

mount();
