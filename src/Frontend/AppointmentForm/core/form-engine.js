import { __ } from './i18n.js';
import { resolveView } from './view.js';

const FIELD_GROUP_DEPS = {
  service_selection: [],
  employee_selection: ['service_selection'],
  location_selection: ['service_selection'],
  date_time: ['service_selection'],
  customer_info: [],
  coupon: ['service_selection'],
  payment: ['service_selection', 'date_time', 'customer_info'],
  confirmation: ['service_selection', 'date_time', 'customer_info'],
};

const DEFAULT_LAYOUT = {
  version: 1, mode: 'wizard',
  steps: [
    { id: 'step_1', title: __('Choose Service', 'minpin'), fieldGroups: ['service_selection'] },
    { id: 'step_2', title: __('Date & Time', 'minpin'), fieldGroups: ['date_time'] },
    { id: 'step_3', title: __('Your Details', 'minpin'), fieldGroups: ['customer_info'] },
    { id: 'step_4', title: __('Confirm', 'minpin'), fieldGroups: ['confirmation'] },
  ],
};

export function parseConfig(jsonString) {
  try {
    const data = JSON.parse(jsonString);
    return {
      layout: data.layout || DEFAULT_LAYOUT,
      prefills: data.prefills || {},
      labels: data.labels || {},
      hidesCategory: data.hide_category === true,
      view: resolveView(data.view),
    };
  } catch {
    return { layout: DEFAULT_LAYOUT, prefills: {}, labels: {}, hidesCategory: false, view: resolveView() };
  }
}

export function resolveRuntime(layout, catalogData = {}, selectionState = {}) {
  const { employees = [], locations = [] } = catalogData;
  const autoHidden = new Set();
  if (employees.length <= 1) autoHidden.add('employee_selection');
  if (locations.length <= 1) autoHidden.add('location_selection');

  const satisfied = new Set(['customer_info']);
  if (selectionState.selectedServiceId) satisfied.add('service_selection');
  if (selectionState.selectedDateTime) satisfied.add('date_time');
  if (selectionState.customerInfoFilled) satisfied.add('customer_info');

  const disabledGroups = [];
  for (const [group, deps] of Object.entries(FIELD_GROUP_DEPS)) {
    if (deps.length > 0 && !deps.every((d) => satisfied.has(d))) {
      disabledGroups.push(group);
    }
  }

  const filteredSteps = layout.steps
    .map((step) => ({ ...step, fieldGroups: step.fieldGroups.filter((g) => !autoHidden.has(g)) }))
    .filter((step) => step.fieldGroups.length > 0);

  return { ...layout, steps: filteredSteps, disabledGroups };
}
