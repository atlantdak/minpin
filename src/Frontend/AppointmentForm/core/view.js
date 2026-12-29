/**
 * How the form is arranged (FormDesign::view() in PHP). A compact form starts from what takes the
 * least room; whatever the owner has set wins.
 */
const COMPACT = { choices: 'dropdown', calendar: 'week' };
const REGULAR = { look: 'clean', layout: 'steps', density: 'regular', service_view: 'list', choices: 'cards', calendar: 'month', open: 'page' };

export function resolveView(view = {}) {
  return { ...REGULAR, ...(view.density === 'compact' ? COMPACT : {}), ...view };
}
