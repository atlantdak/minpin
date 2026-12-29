import { __, locale } from '../core/i18n.js';
import { useEffect, useRef } from 'preact/hooks';
import { forgetScript, loadScript } from '../core/load-script.js';

/** Cloudflare Turnstile. It shows itself only when it needs the visitor. */
function mountTurnstile(element, { data, locale: language, done, expired }) {
  const id = window.turnstile.render(element, {
    sitekey: data.site_key,
    language: language || 'auto',
    appearance: 'interaction-only',
    size: 'flexible',
    callback: done,
    'expired-callback': expired,
    'error-callback': expired,
  });
  return { reset: () => window.turnstile.reset(id), remove: () => window.turnstile.remove(id) };
}

/** Scripts of add-ons put themselves into window.minpinBotChecks: id => function. */
const registered = (id) => {
  if (id === 'turnstile') return window.turnstile ? mountTurnstile : null;
  const all = window.minpinBotChecks;
  return all && Object.hasOwn(all, id) && typeof all[id] === 'function' ? all[id] : null;
};

/**
 * The check that a person books. `control.current` gets token(), a promise that waits for the visitor
 * to pass, and reset() for the next try. The contract: docs/addons/extension-points.md.
 */
export function BotCheck({ check, control, patience = 60000, loading = 20000 }) {
  const box = useRef(null);

  useEffect(() => {
    let current = true;
    let token = null;
    let mounted = null;
    let starting = false;
    let waiting = [];
    const element = document.createElement('div');
    const refusal = () => Object.assign(
      new Error(__('We could not check that you are a person. Turn off your ad blocker or reload the page and try again.', 'minpin')),
      { forVisitor: true },
    );
    const settle = (error = null) => {
      waiting.forEach(({ timer, resolve, reject }) => {
        clearTimeout(timer);
        if (error) reject(error); else resolve(token);
      });
      waiting = [];
    };

    async function start() {
      if (mounted || starting) return;
      starting = true;
      try {
        if (!registered(check.id)) await loadScript(check.script_url, loading);
        const mount = registered(check.id);
        if (!mount) {
          forgetScript(check.script_url);
          throw new Error('The script did not register the check');
        }
        if (!current) return;
        box.current.replaceChildren(element);
        mounted = mount(element, {
          data: check.data || {},
          locale,
          done: (value) => { token = value; settle(); },
          expired: () => { token = null; },
        }) || {};
      } catch (err) {
        console.error(`MinPin: the check "${check.id}" cannot be shown.`, err);
        settle(refusal());
      } finally {
        starting = false;
      }
    }

    control.current = {
      token: () => new Promise((resolve, reject) => {
        if (token) {
          resolve(token);
          return;
        }
        waiting.push({ resolve, reject, timer: setTimeout(() => settle(refusal()), patience) });
        start(); // again, when the script did not load the first time
      }),
      reset() {
        token = null;
        mounted?.reset?.();
      },
    };
    start();

    return () => {
      current = false;
      control.current = null;
      settle(refusal());
      mounted?.remove?.();
      element.remove();
    };
  }, []);

  return <div ref={box} />;
}
