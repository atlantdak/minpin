// src/Frontend/AdminApp/web/hooks/useThemeTokens.ts
//
// Мост «токены -> JavaScript».
//
// Каскад доходит не везде. Chart.js рисует в <canvas> и получает цвета
// СТРОКАМИ из кода, поэтому литерал вроде '#3641f5' там означает ровно одно:
// в тёмной теме график останется светлым, а подписи осей — серыми на сером.
// CSS его не перекрасит, и аудит контраста по правилам CSS его не увидит.
//
// Хук читает значения ролей из живого CSS и пересчитывает их при смене темы.
// Он намеренно НЕ зависит от useTheme(): тот тянет react-query ради
// пользовательской настройки, а здесь нужен факт «как сейчас покрашено» —
// включая состояние «авто», где решает системная тема и атрибута нет вовсе.

import { useCallback, useEffect, useState } from 'react';

/** Снимок значений; пустая строка, если токен не объявлен. */
function readTokens(names: readonly string[]): Record<string, string> {
  const out: Record<string, string> = {};

  // jsdom и серверная отрисовка: getComputedStyle есть не всегда.
  if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function') {
    for (const name of names) out[name] = '';
    return out;
  }

  const style = window.getComputedStyle(document.documentElement);
  for (const name of names) out[name] = style.getPropertyValue(name).trim();
  return out;
}

function sameSnapshot(a: Record<string, string>, b: Record<string, string>): boolean {
  const keys = Object.keys(a);
  if (keys.length !== Object.keys(b).length) return false;
  return keys.every((k) => a[k] === b[k]);
}

/**
 * Значения перечисленных токенов, обновляемые при смене темы.
 *
 * @param names имена CSS-свойств с двумя дефисами, например ['--brand-mark'].
 */
export function useThemeTokens(names: readonly string[]): Record<string, string> {
  const key = names.join(' ');
  // Имена приходят литералом на каждый вызов отрисовки; ключом служит их
  // состав, иначе эффект пересоздавался бы бесконечно.
  const snapshot = useCallback(() => readTokens(key.split(' ')), [key]);
  const [tokens, setTokens] = useState<Record<string, string>>(snapshot);

  useEffect(() => {
    // Сравниваем снимки: и наблюдатель, и медиазапрос могут сработать на
    // смене, которая цветов не меняет — лишняя перерисовка графика заметна.
    const refresh = () =>
      setTokens((prev) => {
        const next = snapshot();
        return sameSnapshot(prev, next) ? prev : next;
      });

    refresh();

    const cleanups: Array<() => void> = [];

    // Явный выбор темы: атрибут на <html> появляется, меняется или снимается.
    if (typeof MutationObserver === 'function') {
      const observer = new MutationObserver(refresh);
      observer.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme'],
      });
      cleanups.push(() => observer.disconnect());
    }

    // Состояние «авто»: атрибута нет, решает система.
    if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
      const mql = window.matchMedia('(prefers-color-scheme: dark)');
      if (typeof mql.addEventListener === 'function') {
        mql.addEventListener('change', refresh);
        cleanups.push(() => mql.removeEventListener('change', refresh));
      }
    }

    return () => cleanups.forEach((fn) => fn());
  }, [snapshot]);

  return tokens;
}

/** Цвет с прозрачностью из непрозрачного токена и доли из другого токена. */
export function withAlpha(color: string, alpha: string | number): string {
  const a = typeof alpha === 'number' ? alpha : parseFloat(alpha);
  if (!color || !Number.isFinite(a)) return color;

  const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(color.trim());
  if (!m) return color;

  const full = m[1].length === 3 ? m[1].split('').map((c) => c + c).join('') : m[1];
  const [r, g, b] = [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16));
  return `rgba(${r}, ${g}, ${b}, ${a})`;
}
