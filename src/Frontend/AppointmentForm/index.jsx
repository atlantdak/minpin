import { render } from 'preact';
import { AppointmentForm } from './components/AppointmentForm.jsx';
import { FormLauncher } from './components/FormLauncher.jsx';
import { parseConfig } from './core/form-engine.js';

/**
 * For the block editor (assets/js/blocks/appointment-form/editor.js): the form with made-up times.
 *
 * @param {Element} element the one AppointmentFormShortcode prints
 * @param {{step: number|'done', onSteps?: (titles: string[]) => void}} preview
 */
export function showPreview(element, preview) {
  render(<AppointmentForm container={element} preview={preview} />, element);
  return () => render(null, element);
}

function mount() {
  document.querySelectorAll('.minpin-appointment-form').forEach((el) => {
    const { view, labels } = parseConfig(el.getAttribute('data-config') || '{}');
    render(view.open === 'popup'
      ? <FormLauncher container={el} text={labels.button_text} />
      : <AppointmentForm container={el} />, el);
  });
}

// Mount when DOM is ready
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mount);
} else {
  mount();
}
