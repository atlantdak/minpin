import { signal, computed } from '@preact/signals';
import { parseConfig, resolveRuntime } from '../core/form-engine.js';

export function createLayoutStore(containerEl) {
  const raw = containerEl.getAttribute('data-config') || '{}';
  const { layout, prefills, labels, hidesCategory, view } = parseConfig(raw);

  const layoutSignal = signal(layout);
  const prefillsSignal = signal(prefills);
  const catalogData = signal({ employees: [], locations: [] });
  const selectionState = signal({});

  const effectiveLayout = computed(() =>
    resolveRuntime(layoutSignal.value, catalogData.value, selectionState.value),
  );

  return {
    labels,
    hidesCategory,
    view,
    layout: layoutSignal,
    prefills: prefillsSignal,
    catalogData,
    selectionState,
    effectiveLayout,
  };
}

export function readSharedConfig() {
  const el = document.getElementById('minpin-appointment-form-shared');
  if (!el) return { restBase: '', settings: {}, i18n: {} };
  try {
    return JSON.parse(el.textContent);
  } catch {
    return { restBase: '', settings: {}, i18n: {} };
  }
}
